<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Country;
use App\Models\Group;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Ubicacion del prestador mientras va en camino: alimenta el mapa del
 * modal "Ver en vivo" del cliente. La ruta es real (OSRM) y la posicion del
 * prestador es estimada, avanzando sobre esa ruta.
 */
class ServiceTrackingTest extends TestCase
{
    use RefreshDatabase;

    /** Geometria de ejemplo: el prestador sale del commerce y llega al cliente. */
    private const RUTA = [
        [-58.4221, -34.6678],
        [-58.4100, -34.6600],
        [-58.3900, -34.6100],
    ];

    private User $customer;

    private User $providerUser;

    private Provider $provider;

    private User $otherCustomer;

    private User $otherProviderUser;

    private SubGroup $subgroup;

    protected function setUp(): void
    {
        parent::setUp();

        $prestadorType = TypeUser::firstOrCreate(['description' => 'Prestador']);
        $clienteType = TypeUser::firstOrCreate(['description' => 'Cliente']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);
        $country = Country::firstOrCreate(['name' => 'Argentina'], ['iso_code' => 'AR']);

        $this->customer = User::create([
            'name' => 'Cliente Tracking',
            'email' => 'track-cliente@example.com',
            'type_user_id' => $clienteType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        // Direccion del cliente: es el destino del recorrido.
        Address::create([
            'user_id' => $this->customer->id,
            'country_id' => $country->id,
            'street' => 'Salvador soreda',
            'number' => '6174',
            'latitude' => -34.6100,
            'longitude' => -58.3900,
            'is_primary' => true,
        ]);

        $this->otherCustomer = User::create([
            'name' => 'Otro Cliente',
            'email' => 'track-otro@example.com',
            'type_user_id' => $clienteType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        $this->otherProviderUser = User::create([
            'name' => 'Otro Prestador',
            'email' => 'track-otro-prestador@example.com',
            'type_user_id' => $prestadorType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        $this->providerUser = User::create([
            'name' => 'Prestador Tracking',
            'email' => 'track-prestador@example.com',
            'type_user_id' => $prestadorType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        // Direccion del comercio: es el origen del recorrido.
        Address::create([
            'user_id' => $this->providerUser->id,
            'country_id' => $country->id,
            'street' => 'Av. Siempreviva',
            'number' => '742',
            'latitude' => -34.6678,
            'longitude' => -58.4221,
            'is_primary' => true,
        ]);

        $this->provider = Provider::create([
            'user_id' => $this->providerUser->id,
            'business_name' => 'Casa Tracking',
            'rating' => 4,
            'balance' => 0,
            'is_active' => true,
        ]);

        $group = Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        config(['catalog.service_group_id' => $group->id]);

        $this->subgroup = SubGroup::firstOrCreate(
            ['description' => 'Plomeros Tracking', 'group_id' => $group->id]
        );

        $this->provider->subgroups()->attach($this->subgroup->id);

        // La ruta se cachea 6 h: cada test arranca sin cache.
        // (Nominatim no se fakea aca a proposito: Http::fake() mergea los
        // stubs y el primero que matchea gana; cada test que lo necesita
        // registra el suyo.)
        Cache::flush();
    }

    /**
     * Fake de OSRM con la ruta de ejemplo.
     */
    private function fakeOsrm(int $status = 200): void
    {
        Cache::flush();

        if ($status !== 200) {
            Http::fake([
                'router.project-osrm.org/*' => Http::response([], $status),
            ]);

            return;
        }

        Http::fake([
            'router.project-osrm.org/*' => Http::response([
                'code' => 'Ok',
                'routes' => [[
                    'distance' => 5200.4,
                    'duration' => 780.0,
                    'geometry' => [
                        'type' => 'LineString',
                        'coordinates' => self::RUTA,
                    ],
                ]],
            ], 200),
        ]);
    }

    public function test_la_ubicucion_devuelve_origen_destino_y_eta(): void
    {
        $this->fakeOsrm();

        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.simulated', true)
            ->assertJsonPath('data.map_available', true)
            ->assertJsonPath('data.origin.label', 'Casa Tracking')
            ->assertJsonPath('data.origin.address', 'Av. Siempreviva 742')
            ->assertJsonPath('data.destination.label', 'Tu domicilio')
            ->assertJsonPath('data.destination.address', 'Salvador soreda 6174')
            ->assertJsonPath('data.provider.business_name', 'Casa Tracking');
    }

    public function test_la_ruta_es_la_de_osrm_con_distancia_y_duracion_reales(): void
    {
        $this->fakeOsrm();

        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $response = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk();

        $ruta = $response->json('data.route');

        $this->assertIsArray($ruta);
        $this->assertCount(3, $ruta);
        $this->assertSame(-34.6678, $ruta[0]['latitude']);
        $this->assertSame(-58.4221, $ruta[0]['longitude']);
        $this->assertSame(-34.6100, $ruta[2]['latitude']);
        $this->assertSame(5200.4, (float) $response->json('data.route_distance_m'));
        $this->assertSame(780.0, (float) $response->json('data.route_duration_s'));
    }

    public function test_el_eta_sale_de_la_duracion_real_de_la_ruta(): void
    {
        $this->fakeOsrm();

        // Salio hace 6 minutos y la ruta dura 13: faltan 7.
        $orden = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'started_at' => now()->subMinutes(6),
        ]);

        $response = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk();

        $this->assertEqualsWithDelta(7, (int) $response->json('data.eta_minutes'), 1);
    }

    public function test_la_posicion_del_prestador_avanza_sobre_la_ruta(): void
    {
        $this->fakeOsrm();

        $orden = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'started_at' => now()->subMinutes(6),
        ]);

        $response = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk();

        $pos = $response->json('data.provider_location');

        $this->assertNotNull($pos);

        // Avanzo: ya no esta en el origen (el comercio) ni en el destino.
        $this->assertGreaterThan(-34.6678, (float) $pos['latitude']);
        $this->assertLessThan(-34.6100, (float) $pos['latitude']);
    }

    public function test_al_terminar_la_ruta_el_prestador_llega_al_destino(): void
    {
        $this->fakeOsrm();

        $orden = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'started_at' => now()->subMinutes(30),
        ]);

        $response = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk();

        $pos = $response->json('data.provider_location');

        $this->assertNotNull($pos);
        // El avance se frena en 0.95: nunca llega al 100% hasta que se corta.
        $this->assertLessThanOrEqual(-34.6100, (float) $pos['latitude']);
        $this->assertEqualsWithDelta(1, (int) $response->json('data.eta_minutes'), 1);
    }

    public function test_el_destino_usa_la_direccion_del_cliente_si_la_orden_no_tiene_coordenadas(): void
    {
        $this->fakeOsrm();

        // La orden se creo desde la web: no trae lat/lng.
        $orden = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'latitude' => null,
            'longitude' => null,
        ]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', true)
            ->assertJsonPath('data.destination.latitude', -34.61)
            ->assertJsonPath('data.destination.longitude', -58.39);
    }

    public function test_si_osrm_no_responde_el_mapa_sigue_con_la_linea_recta(): void
    {
        Cache::flush();

        Http::fake([
            'router.project-osrm.org/*' => Http::response([], 500),
        ]);

        $orden = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'started_at' => now()->subMinutes(6),
        ]);

