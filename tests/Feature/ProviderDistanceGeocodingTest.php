<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Country;
use App\Models\Provider;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\GeocodingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Filtro de distancia del buscador público.
 *
 * Cubre la geocodificación server-side al guardar direcciones (se persiste
 * lat/lng y nunca se pisan con null a ciegas) y que el listado público
 * exponga las coordenadas reales en cada tarjeta para que el radio se
 * respete de forma estricta.
 */
class ProviderDistanceGeocodingTest extends TestCase
{
    use RefreshDatabase;

    private GeocodingService $geocoding;

    protected function setUp(): void
    {
        parent::setUp();

        $this->geocoding = app(GeocodingService::class);
    }

    public function test_geocode_parses_nominatim_response_and_caches(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-34.603722', 'lon' => '-58.381592'],
            ], 200),
        ]);

        $first = $this->geocoding->geocodeAddress('Av. San Martín', '1234', 'Buenos Aires', 'Argentina');
        $second = $this->geocoding->geocodeAddress('Av. San Martín', '1234', 'Buenos Aires', 'Argentina');

        $this->assertSame(['latitude' => -34.603722, 'longitude' => -58.381592], $first);
        $this->assertSame($first, $second);
        Http::assertSentCount(1);
    }

    public function test_geocode_returns_null_when_no_match(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response([], 200)]);

        $this->assertNull($this->geocoding->geocodeAddress('Calle Inexistente', '9999', 'Buenos Aires', 'Argentina'));
    }

    public function test_geocode_returns_null_on_server_error_without_throwing(): void
    {
        Http::fake(['nominatim.openstreetmap.org/*' => Http::response('error', 500)]);

        $this->assertNull($this->geocoding->geocodeAddress('Av. San Martín', '1234', 'Buenos Aires', 'Argentina'));
    }

    public function test_geocode_skips_query_without_street(): void
    {
        Http::preventStrayRequests();

        $this->assertNull($this->geocoding->geocodeAddress(null, null, 'Buenos Aires', 'Argentina'));
        Http::assertNothingSent();
    }

    public function test_save_address_geocodes_and_persists_coordinates(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-34.6667', 'lon' => '-58.3167'],
            ], 200),
        ]);

        $user = $this->makeUser('Prestador');
        $country = Country::firstOrCreate(['iso_code' => 'AR'], ['name' => 'Argentina', 'is_active' => true]);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/mobile/v1/profile/address', [
                'country_id' => $country->id,
                'street' => 'Salvador Soreda',
                'number' => '6174',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $address = $user->primaryAddress()->first();

        $this->assertNotNull($address);
        $this->assertEqualsWithDelta(-34.6667, (float) $address->latitude, 0.0001);
        $this->assertEqualsWithDelta(-58.3167, (float) $address->longitude, 0.0001);
    }

    public function test_save_address_keeps_coordinates_when_text_unchanged(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '-34.0000', 'lon' => '-58.0000'],
            ], 200),
        ]);

        $user = $this->makeUser('Prestador');
        $country = Country::firstOrCreate(['iso_code' => 'AR'], ['name' => 'Argentina', 'is_active' => true]);
        $user->addresses()->create([
            'country_id' => $country->id,
            'street' => 'Av. San Martín',
            'number' => '1234',
            'latitude' => -34.6037,
            'longitude' => -58.3816,
            'is_primary' => true,
        ]);

        $this->actingAs($user, 'sanctum')
            ->putJson('/api/mobile/v1/profile/address', [
                'country_id' => $country->id,
                'street' => 'Av. San Martín',
                'number' => '1234',
            ])
            ->assertOk();

        $address = $user->primaryAddress()->first();

        $this->assertEqualsWithDelta(-34.6037, (float) $address->latitude, 0.0001);
        $this->assertEqualsWithDelta(-58.3816, (float) $address->longitude, 0.0001);
        Http::assertNothingSent();
    }

    public function test_public_listing_exposes_real_coordinates_on_cards(): void
    {
        $user = $this->makeUser('Prestador');
        $country = Country::firstOrCreate(['iso_code' => 'AR'], ['name' => 'Argentina', 'is_active' => true]);
        $user->addresses()->create([
            'country_id' => $country->id,
            'street' => 'Av. San Juan',
            'number' => '2345',
            'latitude' => -34.6222,
            'longitude' => -58.3844,
            'is_primary' => true,
        ]);
        Provider::create([
            'user_id' => $user->id,
            'business_name' => 'Plomería express',
            'zone' => 'Sur de CABA y GBA',
            'is_active' => true,
        ]);

        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('data-lat="-34.6222"', false);
        $response->assertSee('data-lng="-58.3844"', false);
    }

    private function makeUser(string $type): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $type.' '.uniqid(),
            'email' => uniqid('user').'@example.com',
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }
}
