<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Disputas "no me llegó" + reembolsos. 100% aditivo: vive en la tabla
 * order_disputes, nunca toca la máquina de estados del pedido ni el flujo
 * de cobro/liquidación existente. El reembolso es vía API de MP; si MP no
 * responde, la disputa queda abierta y el pedido sigue su curso.
 */
class OrderDisputeService
{
    public function __construct(
        protected MercadoPagoGateway $gateway,
        protected CheckoutService $checkout
    ) {}

    /**
     * El comprador reporta un problema. Solo el dueño, solo una abierta.
     */
    public function open(Order $order, User $reporter, string $reason): OrderDispute
    {
        if ((int) $order->user_id !== (int) $reporter->id) {
            throw ValidationException::withMessages(['order' => 'Solo el comprador puede reportar este pedido.']);
        }

        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => 'Contanos qué pasó (hasta 500 caracteres).']);
        }

        if (! in_array($order->status, [
            Order::STATUS_CONFIRMED,
            Order::STATUS_IN_PREPARATION,
            Order::STATUS_ON_THE_WAY,
            Order::STATUS_DELIVERED,
        ], true)) {
            throw ValidationException::withMessages(['order' => 'Este pedido todavía no se puede reclamar.']);
        }

        $open = OrderDispute::where('order_id', $order->id)
            ->where('status', OrderDispute::STATUS_OPEN)
            ->first();

        if ($open) {
            return $open;
        }

        return OrderDispute::create([
            'order_id' => $order->id,
            'reporter_id' => $reporter->id,
            'reason' => $reason,
            'status' => OrderDispute::STATUS_OPEN,
        ]);
    }

    /**
     * El comprador genera un PIN nuevo (olvidado). Invalida el anterior y
     * resetea los intentos. Solo el dueño y si aún no se entregó/canceló.
     */
    public function regeneratePin(Order $order, User $user): Order
    {
        if ((int) $order->user_id !== (int) $user->id) {
            throw ValidationException::withMessages(['order' => 'Solo el comprador puede ver el PIN.']);
        }

        if (in_array($order->status, [Order::STATUS_DELIVERED, Order::STATUS_CANCELLED], true)
            || $order->delivery_status === 'delivered') {
            throw ValidationException::withMessages(['order' => 'Este pedido ya se cerró.']);
        }

        $order->update([
            'delivery_pin' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
            'delivery_pin_attempts' => 0,
        ]);

        return $order->fresh();
    }

    /**
     * Mediación del Admin: reembolsar (total o parcial vía MP), liberar
     * (el dinero sigue su curso normal) o rechazar el reclamo.
     */
    public function resolve(OrderDispute $dispute, User $admin, string $resolution, ?string $notes = null, ?float $amount = null): OrderDispute
    {
        if (! in_array($resolution, [
            OrderDispute::RESOLUTION_REFUNDED,
            OrderDispute::RESOLUTION_RELEASED,
            OrderDispute::RESOLUTION_REJECTED,
        ], true)) {
            throw ValidationException::withMessages(['resolution' => 'Resolución inválida.']);
        }

        if ($dispute->status !== OrderDispute::STATUS_OPEN) {
            return $dispute;
        }

        return DB::transaction(function () use ($dispute, $admin, $resolution, $notes, $amount) {
            $refunded = 0.0;

            if ($resolution === OrderDispute::RESOLUTION_REFUNDED) {
                $refunded = $this->refundOrder($dispute->order, $amount);
            }

            $dispute->update([
                'status' => OrderDispute::STATUS_RESOLVED,
                'resolved_by' => $admin->id,
                'resolution' => $resolution,
                'resolution_notes' => $notes !== null ? mb_substr(trim($notes), 0, 1000) : ($resolution === OrderDispute::RESOLUTION_REFUNDED ? 'Reembolso $'.$refunded : null),
                'resolved_at' => now(),
            ]);

            return $dispute->fresh();
        });
    }

    /**
     * Reembolso total o parcial vía MP. Devuelve el monto efectivamente
     * devuelto. Nunca rompe: si no hay cobro MP verificado o MP falla,
     * devuelve 0 y deja la disputa abierta para gestión manual.
     */
    public function refundOrder(Order $order, ?float $amount = null): float
    {
        $charge = Charge::where('order_type', 'order')
            ->where('order_id', $order->id)
            ->where('status', Charge::STATUS_VERIFIED)
            ->where('method', Charge::METHOD_MERCADOPAGO)
            ->latest('id')
            ->first();

        if (! $charge) {
            return 0.0;
        }

        // transaction_reference guarda el payment id de MP tras el webhook;
        // si aún es la preferencia (no numérico), no hay a quién reembolsar.
        $paymentId = (string) ($charge->transaction_reference ?? '');

        if ($paymentId === '' || ! ctype_digit($paymentId)) {
            Log::warning('Disputa sin payment id MP para reembolsar', ['charge_id' => $charge->id]);

            return 0.0;
        }

        $already = (float) ($charge->refunded_amount ?? 0);
        $max = max(0.0, (float) $charge->amount - $already);

        if ($max <= 0) {
            return 0.0;
        }

        $wanted = $amount !== null && $amount > 0 ? min($amount, $max) : $max;

        $token = null;
        if ($charge->split_marketplace) {
            $sellerId = $this->checkout->sellerUserId('order', $order->id);
            $token = $sellerId ? $this->checkout->sellerToken($sellerId) : null;
        }

        try {
            $refund = $this->gateway->refundPayment($paymentId, $wanted, $token);
        } catch (\Throwable $e) {
            Log::warning('Reembolso MP falló: '.$e->getMessage(), ['charge_id' => $charge->id]);

            return 0.0;
        }

        if (! is_array($refund)) {
            Log::warning('MP rechazó el reembolso', ['charge_id' => $charge->id, 'payment_id' => $paymentId]);

            return 0.0;
        }

        $charge->update(['refunded_amount' => $already + $wanted]);

        return round($wanted, 2);
    }

    /**
     * Cancelación temprana (antes de que el comercio confirme): si ya se
     * había pagado por MP, intenta el reembolso total automático. Nunca
     * rompe la cancelación: si MP falla, solo lo registra.
     */
    public function refundOnEarlyCancel(Order $order): float
    {
        if ($order->status !== Order::STATUS_CANCELLED) {
            return 0.0;
        }

        try {
            return $this->refundOrder($order);
        } catch (\Throwable $e) {
            Log::warning('Reembolso auto por cancelación falló: '.$e->getMessage(), ['order_id' => $order->id]);

            return 0.0;
        }
    }
}
