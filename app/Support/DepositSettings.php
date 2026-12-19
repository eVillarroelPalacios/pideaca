<?php

namespace App\Support;

use App\Models\CompanySetting;

/**
 * Configuracion de la sena de los trabajos de servicios.
 *
 * El porcentaje a cobrar al cliente se ajusta desde el panel de Dinero
 * (Comisiones) sin tocar codigo: queda guardado en la configuracion global
 * de la empresa (company_settings) con la clave
 * 'bookings.service_deposit_percent'.
 *
 * La comision de Mercado Pago la paga el prestador (se le descuenta de lo
 * que recibe al liquidar), asi que no se carga ningun porcentaje extra aca:
 * el cliente paga exactamente el porcentaje de sena configurado.
 */
class DepositSettings
{
    public const KEY = 'bookings.service_deposit_percent';

    /**
     * Porcentaje de sena a cobrar al cliente sobre el total aprobado.
     */
    public static function percent(): float
    {
        $raw = CompanySetting::get(self::KEY);

        if ($raw !== null && $raw !== '' && is_numeric($raw)) {
            $percent = (float) $raw;

            if ($percent >= 0 && $percent <= 100) {
                return $percent;
            }
        }

        return (float) config('bookings.service_deposit_percent', 10);
    }

    /**
     * Guardado del porcentaje (lo usa el panel de Dinero).
     */
    public static function savePercent(float $percent): void
    {
        CompanySetting::set(self::KEY, (string) $percent);
    }
}
