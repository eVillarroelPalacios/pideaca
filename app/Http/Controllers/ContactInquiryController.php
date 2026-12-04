<?php

namespace App\Http\Controllers;

use App\Models\ContactInquiry;
use App\Models\ContactInquiryReply;
use App\Models\UserNotification;
use App\Services\PushNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContactInquiryController extends Controller
{
    public function index(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');
        $role = (string) $request->query('role', '');
        $priority = (string) $request->query('priority', '');

        $query = ContactInquiry::withCount('replies')->orderByDesc('created_at')->orderByDesc('id');

        if (in_array($status, ContactInquiry::STATUSES, true)) {
            $query->where('status', $status);
        }

        if (in_array($type, ContactInquiry::TYPES, true)) {
            $query->where('inquiry_type', $type);
        }

        if (in_array($role, ContactInquiry::ROLES, true)) {
            $query->where('role', $role);
        }

        if (in_array($priority, ContactInquiry::PRIORITIES, true)) {
            $query->where('priority', $priority);
        }

        return response()->json($query->get());
    }

    public function updateStatus(Request $request, ContactInquiry $contactInquiry)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(ContactInquiry::STATUSES)],
        ], [
            'status.required' => 'Seleccioná un estado.',
            'status.in' => 'Seleccioná un estado válido.',
        ]);

        $contactInquiry->update(['status' => $data['status']]);

        // Aviso al autor cuando se resuelve o cierra (nunca interrumpe).
        if (in_array($data['status'], ['resolved', 'closed'], true) && $contactInquiry->user_id) {
            try {
                app(PushNotifier::class)->notify(
                    $contactInquiry->user,
                    UserNotification::TYPE_SUPPORT_RESOLVED,
                    'Tu caso fue '.($data['status'] === 'closed' ? 'cerrado' : 'resuelto'),
                    'Revisá la respuesta en Consultas y Soporte.',
                    ['inquiry_id' => $contactInquiry->id],
                );
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Estado actualizado correctamente.',
            'contact_inquiry' => $contactInquiry->fresh(),
        ]);
    }

    /**
     * Hilo de respuestas de un caso (el detalle lo usa sin recargar).
     */
    public function replies(Request $request, ContactInquiry $contactInquiry)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        return response()->json([
            'success' => true,
            'data' => $this->replyPayload($contactInquiry),
        ]);
    }

    /**
     * Responde en el hilo (admin o el propio autor). Notifica al otro lado.
     */
    public function reply(Request $request, ContactInquiry $contactInquiry)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();
        $isAdmin = (bool) $user->isAdmin();
        $isOwner = $contactInquiry->user_id !== null && (int) $contactInquiry->user_id === (int) $user->id;

        if (! $isAdmin && ! $isOwner) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés acceso a este caso.',
            ], 403);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ], [
            'body.required' => 'Escribí tu respuesta.',
            'body.max' => 'La respuesta no puede superar los 5000 caracteres.',
        ]);

        $reply = ContactInquiryReply::create([
            'contact_inquiry_id' => $contactInquiry->id,
            'user_id' => $user->id,
            'body' => trim($data['body']),
        ]);

        if ($contactInquiry->status !== 'in_progress') {
            $contactInquiry->update(['status' => 'in_progress']);
        }

        // Aviso al otro lado del hilo (nunca interrumpe el guardado).
        try {
            if ($isAdmin && $contactInquiry->user_id && (int) $contactInquiry->user_id !== (int) $user->id) {
                app(PushNotifier::class)->notify(
                    $contactInquiry->user,
                    UserNotification::TYPE_SUPPORT_REPLY,
                    'Nueva respuesta en tu caso',
                    'El equipo de PideAca te respondió en Consultas y Soporte.',
                    ['inquiry_id' => $contactInquiry->id],
                );
            }

            // Visitante (sin cuenta): la única vía es su correo.
            if ($isAdmin && $contactInquiry->user_id === null && $contactInquiry->email) {
                \Illuminate\Support\Facades\Mail::to($contactInquiry->email)->send(
                    new \App\Mail\ContactInquiryReplyMail(
                        (string) $contactInquiry->full_name,
                        (int) $contactInquiry->id,
                        ContactInquiry::TYPE_LABELS[$contactInquiry->inquiry_type] ?? 'consulta',
                        trim($data['body']),
                    )
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => 'Respuesta enviada.',
            'data' => $this->replyPayload($contactInquiry->fresh()),
        ], 201);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function replyPayload(ContactInquiry $contactInquiry): array
    {
        $contactInquiry->loadMissing(['replies.user:id,name', 'user:id,name']);

        return $contactInquiry->replies->map(fn (ContactInquiryReply $reply) => [
            'id' => $reply->id,
            'body' => $reply->body,
            'created_at' => $reply->created_at?->toIso8601String(),
            'author' => [
                'id' => $reply->user?->id,
                'name' => $reply->user?->name,
                'is_admin' => (bool) $reply->user?->isAdmin(),
            ],
        ])->values()->all();
    }

    /**
     * Mis casos (ventana única en modo propio): solo los del usuario
     * autenticado. La bandeja sigue en los endpoints con página.
     */
    public function mine(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');

        $query = ContactInquiry::withCount('replies')
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (in_array($status, ContactInquiry::STATUSES, true)) {
            $query->where('status', $status);
        }

        if (in_array($type, ContactInquiry::TYPES, true)) {
            $query->where('inquiry_type', $type);
        }

        return response()->json($query->get());
    }

    /**
     * Crea un caso propio desde la ventana única (logueado).
     */
    public function storeMine(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();

        $data = $request->validate([
            'inquiry_type' => ['required', 'string', Rule::in(ContactInquiry::TYPES)],
            'message' => ['required', 'string', 'max:5000'],
            'priority' => ['nullable', 'string', Rule::in(ContactInquiry::PRIORITIES)],
            'related_source' => ['nullable', 'string', Rule::in(['service', 'commerce'])],
            'related_id' => ['nullable', 'integer', 'min:1'],
            'photo' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'inquiry_type.required' => 'Seleccioná una categoría.',
            'inquiry_type.in' => 'Seleccioná una categoría válida.',
            'message.required' => 'Escribí tu mensaje.',
            'message.max' => 'El mensaje no puede superar los 5000 caracteres.',
        ]);

        if (! empty($data['related_source']) && empty($data['related_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Indicá el número del pedido linkeado.',
                'errors' => ['related_id' => ['Indicá el número del pedido linkeado.']],
            ], 422);
        }

        $photoPath = null;

        if ($request->hasFile('photo')) {
            $destDir = config('bookings.uploads_dir') ?: public_path('images/servicios');

            if (! is_dir($destDir)) {
                mkdir($destDir, 0755, true);
            }

            $file = $request->file('photo');
            $photoPath = 'consulta_'.time().'_'.bin2hex(random_bytes(4)).'.'.strtolower($file->getClientOriginalExtension());
            \App\Support\UploadFiles::move($file, $destDir, $photoPath);
        }

        $inquiry = ContactInquiry::create([
            'full_name' => $user->name,
            'email' => $user->email,
            'inquiry_type' => $data['inquiry_type'],
            'message' => trim($data['message']),
            'status' => 'new',
            'user_id' => $user->id,
            'role' => ContactInquiry::roleFor($user),
            'priority' => $data['priority'] ?? 'normal',
            'related_source' => $data['related_source'] ?? null,
            'related_id' => $data['related_id'] ?? null,
            'photo_path' => $photoPath,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Caso creado. Te avisamos cuando te respondamos.',
            'contact_inquiry' => $inquiry->fresh(),
        ], 201);
    }

    /**
     * Hilo de un caso propio.
     */
    public function mineReplies(Request $request, ContactInquiry $contactInquiry)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        if ($contactInquiry->user_id === null || (int) $contactInquiry->user_id !== (int) Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés acceso a este caso.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->replyPayload($contactInquiry),
        ]);
    }

    /**
     * Responde en el hilo de un caso propio.
     */
    public function mineReply(Request $request, ContactInquiry $contactInquiry)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        if ($contactInquiry->user_id === null || (int) $contactInquiry->user_id !== (int) Auth::id()) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés acceso a este caso.',
            ], 404);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ], [
            'body.required' => 'Escribí tu respuesta.',
            'body.max' => 'La respuesta no puede superar los 5000 caracteres.',
        ]);

        ContactInquiryReply::create([
            'contact_inquiry_id' => $contactInquiry->id,
            'user_id' => Auth::id(),
            'body' => trim($data['body']),
        ]);

        if ($contactInquiry->status !== 'in_progress') {
            $contactInquiry->update(['status' => 'in_progress']);
        }

        return response()->json([
            'success' => true,
            'message' => 'Respuesta enviada.',
            'data' => $this->replyPayload($contactInquiry->fresh()),
        ], 201);
    }

    public function store(Request $request)
    {
        $request->merge([
            'full_name' => trim((string) $request->input('full_name')),
            'email' => Str::lower(trim((string) $request->input('email'))),
            'inquiry_type' => Str::lower(trim((string) $request->input('inquiry_type'))),
            'message' => trim((string) $request->input('message')),
        ]);

        $data = $request->validate([
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'inquiry_type' => ['required', 'string', Rule::in(['consulta', 'sugerencia', 'reclamo'])],
            'message' => 'required|string|max:5000',
        ], [
            'full_name.required' => 'Ingresá tu nombre completo.',
            'email.required' => 'Ingresá tu correo electrónico.',
            'email.email' => 'Ingresá un correo electrónico válido.',
            'inquiry_type.required' => 'Seleccioná el tipo de consulta.',
            'inquiry_type.in' => 'Seleccioná un tipo de consulta válido.',
            'message.required' => 'Escribí tu mensaje.',
            'message.max' => 'El mensaje no puede superar los 5000 caracteres.',
        ]);

        ContactInquiry::create([
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'inquiry_type' => $data['inquiry_type'],
            'message' => $data['message'],
            'status' => 'new',
            'role' => 'visitante',
            'priority' => 'normal',
        ]);

        return response()->json([
            'success' => true,
            'message' => '¡Gracias! Recibimos tu mensaje y te responderemos a la brevedad.',
        ], 201);
    }
}
