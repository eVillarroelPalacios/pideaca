<?php

namespace App\Support;

use App\Models\ServiceOrder;
use App\Models\ServiceQuote;
use App\Services\ServiceEscrowService;

/**
 * Reglas de compuerta de las ordenes de servicio.
 *
 * Centraliza las validaciones que deben coincidir en web, API movil y UI:
 * un trabajo no puede cerrarse si todavia falta presupuesto (o su aprobacion)
 * o si la sena no fue pagada/verificada por Mercado Pago.
 */
class ServiceOrderGate
{
    /**
     * Motivo por el que NO se puede finalizar el servicio (null = se puede).
     *
     * @return array{code:string,message:string,deposit_amount?:float}|null
     */
    public static function completionBlocker(ServiceOrder $order, ?ServiceEscrowService $escrow = null): ?array
    {
        if ($order->status === ServiceOrder::STATUS_QUOTED) {
            return [
                'code' => 'PENDING_QUOTE',
                'message' => 'El trabajo tiene una cotizacion/presupuesto pendiente de aprobacion antes de poder completarlo.',
            ];
        }

        // Presupuesto por propuesta: el trabajo se asigna recien cuando el
        // cliente acepta una propuesta y paga la sena por Mercado Pago.
        if ($order->order_type === ServiceOrder::TYPE_QUOTE) {
            $accepted = $order->quotes()
                ->where('status', ServiceQuote::STATUS_ACCEPTED)
                ->exists();

            if (! $accepted) {
                return [
                    'code' => 'PENDING_QUOTE',
                    'message' => 'El cliente todavia no aprobo la propuesta de presupuesto.',
                ];
            }

            $escrow = $escrow ?: app(ServiceEscrowService::class);

            if (! $escrow->depositPaid($order, true)) {
                $deposit = $escrow->depositFor($order);

                return [
                    'code' => 'DEPOSIT_PAYMENT_REQUIRED',
                    'message' => 'El cliente tiene que pagar la seña antes de que puedas cerrar el trabajo.',
                    'deposit_amount' => $deposit,
                ];
            }

            return null;
        }

        // Flujo con presupuesto en el lugar (Urgencia / Cita programada):
        // primero se carga el presupuesto, el cliente lo aprueba y paga la
        // sena por MP; recien ahi el trabajo puede finalizarse.
        if (in_array($order->order_type, [ServiceOrder::TYPE_EMERGENCY, ServiceOrder::TYPE_SCHEDULED], true)) {
            if ((float) $order->additional_cost <= 0) {
                return [
                    'code' => 'BUDGET_REQUIRED',
                    'message' => 'Antes de finalizar tenés que cargar el presupuesto y que el cliente lo apruebe.',
                ];
            }

            $escrow = $escrow ?: app(ServiceEscrowService::class);

            if (! $escrow->depositPaid($order, true)) {
                $deposit = $escrow->depositFor($order);

                return [
                    'code' => 'DEPOSIT_PAYMENT_REQUIRED',
                    'message' => 'El cliente tiene que pagar la seña antes de que puedas cerrar el trabajo.',
                    'deposit_amount' => $deposit,
                ];
            }
        }

        return null;
    }
}
