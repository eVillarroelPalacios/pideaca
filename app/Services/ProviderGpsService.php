<?php

namespace App\Services;

use App\Models\Provider;
use App\Models\ServiceOrder;
use Illuminate\Support\Facades\Cache;

/**
 * Ubicacion en vivo del prestador (Modulo B).
 *
 * Se guarda en cache con vencimiento y NO en la base: la posicion es
 * efimera y tiene que dejar de ser valida en cuanto el prestador deja de
 * compartirla (cierra la app, pierde el permiso o termina el trabajo).
 *
 * Solo se acepta la posicion de un prestador que tiene un trabajo en camino
 * o en proceso: fuera de ese contexto no se comparte nada.
 */
class ProviderGpsService
{
    /** Minutos que se considera fresca la posicion. */
    public const TTL_MINUTES = 5;

    /**
     * Guarda la ultima posicion conocida del prestador.
     */
    public function report(
        Provider $provider,
        ServiceOrder $order,
        float $latitude,
        float $longitude,
        ?float $accuracy = null
    ): void {
        Cache::put($this->key($provider), [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
            'order_id' => (int) $order->id,
            'updated_at' => now()->toIso8601String(),
        ], now()->addMinutes(self::TTL_MINUTES));
    }

    /**
     * Ultima posicion compartida (null si no hay o si esta vencida).
     */
    public function read(Provider $provider): ?array
    {
        $posicion = Cache::get($this->key($provider));

        if (! is_array($posicion) || ! isset($posicion['latitude'], $posicion['longitude'])) {
            return null;
        }

        $lat = (float) $posicion['latitude'];
        $lng = (float) $posicion['longitude'];

        if ($lat === 0.0 && $lng === 0.0) {
            return null;
        }

        return $posicion;
    }

    /**
     * Deja de compartir la ubicacion.
     */
    public function clear(Provider $provider): void
    {
        Cache::forget($this->key($provider));
    }

    private function key(Provider $provider): string
    {
        return 'provider:gps:'.$provider->id;
    }
}
