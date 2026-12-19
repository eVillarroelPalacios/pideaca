<?php

namespace App\Services;

use App\Models\Charge;
use App\Models\ServiceOrder;

/**
 * Retencion de fondos en garantia (escrow) de las ordenes de servicio.
 *
 * La garantia vive en service_orders: HOLDING mientras los fondos retenidos
 * esperan la conformidad del cliente, RELEASED cuando se libera al prestador
 * y REFUNDED cuando se devuelve al cliente. El enganche con la pasarela de
 * pago se apoya sobre estos estados.
 *
 * La seña del trabajo (10% del total aprobado) se cobra por Mercado Pago y
 * queda retenida en la cuenta de PideAca: es la garantia de que la comision
 * se cobre al finalizar el trabajo.
 */
class ServiceEscrowService
{
    /**
     * Seña del trabajo: porcentaje configurado (10%) del total aprobado
     * (tarifa de visita + costo adicional del presupuesto).
     */
    public function depositFor(ServiceOrder $order): float
    {
        $total = (float) $order->total_amount;

        if ($total <= 0) {
            $total = (float) $order->visit_fee + (float) $order->additional_cost;
        }

        if ($total <= 0) {
            return 0.0;
        }

        $percent = (float) config('bookings.service_deposit_percent', 10);

        return round($total * $percent / 100, 2);
    }

    /**
     * Cobro de Mercado Pago de la orden (el de la seña).
     */
    public function depositCharge(ServiceOrder $order): ?Charge
    {
        return Charge::where('order_type', 'service_order')
            ->where('order_id', $order->id)
            ->first();
    }

    /**
     * ¿La seña ya fue pagada y verificada por Mercado Pago?
     *
     * Sin esto el trabajo no puede avanzar: es la compuerta que garantiza
     * que la comision de PideAca quede cubierta.
     */
    public function depositPaid(ServiceOrder $order): bool
    {
        $charge = $this->depositCharge($order);

        return $charge !== null && $charge->status === Charge::STATUS_VERIFIED;
    }

    /**
     * Deja asentada la seña pagada y los fondos retenidos en garantia.
     */
    public function applyDeposit(ServiceOrder $order, ?float $amount = null): ServiceOrder
    {
        $order->escrow_status = ServiceOrder::ESCROW_HOLDING;
        $order->deposit_amount = $amount ?? $this->depositFor($order);
        $order->save();

        return $order;
    }

    /**
     * Retiene la tarifa base de visita al abrir la orden.
     */
    public function holdVisitFee(ServiceOrder $order): ServiceOrder
    {
        $order->escrow_status = ServiceOrder::ESCROW_HOLDING;
        $order->total_amount = (float) $order->visit_fee;
        $order->save();

        return $order;
    }

    /**
     * Suma al importe retenido el costo adicional aprobado por el cliente.
     */
    public function applyApprovedEstimate(ServiceOrder $order): ServiceOrder
    {
        $order->escrow_status = ServiceOrder::ESCROW_HOLDING;
        $order->total_amount = (float) $order->visit_fee + (float) $order->additional_cost;
        $order->save();

        return $order;
    }

    /**
     * Libera los fondos retenidos al prestador (conformidad del cliente).
     */
    public function release(ServiceOrder $order): ServiceOrder
    {
        if ($order->escrow_status !== ServiceOrder::ESCROW_HOLDING) {
            return $order;
        }

        $order->escrow_status = ServiceOrder::ESCROW_RELEASED;
        $order->save();

        return $order;
    }

    /**
     * Devuelve los fondos retenidos al cliente (cancelacion o reclamo).
     */
    public function refund(ServiceOrder $order): ServiceOrder
    {
        if ($order->escrow_status !== ServiceOrder::ESCROW_HOLDING) {
            return $order;
        }

        $order->escrow_status = ServiceOrder::ESCROW_REFUNDED;
        $order->save();

        return $order;
    }
}
