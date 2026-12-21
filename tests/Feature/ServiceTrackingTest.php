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
use Tests\TestCase;

/**
 * Ubicacion del prestador mientras va en camino: alimenta el mapa del
 * modal "Ver en vivo" del cliente. Es una estimacion (simulada), igual que
 * el seguimiento del reparto.
 */
class ServiceTrackingTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private User $providerUser;

    private Provider $provider;

    private User $otherCustomer;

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

        $this->otherCustomer = User::create([
            'name' => 'Otro Cliente',
            'email' => 'track-otro@example.com',
            'type_user_id' => $clienteType->id,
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
            'latitude' => -34.6000,
            'longitude' => -58.3800,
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
    }

    public function test_la_ubicucion_devuelve_origen_destino_y_eta(): void
    {
        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.simulated', true)
            ->assertJsonPath('data.map_available', true)
            ->assertJsonPath('data.origin.label', 'Casa Tracking')
            ->assertJsonPath('data.destination.label', 'Tu domicilio')
            ->assertJsonPath('data.provider.business_name', 'Casa Tracking');
    }

    public function test_la_ubicucion_avanza_a_lo_largo_del_recorrido(): void
    {
        $orden = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'started_at' => now()->subMinutes(15),
        ]);

        $response = $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk();

        $progress = (float) $response->json('data.progress');

        // A mitad de camino esta entre el origen y el destino.
        $this->assertGreaterThan(0.2, $progress);
        $this->assertLessThan(0.8, $progress);
        $this->assertNotNull($response->json('data.eta_minutes'));
        $this->assertNotNull($response->json('data.provider_location.latitude'));
    }

    public function test_sin_mapa_si_el_trabajo_no_esta_en_camino(): void
    {
        $orden = $this->orden(['status' => ServiceOrder::STATUS_ACCEPTED]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', false)
            ->assertJsonPath('data.provider_location', null);
    }

    public function test_sin_mapa_si_el_trabajo_no_tiene_coordenadas(): void
    {
        $orden = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'latitude' => null,
            'longitude' => null,
        ]);

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', false);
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
        $orden = $this->orden(['status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED]);

        $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/mobile/v1/service-orders/'.$orden->id.'/provider-location')
            ->assertOk()
            ->assertJsonPath('data.map_available', true)
            ->assertJsonPath('data.simulated', true);

        $this->actingAs($this->otherCustomer, 'sanctum')
            ->getJson('/api/mobile/v1/service-orders/'.$orden->id.'/provider-location')
            ->assertStatus(404);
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
