<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Log;

/**
 * Valida el PIN de entrega cuando el comercio cierra un pedido.
 * Espeja la validacion del repartidor en DeliveryOrderController y
 * DriverController: asi cualquier cierre (prestador o repartidor) garantiza
 * que el cliente confirmo la entrega o el retiro con su PIN.
 */
class DeliveryPinValidator
{
    /**
     * @return array{success: bool, message: string}|null Null si el PIN es valido.
     */
    public function validate(Order $order, ?string $pin): ?array
    {
        $expected = trim((string) $order->delivery_pin);

        // Pedidos anteriores al PIN no tienen codigo: no se bloquea su cierre.
        if ($expected === '') {
            return null;
        }

        if ($pin !== null && trim($pin) === $expected) {
            return null;
        }

        if ($pin === null || trim($pin) === '') {
            return [
                'success' => false,
                'message' => 'Ingresá el PIN de entrega para cerrar el pedido.',
            ];
        }

        // Antifraude aditivo: cuenta intentos sin bloquear (el PIN correcto
        // sigue funcionando). A los 3 se registra para revision.
        $order->increment('delivery_pin_attempts');
        $attempts = (int) $order->fresh()->delivery_pin_attempts;

        if ($attempts >= 3) {
            Log::warning('PIN con 3+ intentos fallidos al cerrar pedido', [
                'order_id' => $order->id,
                'attempts' => $attempts,
            ]);
        }

        return [
            'success' => false,
            'message' => $attempts >= 3
                ? 'El PIN es incorrecto. Se marcó para revisión: pedile al cliente que genere uno nuevo.'
                : 'El PIN de entrega es incorrecto.',
        ];
    }
}
