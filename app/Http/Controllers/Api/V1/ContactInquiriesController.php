<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContactInquiry;
use App\Models\ContactInquiryReply;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\VisitorAssistantAssignment;
use App\Services\PushNotifier;
use App\Support\SiteVisitStats;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Consultas y Soporte para la app móvil (ventana única por rol).
 *
 * Misma fuente que la sección "consultas-sugerencias" del panel web. Solo
 * el equipo Admin ve la bandeja completa y resuelve; cualquier usuario
 * autenticado ve y gestiona solo sus propios casos. Incluye creación con
 * categoría, prioridad, pedido linkeado y foto, más hilo de respuestas
 * con push.
 */
class ContactInquiriesController extends Controller
{
    public const STATUSES = ['new', 'in_progress', 'resolved', 'closed'];

    /**
     * Listado paginado. Bandeja completa con filtros para el admin,
     * solo casos propios para el resto de los usuarios.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        // Espejo web: solo el admin principal ve la bandeja total; el
        // asistente ve sus asignados (actuales y futuros + visitantes
        // mapeados); el resto ve solo sus casos.
        $privileged = $user && $user->isAdminPrincipal();
        $isAssistant = $user && $user->isSupportAssistant();

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        $data = $request->validate([
            'status' => ['nullable', 'string'],
            'type' => ['nullable', 'string'],
            'role' => ['nullable', 'string'],
            'priority' => ['nullable', 'string'],
            'mine' => ['sometimes', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $status = (string) ($data['status'] ?? '');
        $type = (string) ($data['type'] ?? '');
        $role = (string) ($data['role'] ?? '');
        $priority = (string) ($data['priority'] ?? '');

        $base = ContactInquiry::query();

        if ($privileged) {
            // Bandeja total.
        } elseif ($isAssistant) {
            $emails = VisitorAssistantAssignment::where('assistant_id', $user->id)->pluck('email')->all();
            $base->where(function ($q) use ($user, $emails) {
                $q->whereHas('user', fn ($u) => $u->where('assigned_assistant_id', $user->id));
                if ($emails !== []) {
                    $q->orWhere(fn ($w) => $w->whereNull('user_id')->whereIn('email', $emails));
                }
            });
        } else {
            $base->where('user_id', $user->id);
        }

        // "Mis casos" también para la bandeja (el admin ve los suyos).
        if ($request->boolean('mine')) {
            $base->where('user_id', $user->id);
        }

        $filtered = (clone $base)
            // Igual que la web: un estado desconocido no filtra, muestra todo.
            ->when(in_array($status, self::STATUSES, true), fn ($query) => $query->where('status', $status))
            ->when(in_array($type, ContactInquiry::TYPES, true), fn ($query) => $query->where('inquiry_type', $type))
            ->when($privileged && in_array($role, ContactInquiry::ROLES, true), fn ($query) => $query->where('role', $role))
            ->when(in_array($priority, ContactInquiry::PRIORITIES, true), fn ($query) => $query->where('priority', $priority))
            ->with(['user:id,assigned_assistant_id', 'user.assignedAssistant:id,name'])
            ->withCount('replies')
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $inquiries = $filtered->paginate((int) ($data['per_page'] ?? 20));

        $this->attachVisitorAssistants($inquiries->items());

        $grouped = (clone $base)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return response()->json([
            'success' => true,
            'data' => collect($inquiries->items())
                ->map(fn (ContactInquiry $inquiry) => $this->payload($inquiry))
                ->values()
                ->all(),
            'meta' => [
                'current_page' => $inquiries->currentPage(),
                'last_page' => $inquiries->lastPage(),
                'per_page' => $inquiries->perPage(),
                'total' => $inquiries->total(),
            ],
            'counts' => [
                'all' => (int) $grouped->sum(),
                'new' => (int) ($grouped['new'] ?? 0),
                'in_progress' => (int) ($grouped['in_progress'] ?? 0),
                'resolved' => (int) ($grouped['resolved'] ?? 0),
                'closed' => (int) ($grouped['closed'] ?? 0),
                'mine' => (int) (clone $base)->where('user_id', $user->id)->count(),
            ],
            'filters' => [
                'statuses' => self::STATUSES,
                'types' => ContactInquiry::TYPES,
                'priorities' => ContactInquiry::PRIORITIES,
                'roles' => ContactInquiry::ROLES,
                'privileged' => (bool) $privileged,
                'is_assistant' => (bool) $isAssistant,
                'my_role' => ContactInquiry::roleFor($user),
            ],
        ]);
    }

    /**
     * Detalle de una consulta con su hilo (bandeja o caso propio).
     */
    public function show(Request $request, ContactInquiry $contactInquiry): JsonResponse
    {
        if ($error = $this->denyUnlessOwned($request, $contactInquiry)) {
            return $error;
        }

        return response()->json([
            'success' => true,
            'data' => [
                'contact_inquiry' => $this->payload($contactInquiry, true),
                'statuses' => self::STATUSES,
            ],
        ]);
    }