        $response = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', true)
            ->assertJsonPath('data.route', null)
            ->assertJsonPath('data.route_distance_m', null);

        $this->assertNotNull($response->json('data.provider_location'));
        $this->assertNotNull($response->json('data.eta_minutes'));
    }

    public function test_el_origen_se_geocodifica_y_se_guarda_si_faltan_coordenadas(): void
    {
        // El comercio cargo su direccion desde la web: sin coordenadas.
        $this->providerUser->primaryAddress()->update([
            'latitude' => null,
            'longitude' => null,
        ]);

        Http::fake([
            'router.project-osrm.org/*' => Http::response([
                'code' => 'Ok',
                'routes' => [[
                    'distance' => 5200.4,
                    'duration' => 780.0,
                    'geometry' => [
                        'type' => 'LineString',
                        'coordinates' => self::RUTA,
                    ],
                ]],
            ], 200),
            'nominatim.openstreetmap.org/*' => Http::response([
                [
                    'lat' => '-34.6678',
                    'lon' => '-58.4221',
                ],
            ], 200),
        ]);

        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', true)
            ->assertJsonPath('data.map_reason', null)
            ->assertJsonPath('data.origin.latitude', -34.6678);

        // La direccion queda guardada con coordenadas: no se vuelve a consultar.
        $this->assertNotNull($this->providerUser->primaryAddress()->first()->fresh()->latitude);
    }

    public function test_avisa_que_falta_la_direccion_del_prestador(): void
    {
        $this->providerUser->primaryAddress()->update([
            'latitude' => null,
            'longitude' => null,
        ]);

        // Sin calle no hay nada que geocodificar.
        $this->providerUser->primaryAddress()->update(['street' => null]);

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([], 200),
        ]);

        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', false)
            ->assertJsonPath('data.map_reason', 'provider_address');
    }

    public function test_avisa_que_falta_la_direccion_del_cliente(): void
    {
        $this->customer->primaryAddress()->update([
            'latitude' => null,
            'longitude' => null,
            'street' => null,
        ]);

        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([], 200),
        ]);

        $orden = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'latitude' => null,
            'longitude' => null,
        ]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', false)
            ->assertJsonPath('data.map_reason', 'client_address');
    }

    public function test_sin_mapa_si_el_trabajo_no_esta_en_camino(): void
    {
        $orden = $this->orden(['status' => ServiceOrder::STATUS_ACCEPTED]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', false)
            ->assertJsonPath('data.map_reason', 'not_dispatched')
            ->assertJsonPath('data.provider_location', null);
    }

    public function test_un_tercero_no_puede_ver_la_ubicacion(): void
    {
        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->otherCustomer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertStatus(404);
    }

    public function test_la_api_movil_devuelve_la_ubicacion(): void
    {
        $this->fakeOsrm();

        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/mobile/v1/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', true)
            ->assertJsonPath('data.simulated', true)
            ->assertJsonCount(3, 'data.route');

        $this->actingAs($this->otherCustomer, 'sanctum')
            ->getJson('/api/mobile/v1/service-orders/'.$orden->id.'/provider-location')
            ->assertStatus(404);
    }

    public function test_el_prestador_comparte_su_ubicacion_y_el_cliente_la_ve(): void
    {
        $this->fakeOsrm();

        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$orden->id.'/gps', [
                'latitude' => -34.6500,
                'longitude' => -58.4100,
                'accuracy' => 12,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $response = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk();

        // La posicion real manda sobre la estimada.
        $this->assertSame('gps', $response->json('data.position_source'));
        $this->assertFalse((bool) $response->json('data.simulated'));
        $this->assertSame(-34.65, (float) $response->json('data.provider_location.latitude'));
        $this->assertSame(-58.41, (float) $response->json('data.provider_location.longitude'));
    }

    public function test_sin_gps_la_posicion_sigue_siendo_estimada(): void
    {
        $this->fakeOsrm();

        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $response = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk();

        $this->assertSame('estimated', $response->json('data.position_source'));
        $this->assertTrue((bool) $response->json('data.simulated'));
    }

    public function test_no_se_comparte_la_ubicacion_sin_un_trabajo_en_camino(): void
    {
        $orden = $this->orden(['status' => ServiceOrder::STATUS_ACCEPTED]);

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$orden->id.'/gps', [
                'latitude' => -34.65,
                'longitude' => -58.41,
            ])
            ->assertStatus(409);

        // No quedo guardada.
        $this->assertNull(Cache::get('provider:gps:'.$this->provider->id));
    }

    public function test_otro_prestador_no_comparte_la_ubicacion(): void
    {
        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        // Otro comercio: la orden no es suya.
        $otro = Provider::create([
            'user_id' => $this->otherProviderUser->id,
            'business_name' => 'Casa Ajena',
            'rating' => 4,
            'balance' => 0,
            'is_active' => true,
        ]);

        $this->actingAs($this->otherProviderUser)
            ->postJson('/api/v1/provider/service-orders/'.$orden->id.'/gps', [
                'latitude' => -34.65,
                'longitude' => -58.41,
            ])
            ->assertStatus(404);

        $this->assertNull(Cache::get('provider:gps:'.$otro->id));
    }

    public function test_la_api_movil_comparte_la_ubicacion(): void
    {
        $this->fakeOsrm();

        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->providerUser, 'sanctum')
            ->postJson('/api/mobile/v1/provider/orders/'.$orden->id.'/gps', [
                'latitude' => -34.6600,
                'longitude' => -58.4000,
                'accuracy' => 8,
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $response = $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/mobile/v1/service-orders/'.$orden->id.'/provider-location')
            ->assertOk();

        $this->assertSame('gps', $response->json('data.position_source'));
        $this->assertSame(-34.66, (float) $response->json('data.provider_location.latitude'));
    }

    private function orden(array $overrides = []): ServiceOrder
    {
        return ServiceOrder::create(array_merge([
            'customer_id' => $this->customer->id,
            'merchant_id' => $this->provider->id,
            'sub_group_id' => $this->subgroup->id,
            'order_type' => ServiceOrder::TYPE_EMERGENCY,
            'status' => ServiceOrder::STATUS_ACCEPTED,
            'latitude' => -34.6100,
            'longitude' => -58.3900,
            'visit_fee' => 0,
            'additional_cost' => 1500,
            'total_amount' => 1500,
            'escrow_status' => ServiceOrder::ESCROW_HOLDING,
        ], $overrides));
    }
}
