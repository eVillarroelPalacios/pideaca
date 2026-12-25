<?php

namespace App\Observers;

use App\Models\Order;
use App\Models\UserNotification;
use App\Services\PushNotifier;

/**
 * Avisos automáticos del ciclo de vida de un pedido de Mercado
 * (comercio gastronómico). Espejo de ServiceOrderObserver: observa al
 * modelo, así que se dispara desde la web y desde el API móvil sin
 * tocar controladores, y nunca interrumpe el flujo.
 */
class MarketOrderObserver
{
    public function __construct(private readonly PushNotifier $notifier) {}

    public function created(Order $order): void
    {
        // Pedido nuevo para el comercio.
        $this->notifier->notify(
            $order->provider?->user,
            UserNotification::TYPE_ORDER_ASSIGNED,
            'Nuevo pedido recibido',
            'Tenés un pedido nuevo para preparar.',
            $this->payload($order)
        );
    }

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        $customer = $order->user;
        $previousStatus = $order->getOriginal('status');

        match ($order->status) {
            Order::STATUS_CONFIRMED => $this->notifier->notify(
                $customer,
                UserNotification::TYPE_ORDER_CONFIRMED,
                'Pedido confirmado',
                'El comercio confirmó tu pedido y lo está preparando.',
                $this->payload($order)
            ),
            Order::STATUS_IN_PREPARATION => $this->notifier->notify(
                $customer,
                UserNotification::TYPE_ORDER_CONFIRMED,
                'Tu pedido se está preparando',
                'El comercio ya lo tiene en cocina.',
                $this->payload($order)
            ),
            Order::STATUS_ON_THE_WAY => $this->notifier->notify(
                $customer,
                UserNotification::TYPE_ORDER_DISPATCHED,
                $order->isTakeaway() ? '¡Tu pedido está listo para retirar!' : '¡Tu pedido va en camino!',
                $order->isTakeaway() ? 'Pasá a retirarlo cuando quieras.' : 'Te avisamos cuando llegue.',
                $this->payload($order)
            ),
            Order::STATUS_DELIVERED => $this->notifier->notify(
                $customer,
                UserNotification::TYPE_ORDER_COMPLETED,
                $order->isTakeaway() ? 'Pedido retirado' : 'Pedido entregado',
                $order->isTakeaway()
                    ? 'Gracias por tu compra. Contanos cómo te fue calificando al comercio.'
                    : 'Contanos cómo te fue calificando al comercio.',
                $this->payload($order)
            ),
            Order::STATUS_CANCELLED => $this->onCancelled($order, $customer, $previousStatus),
            default => null,
        };
    }

    private function onCancelled(Order $order, $customer, mixed $previousStatus): void
    {
        // Sin aviso si nunca salió de pendiente sin comercio enterado.
        if ($previousStatus === Order::STATUS_PENDING && ! $order->provider_id) {
            return;
        }

        $payload = $this->payload($order);

        $this->notifier->notify(
            $customer,
            UserNotification::TYPE_ORDER_CANCELLED,
            'Pedido cancelado',
            'El pedido fue cancelado.',
            $payload
        );

        $this->notifier->notify(
            $order->provider?->user,
            UserNotification::TYPE_ORDER_CANCELLED,
            'Pedido cancelado',
            'Un pedido fue cancelado.',
            $payload
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Order $order): array
    {
        return [
            'kind' => 'market',
            'order_id' => $order->id,
            'order_type' => 'commerce',
            'url' => '/my-orders?order_id='.$order->id,
        ];
    }
}
