<?php

namespace App\Services;

use App\Models\ServiceOrder;

/**
 * Ubicacion del prestador durante el trabajo (Modulo B).
 *
 * Es la misma logica que usa el seguimiento del reparto (MarketController
 * @driverLocation): sin GPS real, la posicion del prestador se interpola
 * entre la direccion del comercio y el domicilio del cliente segun el
 * tiempo que lleva en camino. Se marca 'simulated' para que la interfaz
 * sea honesta con el usuario.
 */
class ServiceTrackingService
{
    /** Ventana de tiempo en la que se supone que llega el prestador. */
    public const WINDOW_MINUTES = 30;

    /**
     * @return array{
     *     order_id: int,
     *     status: string,
     *     provider: array<string, mixed>|null,
     *     origin: array{latitude: float, longitude: float, label: string}|null,
     *     destination: array{latitude: float, longitude: float, label: string}|null,
     *     provider_location: array{latitude: float, longitude: float}|null,
     *     progress: float,
     *     eta_minutes: int|null,
     *     simulated: bool,
     *     map_available: bool
     * }
     */
    public function providerLocation(ServiceOrder $order): array
    {
        $order->loadMissing(['merchant.user.primaryAddress']);

        $provider = $order->merchant;

        $origin = null;

        if ($provider && $provider->user?->primaryAddress
            && $provider->user->primaryAddress->latitude !== null
            && $provider->user->primaryAddress->longitude !== null) {
            $origin = [
                'latitude' => (float) $provider->user->primaryAddress->latitude,
                'longitude' => (float) $provider->user->primaryAddress->longitude,
                'label' => $provider->business_name ?? 'El prestador',
            ];
        }

        $destination = null;

        if ($order->latitude !== null && $order->longitude !== null) {
            $destination = [
                'latitude' => (float) $order->latitude,
                'longitude' => (float) $order->longitude,
                'label' => 'Tu domicilio',
            ];
        }

        $trackable = $this->trackable($order);
        $mapAvailable = $trackable && $origin !== null && $destination !== null;

        $providerLocation = null;
        $etaMinutos = null;
        $progress = 0.0;

        if ($mapAvailable) {
            $windowMin = self::WINDOW_MINUTES;
            $elapsedMin = 0.0;

            if ($order->started_at) {
                $elapsedMin = min($windowMin, max(0.0, now()->diffInSeconds($order->started_at, true) / 60));
            }

            $progress = min(0.95, $elapsedMin / $windowMin);
            $etaMinutos = (int) max(1, round($windowMin - $elapsedMin));

            $providerLocation = [
                'latitude' => round($origin['latitude'] + ($destination['latitude'] - $origin['latitude']) * $progress, 6),
                'longitude' => round($origin['longitude'] + ($destination['longitude'] - $origin['longitude']) * $progress, 6),
            ];
        }

        return [
            'order_id' => (int) $order->id,
            'status' => $order->status,
            'provider' => $provider ? [
                'id' => (int) $provider->id,
                'business_name' => $provider->business_name,
                'phone' => $provider->phone,
                'whatsapp' => $provider->whatsapp,
                'zone' => $provider->zone,
            ] : null,
            'origin' => $origin,
            'destination' => $destination,
            'provider_location' => $providerLocation,
            'progress' => round($progress, 4),
            'eta_minutes' => $etaMinutos,
            'simulated' => true,
            'map_available' => $mapAvailable,
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Solo tiene sentido el mapa cuando el prestador salio a atender.
     */
    private function trackable(ServiceOrder $order): bool
    {
        return in_array($order->status, [
            ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            ServiceOrder::STATUS_IN_PROGRESS,
        ], true);
    }
}
