<?php

namespace App\Http\Controllers;

use App\Models\ContactInquiry;
use App\Models\ContactInquiryReply;
use App\Models\Page;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\VisitorAssistantAssignment;
use App\Services\PushNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContactInquiryController extends Controller
{
    public function index(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();
        $isAdmin = (bool) $user->isAdminPrincipal();

        $status = (string) $request->query('status', '');
        $type = (string) $request->query('type', '');
        $role = (string) $request->query('role', '');
        $priority = (string) $request->query('priority', '');

        $query = ContactInquiry::with('user.assignedAssistant:id,name')->withCount('replies')->orderByDesc('created_at')->orderByDesc('id');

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

        if ($isAdmin) {
            // Filtro opcional solo-admin por asistente del autor o del email:
            // all | unassigned | {user_id del asistente}.
            $assigned = (string) $request->query('assigned', '');
            if ($assigned === 'unassigned') {
                $mapped = VisitorAssistantAssignment::pluck('email')->all();
                $query->where(function ($q) use ($mapped) {
                    $q->where(function ($w) use ($mapped) {
                        $w->whereNull('user_id');
                        if ($mapped !== []) {
                            $w->whereNotIn('email', $mapped);
                        }
                    })->orWhereHas('user', fn ($u) => $u->whereNull('assigned_assistant_id'));
                });
            } elseif ($assigned !== '' && ctype_digit($assigned)) {
                $aid = (int) $assigned;
                $emails = VisitorAssistantAssignment::where('assistant_id', $aid)->pluck('email')->all();
                $query->where(function ($q) use ($aid, $emails) {
                    $q->whereHas('user', fn ($u) => $u->where('assigned_assistant_id', $aid));
                    if ($emails !== []) {
                        $q->orWhere(fn ($w) => $w->whereNull('user_id')->whereIn('email', $emails));
                    }
                });
            }
        } elseif ($user->isSupportAssistant()) {
            // Asistente: casos de sus usuarios asignados (actuales y
            // futuros: el vínculo vive en el usuario) más los visitantes
            // cuyo email tenga mapeado a él.
            $emails = VisitorAssistantAssignment::where('assistant_id', $user->id)->pluck('email')->all();
            $query->where(function ($q) use ($user, $emails) {
                $q->whereHas('user', fn ($u) => $u->where('assigned_assistant_id', $user->id));
                if ($emails !== []) {
                    $q->orWhere(fn ($w) => $w->whereNull('user_id')->whereIn('email', $emails));
                }
            });
        } else {
            // Cualquiera otro con la página: solo sus propios casos
            // (igual que Mis casos).
            $query->where('user_id', $user->id);
        }

        $inquiries = $query->get();
        $this->attachVisitorAssistants($inquiries);

        return response()->json($inquiries);
    }

    /**
     * Agrega `visitor_assistant` ({id, name} o null) a los casos de
     * visitante, según el mapeo por email. Para serializar en la bandeja.
     *
     * @param \Illuminate\Support\Collection<int, ContactInquiry> $inquiries
     */
    private function attachVisitorAssistants($inquiries): void
    {
        $emails = $inquiries
            ->filter(fn (ContactInquiry $i) => $i->user_id === null && trim((string) $i->email) !== '')
            ->map(fn (ContactInquiry $i) => strtolower(trim((string) $i->email)))
            ->unique()->values()->all();

        $assistants = [];
        if ($emails !== []) {
            $assistants = VisitorAssistantAssignment::with('assistant:id,name')
                ->whereIn('email', $emails)
                ->get()
                ->keyBy(fn (VisitorAssistantAssignment $m) => strtolower($m->email));
        }

        foreach ($inquiries as $inquiry) {
            if ($inquiry->user_id !== null) {
                continue;
            }
            $map = $assistants[strtolower(trim((string) $inquiry->email))] ?? null;
            $inquiry->setAttribute(
                'visitor_assistant',
                $map && $map->assistant ? ['id' => $map->assistant->id, 'name' => $map->assistant->name] : null
            );
        }
    }

    /**
     * ¿Es este usuario el asistente a cargo del caso? Por usuario
     * asignado o, si es visitante, por email mapeado.
     */
    private function isCaseAssignee(ContactInquiry $contactInquiry, User $user): bool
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
     * Detalle de un caso para abrirlo directo desde la campana
     * (admin principal, dueño o asistente a cargo).
     */
    public function show(Request $request, ContactInquiry $contactInquiry)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();
        $isOwner = $contactInquiry->user_id !== null && (int) $contactInquiry->user_id === (int) $user->id;

        if (! $user->isAdminPrincipal() && ! $isOwner && ! $this->isCaseAssignee($contactInquiry, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'No tenés acceso a este caso.',
            ], 404);
        }

        $contactInquiry->loadMissing(['user:id,name', 'user.assignedAssistant:id,name']);
        $this->attachVisitorAssistants(collect([$contactInquiry]));

        $assignee = null;
        if ($contactInquiry->user && $contactInquiry->user->assignedAssistant) {
            $assignee = ['id' => $contactInquiry->user->assignedAssistant->id, 'name' => $contactInquiry->user->assignedAssistant->name];
        } elseif ($contactInquiry->user_id === null && $contactInquiry->getAttribute('visitor_assistant')) {
            $assignee = $contactInquiry->getAttribute('visitor_assistant');
        }

        return response()->json([
            'success' => true,
            'data' => array_merge($contactInquiry->toArray(), ['assignee' => $assignee]),
        ]);
    }

    /**
     * Avisa un caso nuevo: al asistente a cargo del autor (si lo hay) y
     * a los admins principales (menos el autor). La campana web y el push
     * salen del mismo UserNotification (PushNotifier nunca interrumpe).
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
            } else {
                $email = strtolower(trim((string) $inquiry->email));
                if ($email !== '') {
                    $map = VisitorAssistantAssignment::where('email', $email)->first();
                    if ($map) {
                        $targets[(int) $map->assistant_id] = true;
                    }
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
     * Asistentes disponibles (solo Admin): usuarios secundarios de SU
     * cuenta (mismo email, los que se gestionan en Gestión de Usuarios),
     * no-admin y con la página Consultas y Soporte.
     */
    public function assignees(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        if (! Auth::user()->isAdminPrincipal()) {
            return response()->json([
                'success' => false,
                'message' => 'Solo el Admin puede ver los asistentes.',
            ], 403);
        }

        return response()->json(['success' => true, 'data' => $this->supportAssistants(Auth::user())]);
    }

    /**
     * Clientes asignables para el modal (solo Admin): todos los usuarios
     * salvo admins y la propia sub-cuenta (staff). Incluye tipo, estado y
     * asistente actual.
     */
    public function supportUsers(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $principal = Auth::user();

        if (! $principal->isAdminPrincipal()) {
            return response()->json([
                'success' => false,
                'message' => 'Solo el Admin puede ver los usuarios.',
            ], 403);
        }

        $email = strtolower(trim((string) $principal->email));
        $subIds = $email === ''
            ? []
            : User::whereRaw('LOWER(email) = ?', [$email])->where('id', '!=', $principal->id)->pluck('id')->all();

        $users = User::with(['typeUser:id,description', 'status:id,status', 'assignedAssistant:id,name'])
            ->orderBy('name')
            ->get()
            ->filter(function (User $u) use ($principal, $subIds) {
                if ((int) $u->id === (int) $principal->id) {
                    return false;
                }
                if (in_array($u->id, $subIds, true)) {
                    return false;
                }
                return ! $u->isAdmin();
            })
            ->values()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'type' => $u->typeUser?->description ?? '—',
                'status' => $u->status?->status ?? '—',
                'assistant' => $u->assignedAssistant ? [
                    'id' => $u->assignedAssistant->id,
                    'name' => $u->assignedAssistant->name,
                ] : null,
            ])
            ->all();

        return response()->json(['success' => true, 'data' => $users]);
    }

    /**
     * Visitantes con casos para el modal (solo Admin): emails distintos
     * con conteos y asistente actual (por mapeo). Los registrados no
     * aparecen acá: viven en supportUsers.
     */
    public function visitorEmails(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        if (! Auth::user()->isAdminPrincipal()) {
            return response()->json([
                'success' => false,
                'message' => 'Solo el Admin puede ver los visitantes.',
            ], 403);
        }

        $cases = ContactInquiry::whereNull('user_id')
            ->where('email', '!=', '')
            ->get(['email', 'status', 'created_at']);

        $grouped = [];
        foreach ($cases as $case) {
            $key = strtolower(trim((string) $case->email));
            if ($key === '') {
                continue;
            }
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'email' => trim((string) $case->email),
                    'cases' => 0,
                    'open' => 0,
                    'last_at' => null,
                ];
            }
            $grouped[$key]['cases']++;
            if (in_array($case->status, ['new', 'in_progress'], true)) {
                $grouped[$key]['open']++;
            }
            if ($grouped[$key]['last_at'] === null || $case->created_at > $grouped[$key]['last_at']) {
                $grouped[$key]['last_at'] = $case->created_at;
            }
        }

        $maps = VisitorAssistantAssignment::with('assistant:id,name')
            ->whereIn('email', array_keys($grouped))
            ->get()
            ->keyBy(fn (VisitorAssistantAssignment $m) => strtolower($m->email));

        $data = [];
        foreach ($grouped as $key => $row) {
            $map = $maps[$key] ?? null;
            $row['assistant'] = $map && $map->assistant
                ? ['id' => $map->assistant->id, 'name' => $map->assistant->name]
                : null;
            $data[] = $row;
        }

        usort($data, fn ($a, $b) => strcmp($a['email'], $b['email']));

        return response()->json(['success' => true, 'data' => $data]);
    }

    /**
     * Guardado del modal en vista visitantes (solo Admin): mapea los
     * emails tildados al asistente y libera los destildados que eran
     * suyos. Un push al asistente.
     */
    public function assignVisitorsModal(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $principal = Auth::user();

        if (! $principal->isAdminPrincipal()) {
            return response()->json([
                'success' => false,
                'message' => 'Solo el Admin puede asignar visitantes.',
            ], 403);
        }

        $data = $request->validate([
            'assignee_id' => ['required', 'integer', 'exists:users,id'],
            'assign_emails' => ['sometimes', 'array', 'max:200'],
            'assign_emails.*' => ['string', 'email', 'max:255'],
            'unassign_emails' => ['sometimes', 'array', 'max:200'],
            'unassign_emails.*' => ['string', 'email', 'max:255'],
        ], [
            'assignee_id.required' => 'Elegí un asistente.',
            'assignee_id.exists' => 'Elegí un asistente válido.',
        ]);

        if (! $this->isMyAssistant($principal, (int) $data['assignee_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Elegí un asistente válido.',
                'errors' => ['assignee_id' => ['Elegí un asistente válido.']],
            ], 422);
        }

        $assigneeId = (int) $data['assignee_id'];
        $assign = array_values(array_unique(array_map(
            fn ($e) => strtolower(trim((string) $e)),
            $data['assign_emails'] ?? []
        )));
        $unassign = array_values(array_unique(array_map(
            fn ($e) => strtolower(trim((string) $e)),
            $data['unassign_emails'] ?? []
        )));
        $assign = array_values(array_filter($assign));
        $unassign = array_values(array_filter($unassign));

        $assigned = 0;
        foreach ($assign as $email) {
            VisitorAssistantAssignment::updateOrCreate(
                ['email' => $email],
                ['assistant_id' => $assigneeId, 'assigned_by_id' => $principal->id]
            );
            $assigned++;
        }

        $released = $unassign === []
            ? 0
            : VisitorAssistantAssignment::whereIn('email', $unassign)->where('assistant_id', $assigneeId)->delete();

        try {
            app(PushNotifier::class)->notify(
                User::find($assigneeId),
                UserNotification::TYPE_SUPPORT_ASSIGNED,
                'Se actualizaron tus visitantes en soporte',
                "Tenés {$assigned} nuevo(s) y se liberaron {$released}.",
                ['assignee_id' => $assigneeId],
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => "Asignados: {$assigned}. Liberados: {$released}.",
            'assigned' => $assigned,
            'released' => $released,
        ]);
    }

    /**
     * Guardado del modal en vista usuarios (solo Admin): asigna los marcados al asistente y
     * libera los desmarcados que eran de él. Un solo push al asistente.
     */
    public function assignModal(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $principal = Auth::user();

        if (! $principal->isAdminPrincipal()) {
            return response()->json([
                'success' => false,
                'message' => 'Solo el Admin puede asignar usuarios.',
            ], 403);
        }

        $data = $request->validate([
            'assignee_id' => ['required', 'integer', 'exists:users,id'],
            'assign_ids' => ['sometimes', 'array', 'max:200'],
            'assign_ids.*' => ['integer', 'exists:users,id'],
            'unassign_ids' => ['sometimes', 'array', 'max:200'],
            'unassign_ids.*' => ['integer', 'exists:users,id'],
        ], [
            'assignee_id.required' => 'Elegí un asistente.',
            'assignee_id.exists' => 'Elegí un asistente válido.',
        ]);

        if (! $this->isMyAssistant($principal, (int) $data['assignee_id'])) {
            return response()->json([
                'success' => false,
                'message' => 'Elegí un asistente válido.',
                'errors' => ['assignee_id' => ['Elegí un asistente válido.']],
            ], 422);
        }

        $assigneeId = (int) $data['assignee_id'];
        $assignIds = array_values(array_unique(array_map('intval', $data['assign_ids'] ?? [])));
        $unassignIds = array_values(array_unique(array_map('intval', $data['unassign_ids'] ?? [])));

        $assignable = $this->assignableUserIds($principal, $assigneeId);
        $assignIds = array_values(array_intersect($assignIds, $assignable));
        $unassignIds = array_values(array_intersect($unassignIds, $assignable));

        $assigned = $assignIds === []
            ? 0
            : User::whereIn('id', $assignIds)->update(['assigned_assistant_id' => $assigneeId]);

        $released = $unassignIds === []
            ? 0
            : User::whereIn('id', $unassignIds)->where('assigned_assistant_id', $assigneeId)->update(['assigned_assistant_id' => null]);

        try {
            app(PushNotifier::class)->notify(
                User::find($assigneeId),
                UserNotification::TYPE_SUPPORT_ASSIGNED,
                'Se actualizaron tus usuarios en soporte',
                "Tenés {$assigned} nuevo(s) y se liberaron {$released}.",
                ['assignee_id' => $assigneeId],
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json([
            'success' => true,
            'message' => "Asignados: {$assigned}. Liberados: {$released}.",
            'assigned' => $assigned,
            'released' => $released,
        ]);
    }

    /**
     * ¿Es un asistente válido de esta cuenta? Secundario (mismo email)
     * con la página (la necesita para entrar a la ventana). El tipo no
     * se exige: si es Admin verá todo por el bypass total.
     */
    private function isMyAssistant(User $principal, int $userId): bool
    {
        if ($userId === (int) $principal->id) {
            return false;
        }

        $assistant = User::find($userId);
        if (! $assistant) {
            return false;
        }

        $principalEmail = strtolower(trim((string) $principal->email));
        $assistantEmail = strtolower(trim((string) $assistant->email));
        if ($principalEmail === '' || $principalEmail !== $assistantEmail) {
            return false;
        }

        return $assistant->hasPageUrl('consultas-sugerencias');
    }

    /**
     * Ids asignables por este principal: ni admins, ni él mismo, ni su
     * sub-cuenta (staff), ni el propio asistente destino.
     *
     * @return array<int>
     */
    private function assignableUserIds(User $principal, int $assigneeId): array
    {
        $email = strtolower(trim((string) $principal->email));
        $subIds = ($email === '' || $assigneeId === 0)
            ? []
            : User::whereRaw('LOWER(email) = ?', [$email])->pluck('id')->all();

        return User::with('typeUser')
            ->where('id', '!=', $principal->id)
            ->where('id', '!=', $assigneeId)
            ->when($subIds !== [], fn ($q) => $q->whereNotIn('id', $subIds))
            ->get()
            ->filter(fn (User $u) => ! $u->isAdmin())
            ->map(fn (User $u) => (int) $u->id)
            ->all();
    }

    /**
     * Asistentes de una cuenta principal: usuarios secundarios (mismo
     * email) con la página Consultas y Soporte, sin importar su tipo.
     * (Si el secundario es tipo Admin verá todo por el bypass total;
     * para vista recortada debe tener tipo no-Admin.)
     *
     * @return array<int, array{id: int, name: string, email: string}>
     */
    private function supportAssistants(User $principal): array
    {
        $email = strtolower(trim((string) $principal->email));
        if ($email === '') {
            return [];
        }

        $page = Page::where('url', 'consultas-sugerencias')->first();
        if (! $page) {
            return [];
        }

        $directIds = $page->users()->pluck('users.id')->all();
        $typeIds = DB::table('page_type_user')->where('page_id', $page->id)->pluck('type_user_id')->all();

        return User::with('typeUser')
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('id', '!=', $principal->id)
            ->where(function ($q) use ($directIds, $typeIds) {
                $q->whereIn('id', $directIds)->orWhereIn('type_user_id', $typeIds);
            })
            ->orderBy('name')
            ->get()
            ->values()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])
            ->all();
    }

    public function updateStatus(Request $request, ContactInquiry $contactInquiry)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();

        // Admin: cualquier caso. Asistente: solo de sus usuarios asignados
        // o visitantes con email mapeado a él.
        if (! $user->isAdminPrincipal() && ! $this->isCaseAssignee($contactInquiry, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Solo podés gestionar tus usuarios asignados.',
            ], 403);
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

        $user = Auth::user();
        $isAdmin = (bool) $user->isAdminPrincipal();
        $isOwner = $contactInquiry->user_id !== null && (int) $contactInquiry->user_id === (int) $user->id;
        $isAssignee = $this->isCaseAssignee($contactInquiry, $user);

        if (! $isAdmin && ! $isOwner && ! $isAssignee) {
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
     * Responde en el hilo (admin, asistente del usuario o el propio autor).
     * Notifica al otro lado.
     */
    public function reply(Request $request, ContactInquiry $contactInquiry)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();
        $isAdmin = (bool) $user->isAdminPrincipal();
        $isOwner = $contactInquiry->user_id !== null && (int) $contactInquiry->user_id === (int) $user->id;
        $isAssignee = $this->isCaseAssignee($contactInquiry, $user);

        if (! $isAdmin && ! $isOwner && ! $isAssignee) {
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
            if (($isAdmin || $isAssignee) && $contactInquiry->user_id && (int) $contactInquiry->user_id !== (int) $user->id) {
                app(PushNotifier::class)->notify(
                    $contactInquiry->user,
                    UserNotification::TYPE_SUPPORT_REPLY,
                    'Nueva respuesta en tu caso',
                    'El equipo de PideAca te respondió en Consultas y Soporte.',
                    ['inquiry_id' => $contactInquiry->id],
                );
            }

            // Visitante (sin cuenta): la única vía es su correo.
            if (($isAdmin || $isAssignee) && $contactInquiry->user_id === null && $contactInquiry->email) {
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

        $this->notifyNewInquiry($inquiry->fresh());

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

        $inquiry = ContactInquiry::create([
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'inquiry_type' => $data['inquiry_type'],
            'message' => $data['message'],
            'status' => 'new',
            'role' => 'visitante',
            'priority' => 'normal',
        ]);

        $this->notifyNewInquiry($inquiry->fresh());

        return response()->json([
            'success' => true,
            'message' => '¡Gracias! Recibimos tu mensaje y te responderemos a la brevedad.',
        ], 201);
    }
}
