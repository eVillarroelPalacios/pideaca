<?php

namespace App\Http\Controllers;

use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Campana de notificaciones del panel web (sin base nueva: lee/escribe
 * user_notifications, la misma tabla que alimenta la app móvil).
 */
class NotificationController extends Controller
{
    /**
     * Últimas 10 + contador de no leídas para la campana del NAV.
     */
    public function recent(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        $user = Auth::user();

        $items = $user->userNotifications()->orderByDesc('id')->limit(10)->get()->map(fn (UserNotification $n) => [
            'id' => $n->id,
            'type' => $n->type,
            'title' => $n->title,
            'body' => $n->body,
            'data' => $n->data ?? [],
            'read_at' => $n->read_at?->toIso8601String(),
            'created_at' => $n->created_at?->toIso8601String(),
        ])->values()->all();

        return response()->json([
            'success' => true,
            'unread_count' => (int) $user->userNotifications()->whereNull('read_at')->count(),
            'data' => $items,
        ]);
    }

    /**
     * Marca una notificación como leída (solo la propia).
     */
    public function read(Request $request, UserNotification $notification)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        if ((int) $notification->user_id !== (int) Auth::id()) {
            return response()->json(['success' => false, 'message' => 'No encontrada.'], 404);
        }

        $notification->markAsRead();

        return response()->json(['success' => true]);
    }

    /**
     * Marca todas como leídas.
     */
    public function readAll(Request $request)
    {
        if (! Auth::check()) {
            return response()->json(['error' => 'No autenticado'], 401);
        }

        Auth::user()->userNotifications()->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['success' => true]);
    }
}