    /**
     * Crea un caso desde la app (usuario autenticado, queda linkeado).
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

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

        $this->notifyNewInquiry($inquiry->fresh());

        return response()->json([
            'success' => true,
            'message' => 'Caso creado. Te avisamos cuando te respondamos.',
            'contact_inquiry' => $this->payload($inquiry->fresh(), true),
        ], 201);
    }

    /**
     * Responde en el hilo (admin o el propio autor). Notifica al otro lado.
     */
    public function reply(Request $request, ContactInquiry $contactInquiry): JsonResponse
    {
        if ($error = $this->denyUnlessOwned($request, $contactInquiry, true)) {
            return $error;
        }

        $user = $request->user();

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ], [
            'body.required' => 'Escribí tu respuesta.',
            'body.max' => 'La respuesta no puede superar los 5000 caracteres.',
        ]);

        ContactInquiryReply::create([
            'contact_inquiry_id' => $contactInquiry->id,
            'user_id' => $user->id,
            'body' => trim($data['body']),
        ]);

        // Ida y vuelta tipo chat: cualquier respuesta mueve a en proceso y
        // reabre el caso si estaba resuelto o cerrado.
        if ($contactInquiry->status !== 'in_progress') {
            $contactInquiry->update(['status' => 'in_progress']);
        }

        $isAdmin = (bool) $user->isAdminPrincipal();
        $isAssignee = $this->isCaseAssignee($contactInquiry, $user);
        $ownerId = $contactInquiry->user_id !== null ? (int) $contactInquiry->user_id : null;

        try {
            if (($isAdmin || $isAssignee) && $ownerId !== null && $ownerId !== (int) $user->id) {
                app(PushNotifier::class)->notify(
                    $contactInquiry->user,
                    UserNotification::TYPE_SUPPORT_REPLY,
                    'Nueva respuesta en tu caso',
                    'El equipo de PideAca te respondió en Consultas y Soporte.',
                    ['inquiry_id' => $contactInquiry->id],
                );
            }

            // Visitante (sin cuenta): la única vía es su correo.
            if (($isAdmin || $isAssignee) && $ownerId === null && $contactInquiry->email) {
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
            'contact_inquiry' => $this->payload($contactInquiry->fresh(), true),
        ], 201);
    }

    /**
     * Estadisticas reales de visitas (misma fuente que el modal web).
     */
    public function visitsStats(Request $request): JsonResponse
    {
        if ($error = $this->denyUnlessAllowed($request)) {
            return $error;
        }

        return response()->json([
            'success' => true,
            'data' => SiteVisitStats::summary(),
        ]);
    }

    /**
     * Cambia el estado del caso (bandeja). Avisa al autor al
     * resolver o cerrar. Admin principal o asistente asignado.
     */
    public function updateStatus(Request $request, ContactInquiry $contactInquiry): JsonResponse
    {
        $user = $request->user();
        $allowed = $user && ($user->isAdminPrincipal() || $this->isCaseAssignee($contactInquiry, $user));
        if (! $allowed) {
            return response()->json([
                'success' => false,
                'message' => 'Esta operación es solo para el equipo Admin.',
            ], 403);
        }

        $data = $request->validate([
            'status' => ['required', Rule::in(self::STATUSES)],
        ], [
            'status.required' => 'Seleccioná un estado.',
            'status.in' => 'Seleccioná un estado válido.',
        ]);

        $contactInquiry->update(['status' => $data['status']]);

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
            'contact_inquiry' => $this->payload($contactInquiry->fresh(), true),
        ]);
    }

    /**
     * Bandeja (admin principal), casos de sus asignados (asistente:
     * usuarios + visitantes mapeados por email) o casos propios.
     */
    private function denyUnlessOwned(Request $request, ContactInquiry $contactInquiry, bool $forWrite = false): ?JsonResponse
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['success' => false, 'message' => 'No autenticado.'], 401);
        }

        if ($user->isAdminPrincipal()) {
            return null;
        }

        if ($this->isCaseAssignee($contactInquiry, $user)) {
            return null;
        }

        if ($contactInquiry->user_id !== null && (int) $contactInquiry->user_id === (int) $user->id) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'No tenés acceso a este caso.',
        ], $forWrite ? 403 : 404);
    }

    /**
     * Avisa un caso nuevo: al asistente a cargo del autor (si lo hay) y
     * a los admins principales (menos el autor). Comparte campana web y
     * push móvil vía el mismo UserNotification.
     */
    private function notifyNewInquiry(ContactInquiry $inquiry): void
    {
        try {
            $targets = [];

            if ($inquiry->user_id !== null) {
                $aid = $inquiry->user?->assigned_assistant_id;
                if ($aid) {
                    $targets[(int) $aid] = true;
                }
            }

            $principals = User::with('typeUser')->get()->filter(
                fn (User $u) => $u->isAdminPrincipal() && ($inquiry->user_id === null || (int) $u->id !== (int) $inquiry->user_id)
            );

            foreach ($principals as $admin) {
                $targets[(int) $admin->id] = true;
            }

            $snippet = trim($inquiry->full_name.' — '.$inquiry->message);
            if (mb_strlen($snippet) > 120) {
                $snippet = mb_substr($snippet, 0, 117).'...';
            }

            foreach (array_keys($targets) as $id) {
                $target = User::find($id);
                if (! $target) {
                    continue;
                }
                app(PushNotifier::class)->notify(
                    $target,
                    UserNotification::TYPE_SUPPORT_ASSIGNED,
                    'Nuevo caso de soporte',
                    $snippet,
                    ['inquiry_id' => $inquiry->id]
                );
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * ¿Es este usuario el asistente a cargo del caso? Por usuario
     * asignado o, si es visitante, por email mapeado.
     */
    private function isCaseAssignee(ContactInquiry $contactInquiry, $user): bool
    {
        if ($contactInquiry->user_id !== null) {
            return (int) ($contactInquiry->user?->assigned_assistant_id ?? 0) === (int) $user->id;
        }

        $email = strtolower(trim((string) $contactInquiry->email));
        if ($email === '') {
            return false;
        }

        return VisitorAssistantAssignment::where('assistant_id', $user->id)->where('email', $email)->exists();
    }

    /**
     * Agrega `visitor_assistant` ({id, name} o null) a los visitantes.
     *
     * @param array<int, ContactInquiry> $items
     */
    private function attachVisitorAssistants(array $items): void
    {
        $emails = [];
        foreach ($items as $inquiry) {
            if ($inquiry->user_id === null && trim((string) $inquiry->email) !== '') {
                $emails[strtolower(trim((string) $inquiry->email))] = true;
            }
        }

        $maps = $emails === []
            ? collect()
            : VisitorAssistantAssignment::with('assistant:id,name')
                ->whereIn('email', array_keys($emails))
                ->get()
                ->keyBy(fn (VisitorAssistantAssignment $m) => strtolower($m->email));

        foreach ($items as $inquiry) {
            if ($inquiry->user_id !== null) {
                continue;
            }
            $map = $maps[strtolower(trim((string) $inquiry->email))] ?? null;
            $inquiry->setAttribute(
                'visitor_assistant',
                $map && $map->assistant ? ['id' => $map->assistant->id, 'name' => $map->assistant->name] : null
            );
        }
    }

    /**
     * Solo el admin principal resuelve y ve estadísticas.
     */
    private function denyUnlessAllowed(Request $request): ?JsonResponse
    {
        if ($request->user()?->isAdminPrincipal()) {
            return null;
        }

        // Igual que el guard web `page:consultas-sugerencias`: quien tiene
        // la pagina asignada ve las estadisticas (el modal web usa la misma
        // fuente). Solo sin la pagina se deniega.
        if ($request->user()?->hasPageUrl('consultas-sugerencias')) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => 'Esta operación es solo para el equipo Admin.',
        ], 403);
    }

    /**
     * Forma publica de un caso (fechas en ISO 8601). El hilo completo solo
     * viaja en el detalle para no agrandar el listado.
     */
    private function payload(ContactInquiry $inquiry, bool $withReplies = false): array
    {
        if ($withReplies) {
            $inquiry->loadMissing(['replies.user:id,name', 'user:id,name']);
        }

        $inquiry->loadMissing(['user.assignedAssistant:id,name']);

        $assignee = null;
        if ($inquiry->user && $inquiry->user->assignedAssistant) {
            $assignee = ['id' => $inquiry->user->assignedAssistant->id, 'name' => $inquiry->user->assignedAssistant->name];
        } elseif ($inquiry->user_id === null) {
            if (array_key_exists('visitor_assistant', $inquiry->getAttributes())) {
                $assignee = $inquiry->getAttribute('visitor_assistant');
            } else {
                $email = strtolower(trim((string) $inquiry->email));
                $map = $email === '' ? null : VisitorAssistantAssignment::with('assistant:id,name')->where('email', $email)->first();
                $assignee = $map && $map->assistant ? ['id' => $map->assistant->id, 'name' => $map->assistant->name] : null;
            }
        }

        $data = [
            'id' => $inquiry->id,
            'full_name' => $inquiry->full_name,
            'email' => $inquiry->email,
            'inquiry_type' => $inquiry->inquiry_type,
            'message' => $inquiry->message,
            'status' => $inquiry->status,
            'user_id' => $inquiry->user_id,
            'role' => $inquiry->role,
            'assignee' => $assignee,
            'priority' => $inquiry->priority ?? 'normal',
            'related_source' => $inquiry->related_source,
            'related_id' => $inquiry->related_id,
            'photo_url' => $inquiry->photo_path ? asset('images/servicios/'.$inquiry->photo_path) : null,
            'replies_count' => $inquiry->relationLoaded('replies')
                ? $inquiry->replies->count()
                : (int) ($inquiry->replies_count ?? $inquiry->replies()->count()),
            'created_at' => $inquiry->created_at?->toIso8601String(),
        ];

        if ($withReplies) {
            $data['replies'] = $inquiry->replies->map(fn (ContactInquiryReply $reply) => [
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

        return $data;
    }
}
