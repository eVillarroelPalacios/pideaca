<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Rutas por calle (OSRM) para el seguimiento en vivo del trabajo.
 *
 * Devuelve la geometria de la calle que une el comercio y el domicilio del
 * cliente, con la distancia y la duracion reales: eso permite dibujar el
 * recorrido (como en las apps de reparto) y estimar la llegada con datos de
 * trafico de calle y no con una ventana fija.
 *
 * Es a prueba de fallos: si OSRM no responde se devuelve null y el
 * seguimiento sigue con la linea recta. La respuesta se cachea porque una
 * ruta entre dos puntos no cambia.
 */
class RouteService
{
    /** Cuanto se cachea una ruta (horas). */
    private const CACHE_HOURS = 6;

    /** Timeout de la consulta (segundos). */
    private const TIMEOUT_SECONDS = 5;

    /** Maximo de puntos de la geometria que se devuelven al cliente. */
    private const MAX_POINTS = 400;

    /**
     * Ruta entre dos puntos.
     *
     * @param  array{latitude: float, longitude: float}  $origin
     * @param  array{latitude: float, longitude: float}  $destination
     * @return array{coordinates: array<int, array{latitude: float, longitude: float}>, distance_m: float, duration_s: float}|null
     */
    public function route(array $origin, array $destination): ?array
    {
        if ($this->invalid($origin) || $this->invalid($destination)) {
            return null;
        }

        $clave = $this->cacheKey($origin, $destination);

        $ruta = Cache::remember($clave, self::CACHE_HOURS * 3600, function () use ($origin, $destination) {
            return $this->fetch($origin, $destination);
        });

        return is_array($ruta) ? $ruta : null;
    }

    /**
     * Consulta a OSRM y normaliza la respuesta.
     *
     * @param  array{latitude: float, longitude: float}  $origin
     * @param  array{latitude: float, longitude: float}  $destination
     * @return array{coordinates: array<int, array{latitude: float, longitude: float}>, distance_m: float, duration_s: float}|null
     */
    private function fetch(array $origin, array $destination): ?array
    {
        $base = rtrim((string) config('services.osrm.base_url', 'https://router.project-osrm.org'), '/');

        $url = $base.'/route/v1/driving/'
            .$origin['longitude'].','.$origin['latitude'].';'
            .$destination['longitude'].','.$destination['latitude'];

        try {
            $respuesta = Http::withHeaders([
                'User-Agent' => (string) config('services.osrm.user_agent', 'PideAca/1.0'),
            ])
                ->timeout(self::TIMEOUT_SECONDS)
                ->get($url, ['overview' => 'full', 'geometries' => 'geojson']);
        } catch (\Throwable $e) {
            Log::warning('OSRM: no se pudo pedir la ruta: '.$e->getMessage());

            return null;
        }

        if (! $respuesta->successful()) {
            Log::warning('OSRM: la API respondio '.$respuesta->status().'.');

            return null;
        }

        $json = $respuesta->json();
        $primera = $json['routes'][0] ?? null;

        if (! is_array($primera) || ($json['code'] ?? '') !== 'Ok') {
            return null;
        }

        $coordenadas = $primera['geometry']['coordinates'] ?? null;

        if (! is_array($coordenadas) || $coordenadas === []) {
            return null;
        }

        $puntos = [];

        foreach ($coordenadas as $punto) {
            // OSRM devuelve [lon, lat].
            if (! is_array($punto) || count($punto) < 2) {
                continue;
            }

            $puntos[] = [
                'latitude' => round((float) $punto[1], 5),
                'longitude' => round((float) $punto[0], 5),
            ];
        }

        if ($puntos === []) {
            return null;
        }

        return [
            'coordinates' => $this->thin($puntos, self::MAX_POINTS),
            'distance_m' => (float) ($primera['distance'] ?? 0),
            'duration_s' => (float) ($primera['duration'] ?? 0),
        ];
    }

    /**
     * Reduce los puntos de la geometria para que el payload sea liviano
     * (se refresca cada 5 segundos).
     *
     * @param  array<int, array{latitude: float, longitude: float}>  $puntos
     * @return array<int, array{latitude: float, longitude: float}>
     */
    private function thin(array $puntos, int $max): array
    {
        $total = count($puntos);

        if ($total <= $max) {
            return $puntos;
        }

        $salto = $total / $max;
        $salida = [];

        for ($i = 0; $i < $total; $i += $salto) {
            $salida[] = $puntos[(int) $i];
        }

        // El ultimo punto siempre se conserva (es el destino).
        $ultimo = $puntos[$total - 1];

        if (end($salida) !== $ultimo) {
            $salida[] = $ultimo;
        }

        return $salida;
    }

    /**
     * @param  array{latitude: float, longitude: float}  $punto
     */
    private function invalid(array $punto): bool
    {
        $lat = (float) ($punto['latitude'] ?? 0);
        $lng = (float) ($punto['longitude'] ?? 0);

        if ($lat === 0.0 && $lng === 0.0) {
            return true;
        }

        return $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180;
    }

    /**
     * @param  array{latitude: float, longitude: float}  $origin
     * @param  array{latitude: float, longitude: float}  $destination
     */
    private function cacheKey(array $origin, array $destination): string
    {
        $a = round((float) $origin['latitude'], 4).','.round((float) $origin['longitude'], 4);
        $b = round((float) $destination['latitude'], 4).','.round((float) $destination['longitude'], 4);

        return 'ruta:'.md5($a.'|'.$b);
    }
}
