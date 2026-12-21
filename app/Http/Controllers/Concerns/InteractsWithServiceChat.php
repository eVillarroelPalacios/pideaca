<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderMessage;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\PushNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Chat del trabajo (Modulo B): la conversacion entre el cliente y el
 * prestador de una orden de servicio.
 *
 * Solo los dos involved pueden leer y escribir: un tercero no tiene acceso
 * a la conversacion de un trabajo que no es suyo. Cada mensaje avisale al
 * otro por push, asi sabe que hay novedades aunque no tenga el chat
 * abierto.
 */
trait InteractsWithServiceChat
{
    /** Cuantos mensajes devuelve cada consulta (el chat se refresca por polling). */
    private const CHAT_PAGE = 50;

    /** Maximo de caracteres por mensaje. */
    private const CHAT_MAX = 1000;

    /**
     * Mensajes del chat + cuantos hay sin leer del otro lado.
     */
    protected function chatMessages(ServiceOrder $order, User $user): JsonResponse
    {
        if (! $this->chatAllowed($order, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Ese trabajo no es tuyo.',
            ], 404);
        }

        $messages = ServiceOrderMessage::where('service_order_id', $order->id)
            ->with('sender:id,name,phone')
            ->orderByDesc('id')
            ->limit(self::CHAT_PAGE)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (ServiceOrderMessage $message) => [
                'id' => (int) $message->id,
                'body' => $message->body,
                'mine' => (int) $message->sender_user_id === (int) $user->id,
                'sender' => [
                    'id' => (int) ($message->sender?->id ?? 0),
                    'name' => $message->sender?->name ?? 'PideAca',
                    'role' => $this->chatRole($order, $message->sender),
                ],
                'created_at' => $message->created_at?->toIso8601String(),
                'read_at' => $message->read_at?->toIso8601String(),
            ]);

        $unread = ServiceOrderMessage::where('service_order_id', $order->id)
            ->where('sender_user_id', '!=', $user->id)
            ->whereNull('read_at')
            ->count();

        return response()->json([
            'success' => true,
            'data' => [
                'order_id' => (int) $order->id,
                'messages' => $messages,
                'unread_count' => $unread,
            ],
        ]);
    }

    /**
     * Envia un mensaje al otro lado del chat.
     */
    protected function chatSend(Request $request, ServiceOrder $order, User $user): JsonResponse
    {
        if (! $this->chatAllowed($order, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Ese trabajo no es tuyo.',
            ], 404);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:'.self::CHAT_MAX],
        ]);

        $body = trim($data['body']);

        if ($body === '') {
            return response()->json([
                'success' => false,
                'message' => 'El mensaje esta vacio.',
                'errors' => ['body' => ['El mensaje esta vacio.']],
            ], 422);
        }

        try {
            $message = ServiceOrderMessage::create([
                'service_order_id' => $order->id,
                'sender_user_id' => $user->id,
                'body' => $body,
            ]);
        } catch (\Throwable $e) {
            Log::error('Chat: no se pudo guardar el mensaje de la orden #'.$order->id.': '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'No pudimos enviar el mensaje. Intentá de nuevo.',
            ], 500);
        }

        $this->chatNotify($order, $user, $body);

        return response()->json([
            'success' => true,
            'data' => [
                'message' => [
                    'id' => (int) $message->id,
                    'body' => $message->body,
                    'mine' => true,
                    'sender' => [
                        'id' => (int) $user->id,
                        'name' => $user->name,
                        'role' => $this->chatRole($order, $user),
                    ],
                    'created_at' => $message->created_at?->toIso8601String(),
                    'read_at' => null,
                ],
            ],
        ]);
    }

    /**
     * Marca como leidos los mensajes del otro lado.
     */
    protected function chatMarkRead(ServiceOrder $order, User $user): JsonResponse
    {
        if (! $this->chatAllowed($order, $user)) {
            return response()->json([
                'success' => false,
                'message' => 'Ese trabajo no es tuyo.',
            ], 404);
        }

        ServiceOrderMessage::where('service_order_id', $order->id)
            ->where('sender_user_id', '!=', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['success' => true]);
    }

    /**
     * El chat es del cliente y del prestador de esa orden: nadie mas.
     */
    private function chatAllowed(ServiceOrder $order, User $user): bool
    {
        if ((int) $order->customer_id === (int) $user->id) {
            return true;
        }

        $provider = $user->provider;

        return $provider !== null && (int) $order->merchant_id === (int) $provider->id;
    }

    /**
     * Que lado del chat es el usuario (cliente o prestador).
     */
    private function chatRole(ServiceOrder $order, ?User $user): string
    {
        if (! $user) {
            return 'otro';
        }

        if ((int) $order->customer_id === (int) $user->id) {
            return 'cliente';
        }

        $provider = $user->provider;

        if ($provider && (int) $order->merchant_id === (int) $provider->id) {
            return 'prestador';
        }

        return 'otro';
    }

    /**
     * Avisa al otro lado que hay un mensaje nuevo.
     */
    private function chatNotify(ServiceOrder $order, User $sender, string $body): void
    {
        try {
            $receiver = $this->chatReceiver($order, $sender);

            if (! $receiver) {
                return;
            }

            app(PushNotifier::class)->notify(
                $receiver,
                UserNotification::TYPE_CHAT_MESSAGE,
                $sender->name.' te escribió',
                mb_substr($body, 0, 120),
                [
                    'kind' => 'service',
                    'order_id' => (int) $order->id,
                    'url' => '/request/'.$order->id,
                ],
            );
        } catch (\Throwable $e) {
            Log::warning('Chat: no se pudo avisar del mensaje nuevo: '.$e->getMessage());
        }
    }

    /**
     * El otro lado del chat (el que no mando el mensaje).
     */
    private function chatReceiver(ServiceOrder $order, User $sender): ?User
    {
        if ((int) $order->customer_id === (int) $sender->id) {
            return $order->merchant?->user;
        }

        return $order->customer;
    }
}
