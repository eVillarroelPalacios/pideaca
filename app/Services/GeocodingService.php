<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Country;
use App\Models\Region;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Geocodificación server-side (Nominatim/OpenStreetMap).
 *
 * Se usa al guardar direcciones para que latitud/longitud queden persistidas
 * en la base y el filtro de distancia del buscador público pueda medir de
 * verdad en vez de adivinar por texto. Diseñado para fallar en silencio:
 * si el servicio no responde, devuelve null y el guardado sigue igual.
 *
 * Se respeta la política de uso de Nominatim: User-Agent identificable,
 * timeout corto y caché larga (las direcciones no se mueven).
 */
class GeocodingService
{
    private const ENDPOINT = 'https://nominatim.openstreetmap.org/search';

    private const USER_AGENT = 'PideAca/1.0 (+https://pideaca.com)';

    private const TIMEOUT_SECONDS = 8;

    private const CACHE_TTL_DAYS = 30;

    /**
     * Geocodifica una dirección estructurada.
     *
     * Intenta primero con calle + número y, si no hay match, reintenta sin
     * el número (los números suelen romper el match por abreviaturas).
     * Sin calle no se consulta: un centroide de provincia/país como
     * coordenada de la dirección sería engañoso para el filtro.
     *
     * @return array{latitude: float, longitude: float}|null
     */
    public function geocodeAddress(?string $street, ?string $number, ?string $provinceName, ?string $countryName): ?array
    {
        $street = trim((string) $street);

        if ($street === '') {
            return null;
        }

        $queries = [
            $this->buildQuery($street, $number, $provinceName, $countryName),
            $this->buildQuery($street, null, $provinceName, $countryName),
        ];

        foreach (array_unique(array_filter($queries)) as $query) {
            $point = $this->geocodeQuery($query);

            if ($point !== null) {
                return $point;
            }
        }

        return null;
    }

    /**
     * Política de coordenadas al guardar una dirección a partir de los datos
     * ya validados (con country_id / province_id).
     *
     * - Si el cliente manda lat/lng (GPS del móvil), esos ganan.
     * - Si el texto no cambió y ya hay coordenadas, se conservan (nunca se
     *   pisan con null a ciegas).
     * - Si el texto cambió (o nunca hubo coordenadas), se geocodifica.
     *
     * @param array{country_id?: mixed, province_id?: mixed, street?: ?string, number?: ?string, latitude?: mixed, longitude?: mixed} $data
     * @return array{latitude: ?float, longitude: ?float}
     */
    public function resolveFromIds(array $data, ?Address $existing): array
    {
        $lat = isset($data['latitude']) && is_numeric($data['latitude']) ? (float) $data['latitude'] : null;
        $lng = isset($data['longitude']) && is_numeric($data['longitude']) ? (float) $data['longitude'] : null;

        if ($lat !== null && $lng !== null) {
            return ['latitude' => $lat, 'longitude' => $lng];
        }

        $changed = $existing === null
            || (int) $existing->country_id !== (int) ($data['country_id'] ?? 0)
            || (int) ($existing->province_id ?? 0) !== (int) ($data['province_id'] ?? 0)
            || $this->norm($existing->street) !== $this->norm($data['street'] ?? null)
            || $this->norm($existing->number) !== $this->norm($data['number'] ?? null);

        if (! $changed && $existing->latitude !== null && $existing->longitude !== null) {
            return ['latitude' => (float) $existing->latitude, 'longitude' => (float) $existing->longitude];
        }

        $countryName = isset($data['country_id']) && $data['country_id'] !== null && $data['country_id'] !== ''
            ? $this->asNullableString(Country::whereKey($data['country_id'])->value('name'))
            : null;
        $provinceName = ! empty($data['province_id'])
            ? $this->asNullableString(Region::whereKey($data['province_id'])->value('name'))
            : null;

        $point = $this->geocodeAddress($data['street'] ?? null, $data['number'] ?? null, $provinceName, $countryName);

        return $point ?? ['latitude' => null, 'longitude' => null];
    }

    /**
     * Política de coordenadas cuando ya se tienen los nombres (calle,
     * provincia, país) en vez de los ids.
     *
     * @param array{street?: ?string, number?: ?string, province?: ?string, country?: ?string, latitude?: mixed, longitude?: mixed} $data
     * @return array{latitude: ?float, longitude: ?float}
     */
    public function resolveForAddress(array $data, ?Address $existing, bool $textChanged): array
    {
        $lat = isset($data['latitude']) && is_numeric($data['latitude']) ? (float) $data['latitude'] : null;
        $lng = isset($data['longitude']) && is_numeric($data['longitude']) ? (float) $data['longitude'] : null;

        if ($lat !== null && $lng !== null) {
            return ['latitude' => $lat, 'longitude' => $lng];
        }

        if (! $textChanged && $existing && $existing->latitude !== null && $existing->longitude !== null) {
            return ['latitude' => (float) $existing->latitude, 'longitude' => (float) $existing->longitude];
        }

        $point = $this->geocodeAddress(
            $data['street'] ?? null,
            $data['number'] ?? null,
            $data['province'] ?? null,
            $data['country'] ?? null
        );

        if ($point === null) {
            return ['latitude' => null, 'longitude' => null];
        }

        return $point;
    }

    private function norm(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
    }

    private function asNullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    private function buildQuery(?string $street, ?string $number, ?string $provinceName, ?string $countryName): ?string
    {
        $streetLine = trim(trim((string) $street) . ' ' . trim((string) $number));

        $parts = array_filter([
            $streetLine !== '' ? $streetLine : null,
            trim((string) $provinceName) !== '' ? trim((string) $provinceName) : null,
            trim((string) $countryName) !== '' ? trim((string) $countryName) : null,
        ]);

        if (empty($parts)) {
            return null;
        }

        return implode(', ', $parts);
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     */
    private function geocodeQuery(string $query): ?array
    {
        $key = 'geocode:v1:' . md5(mb_strtolower(trim($query)));

        return Cache::remember($key, now()->addDays(self::CACHE_TTL_DAYS), function () use ($query) {
            try {
                $response = Http::withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Referer' => 'https://pideaca.com/',
                    'Accept' => 'application/json',
                ])
                    ->timeout(self::TIMEOUT_SECONDS)
                    ->retry(1, 500)
                    ->get(self::ENDPOINT, [
                        'format' => 'jsonv2',
                        'limit' => 1,
                        'accept-language' => 'es',
                        'q' => $query,
                    ]);

                if (! $response->successful()) {
                    return null;
                }

                $first = $response->json()[0] ?? null;

                if (! is_array($first)) {
                    return null;
                }

                $lat = isset($first['lat']) ? (float) $first['lat'] : NAN;
                $lng = isset($first['lon']) ? (float) $first['lon'] : NAN;

                if (! is_finite($lat) || ! is_finite($lng)) {
                    return null;
                }

                return ['latitude' => $lat, 'longitude' => $lng];
            } catch (\Throwable $e) {
                Log::warning('Geocoding falló, se guarda sin coordenadas.', [
                    'query' => $query,
                    'error' => $e->getMessage(),
                ]);

                return null;
            }
        });
    }
}
