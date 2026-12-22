<?php

namespace App\Services;

use App\Models\Address;
use App\Models\ServiceOrder;

/**
 * Ubicacion del prestador durante el trabajo (Modulo B).
 *
 * Es la misma logica que usa el seguimiento del reparto (MarketController
 * @driverLocation) pero con la ruta real de calle (OSRM): la posicion del
 * prestador avanza sobre la geometria del recorrido y el ETA sale de la
 * duracion real, no de una ventana fija.
 *
 * La posicion en si es estimada (mismo criterio que el reparto): no se pide
 * GPS al prestador. La respuesta lo marca como 'simulated' para que la
 * interfaz sea honesta con el usuario.
 */
class ServiceTrackingService
{
    /** Ventana de tiempo en la que se supone que llega el prestador (si OSRM no responde). */
    public const WINDOW_MINUTES = 30;

    public function __construct(
        private readonly RouteService $routes,
        private readonly GeocodingService $geocoding,
        private readonly ProviderGpsService $gps
    ) {}

    /**
     * @return array{
     *     order_id: int,
     *     status: string,
     *     provider: array<string, mixed>|null,
     *     origin: array{latitude: float, longitude: float, label: string, address: string|null}|null,
     *     destination: array{latitude: float, longitude: float, label: string, address: string|null}|null,
     *     provider_location: array{latitude: float, longitude: float}|null,
     *     route: array<int, array{latitude: float, longitude: float}>|null,
     *     route_distance_m: float|null,
     *     route_duration_s: float|null,
     *     progress: float,
     *     eta_minutes: int|null,
     *     position_source: string,
     *     simulated: bool,
     *     map_available: bool,
     *     map_reason: string|null
     * }
     */
    public function providerLocation(ServiceOrder $order): array
    {
        $order->loadMissing([
            'merchant.user.primaryAddress.province',
            'merchant.user.primaryAddress.country',
            'customer.primaryAddress.province',
            'customer.primaryAddress.country',
        ]);

        $provider = $order->merchant;

        $origin = $this->point(
            $provider?->user?->primaryAddress,
            $provider?->business_name ?? 'El prestador'
        );

        $destination = $this->destination($order);

        $trackable = $this->trackable($order);

        // Posicion real del prestador (si la esta compartiendo): manda sobre
        // la estimada y la ruta arranca desde donde esta ahora.
        $posicionReal = $trackable && $provider ? $this->gps->read($provider) : null;

        // Ruta real de calle entre el comercio y el domicilio (o entre la
        // posicion real del prestador y el domicilio).
        $ruta = null;
        $origenRuta = $posicionReal ?? $origin;

        if ($trackable && $origenRuta !== null && $destination !== null) {
            $ruta = $this->routes->route($origenRuta, $destination);
        }

        $mapAvailable = $trackable && $origin !== null && $destination !== null;

        // Por que no hay mapa: sirve para decirle al cliente que falta (y al
        // prestador que cargue su direccion).
        $mapReason = null;

        if (! $trackable) {
            $mapReason = 'not_dispatched';
        } elseif ($origin === null) {
            $mapReason = 'provider_address';
        } elseif ($destination === null) {
            $mapReason = 'client_address';
        }

        $providerLocation = null;
        $etaMinutos = null;
        $progress = 0.0;
        $positionSource = 'estimated';

        if ($mapAvailable) {
            if ($posicionReal) {
                // Posicion real: el prestador se ve donde esta, y el tiempo
                // de llegada sale de la ruta desde ahi.
                $providerLocation = [
                    'latitude' => (float) $posicionReal['latitude'],
                    'longitude' => (float) $posicionReal['longitude'],
                ];
                $progress = 1.0;
                $etaMinutos = isset($ruta['duration_s'])
                    ? (int) max(1, round((float) $ruta['duration_s'] / 60))
                    : null;
                $positionSource = 'gps';
            } else {
                $coordenadas = $ruta['coordinates'] ?? [
                    ['latitude' => $origin['latitude'], 'longitude' => $origin['longitude']],
                    ['latitude' => $destination['latitude'], 'longitude' => $destination['longitude']],
                ];

                $distancia = (float) ($ruta['distance_m'] ?? 0);
                $duracion = (float) ($ruta['duration_s'] ?? 0);

                // Con ruta real el avance es sobre la duracion real; sin ruta
                // se usa la ventana de 30 minutos.
                $ventanaMin = $duracion > 0 ? ($duracion / 60) : self::WINDOW_MINUTES;
                $elapsedMin = 0.0;

                if ($order->started_at) {
                    $elapsedMin = min($ventanaMin, max(0.0, now()->diffInSeconds($order->started_at, true) / 60));
                }

                $progress = min(0.95, $ventanaMin > 0 ? ($elapsedMin / $ventanaMin) : 0.0);

                $providerLocation = $this->pointAlong($coordenadas, $progress) ?? [
                    'latitude' => $origin['latitude'],
                    'longitude' => $origin['longitude'],
                ];

                $restante = $ventanaMin - $elapsedMin;
                $etaMinutos = (int) max(1, round($restante));
            }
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
            'route' => $ruta['coordinates'] ?? null,
            'route_distance_m' => isset($ruta['distance_m']) ? (float) $ruta['distance_m'] : null,
            'route_duration_s' => isset($ruta['duration_s']) ? (float) $ruta['duration_s'] : null,
            'progress' => round($progress, 4),
            'eta_minutes' => $etaMinutos,
            'position_source' => $positionSource,
            'simulated' => $positionSource !== 'gps',
            'map_available' => $mapAvailable,
            'map_reason' => $mapReason,
            'updated_at' => $order->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Destino del recorrido: el domicilio del cliente.
     *
     * Primero las coordenadas que mando el cliente al pedir el servicio;
     * si no hay, la direccion principal del cliente (que queda geocodificada
     * al guardarse) y, como ultimo recurso, se geocodifica al vuelo.
     */
    private function destination(ServiceOrder $order): ?array
    {
        if ($order->latitude !== null && $order->longitude !== null) {
            $lat = (float) $order->latitude;
            $lng = (float) $order->longitude;

            if ($lat !== 0.0 || $lng !== 0.0) {
                return [
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'label' => 'Tu domicilio',
                    'address' => $this->addressText($order->customer?->primaryAddress),
                ];
            }
        }

        return $this->point($order->customer?->primaryAddress, 'Tu domicilio');
    }

    /**
     * Punto de una direccion.
     *
     * Si la direccion todavia no tiene coordenadas (por ejemplo, porque se
     * cargo desde la web) se geocodifica al vuelo y se persiste: asi el
     * mapa del seguimiento funciona sin que nadie tenga que tocar su perfil.
     *
     * @return array{latitude: float, longitude: float, label: string, address: string|null}|null
     */
    private function point(?Address $direccion, string $label): ?array
    {
        if (! $direccion) {
            return null;
        }

        if ($direccion->latitude !== null && $direccion->longitude !== null) {
            $lat = (float) $direccion->latitude;
            $lng = (float) $direccion->longitude;

            if ($lat !== 0.0 || $lng !== 0.0) {
                return [
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'label' => $label,
                    'address' => $this->addressText($direccion),
                ];
            }
        }

        return $this->geocodePoint($direccion, $label);
    }

    /**
     * Geocodifica una direccion y la deja guardada con sus coordenadas.
     *
     * @return array{latitude: float, longitude: float, label: string, address: string|null}|null
     */
    private function geocodePoint(Address $direccion, string $label): ?array
    {
        $coordenadas = $this->geocoding->geocodeAddress(
            $direccion->street,
            $direccion->number,
            $direccion->province?->name,
            $direccion->country?->name
        );

        if (! $coordenadas) {
            return null;
        }

        // Se persiste para no volver a consultar.
        $direccion->update([
            'latitude' => $coordenadas['latitude'],
            'longitude' => $coordenadas['longitude'],
        ]);

        return [
            'latitude' => (float) $coordenadas['latitude'],
            'longitude' => (float) $coordenadas['longitude'],
            'label' => $label,
            'address' => $this->addressText($direccion),
        ];
    }

    /**
     * Direccion en texto (calle + numero + piso) para mostrarla en la card
     * del prestador.
     */
    private function addressText(?Address $direccion): ?string
    {
        if (! $direccion) {
            return null;
        }

        $calle = trim((string) $direccion->street);

        if ($calle === '') {
            return null;
        }

        $numero = trim((string) $direccion->number);
        $piso = trim((string) $direccion->floor_apartment);

        $texto = $calle.($numero !== '' ? ' '.$numero : '');

        if ($piso !== '') {
            $texto .= ', '.$piso;
        }

        return $texto;
    }

    /**
     * Punto de la geometria al avance indicado (por distancia acumulada),
     * para que la posicion del prestador avance sobre la calle.
     *
     * @param  array<int, array{latitude: float, longitude: float}>  $coordenadas
     * @return array{latitude: float, longitude: float}|null
     */
    private function pointAlong(array $coordenadas, float $progress): ?array
    {
        if ($coordenadas === []) {
            return null;
        }

        if (count($coordenadas) === 1) {
            return $coordenadas[0];
        }

        $distancias = [];
        $total = 0.0;
        $distancias[0] = 0.0;

        for ($i = 1; $i < count($coordenadas); $i++) {
            $total += $this->distance($coordenadas[$i - 1], $coordenadas[$i]);
            $distancias[$i] = $total;
        }

        if ($total <= 0.0) {
            return $coordenadas[0];
        }

        $objetivo = $total * max(0.0, min(1.0, $progress));

        for ($i = 1; $i < count($coordenadas); $i++) {
            if ($distancias[$i] >= $objetivo) {
                $previo = $distancias[$i - 1];
                $tramo = $distancias[$i] - $previo;
                $frac = $tramo > 0 ? ($objetivo - $previo) / $tramo : 0;

                return [
                    'latitude' => round($coordenadas[$i - 1]['latitude'] + ($coordenadas[$i]['latitude'] - $coordenadas[$i - 1]['latitude']) * $frac, 6),
                    'longitude' => round($coordenadas[$i - 1]['longitude'] + ($coordenadas[$i]['longitude'] - $coordenadas[$i - 1]['longitude']) * $frac, 6),
                ];
            }
        }

        return $coordenadas[count($coordenadas) - 1];
    }

    /**
     * Distancia en metros entre dos puntos (formula del haverine, suficiente
     * para interpolar sobre la geometria).
     *
     * @param  array{latitude: float, longitude: float}  $a
     * @param  array{latitude: float, longitude: float}  $b
     */
    private function distance(array $a, array $b): float
    {
        $radio = 6371000.0;
        $dLat = deg2rad($b['latitude'] - $a['latitude']);
        $dLng = deg2rad($b['longitude'] - $a['longitude']);

        $lat1 = deg2rad($a['latitude']);
        $lat2 = deg2rad($b['latitude']);

        $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;

        return 2 * $radio * asin(min(1.0, sqrt($h)));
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
