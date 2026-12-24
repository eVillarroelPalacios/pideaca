<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Group;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\ServiceQuote;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * Un trabajo no puede cerrarse antes de presupuesto aprobado + seña pagada.
 * Cubre el endpoint web y el espejo de la API móvil.
 */
class ServiceOrderCompletionGateTest extends TestCase
{
    use RefreshDatabase;

    private TypeUser $prestadorType;

    private TypeUser $clienteType;

    private User $providerUser;

    private Provider $provider;

    private User $customer;

    private SubGroup $subgroup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prestadorType = TypeUser::create(['description' => 'Prestador']);
        $this->clienteType = TypeUser::create(['description' => 'Cliente']);
        UserStatus::create(['status' => 'Activo']);

        $this->providerUser = User::create([
            'name' => 'Prestador Gate',
            'email' => 'prestador-gate@example.com',
            'type_user_id' => $this->prestadorType->id,
            'password' => 'password',
        ]);

        $this->provider = Provider::create([
            'user_id' => $this->providerUser->id,
            'business_name' => 'Gate Hogar',
            'rating' => 4,
            'balance' => 0,
            'is_active' => true,
        ]);

        $this->customer = User::create([
            'name' => 'Cliente Gate',
            'email' => 'cliente-gate@example.com',
            'type_user_id' => $this->clienteType->id,
            'password' => 'password',
        ]);

        $group = Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        config(['catalog.service_group_id' => $group->id]);

        $this->subgroup = SubGroup::firstOrCreate(
            ['description' => 'Plomeros', 'group_id' => $group->id]
        );

        $this->provider->subgroups()->attach($this->subgroup->id);
    }

    protected function tearDown(): void
    {
        try {
            foreach (ServiceOrder::query()->pluck('completion_photo_path')->filter() as $path) {
                $file = public_path('images/servicios/'.$path);

                if (is_file($file)) {
                    @unlink($file);
                }
            }
        } catch (\Throwable $e) {
            // El cleanup no debe enmascarar el resultado del test.
        }

        parent::tearDown();
    }

    public function test_urgencia_sin_presupuesto_no_puede_finalizarse(): void
    {
        $order = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'additional_cost' => 0,
            'total_amount' => 0,
        ]);

        $this->actingAs($this->providerUser)
            ->post('/api/v1/provider/service-orders/'.$order->id.'/complete', [
                'photo' => UploadedFile::fake()->image('sin-presupuesto.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'BUDGET_REQUIRED');

        $this->assertSame(ServiceOrder::STATUS_PROVIDER_DISPATCHED, $order->fresh()->status);
        $this->assertNull($order->fresh()->completion_photo_path);
    }

    public function test_urgencia_con_presupuesto_pendiente_de_aprobacion_no_puede_finalizarse(): void
    {
        $order = $this->orden(['status' => ServiceOrder::STATUS_QUOTED]);
        $this->senaVerificada($order);

        $this->actingAs($this->providerUser)
            ->post('/api/v1/provider/service-orders/'.$order->id.'/complete', [
                'photo' => UploadedFile::fake()->image('pendiente.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'PENDING_QUOTE');

        $this->assertSame(ServiceOrder::STATUS_QUOTED, $order->fresh()->status);
    }

    public function test_urgencia_aprobada_sin_sena_no_puede_finalizarse(): void
    {
        $order = $this->orden(['status' => ServiceOrder::STATUS_IN_PROGRESS]);

        $this->actingAs($this->providerUser)
            ->post('/api/v1/provider/service-orders/'.$order->id.'/complete', [
                'photo' => UploadedFile::fake()->image('sin-sena.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DEPOSIT_PAYMENT_REQUIRED')
            ->assertJsonPath('deposit_amount', 150);

        $this->assertSame(ServiceOrder::STATUS_IN_PROGRESS, $order->fresh()->status);
    }

    public function test_urgencia_con_sena_verificada_puede_finalizarse(): void
    {
        $order = $this->orden(['status' => ServiceOrder::STATUS_IN_PROGRESS]);
        $this->senaVerificada($order);

        $this->actingAs($this->providerUser)
            ->post('/api/v1/provider/service-orders/'.$order->id.'/complete', [
                'photo' => UploadedFile::fake()->image('finalizada.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.order.status', ServiceOrder::STATUS_COMPLETED);

        $this->assertSame(ServiceOrder::STATUS_COMPLETED, $order->fresh()->status);
    }

    public function test_presupuesto_sin_propuesta_aceptada_no_puede_finalizarse(): void
    {
        $order = $this->orden([
            'order_type' => ServiceOrder::TYPE_QUOTE,
            'status' => ServiceOrder::STATUS_ACCEPTED,
        ]);

        ServiceQuote::create([
            'service_order_id' => $order->id,
            'provider_id' => $this->provider->id,
            'proposed_price' => 1500,
            'status' => ServiceQuote::STATUS_PENDING,
            'attachments_json' => [],
        ]);

        $this->actingAs($this->providerUser)
            ->post('/api/v1/provider/service-orders/'.$order->id.'/complete', [
                'photo' => UploadedFile::fake()->image('propuesta-pendiente.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'PENDING_QUOTE');

        $this->assertSame(ServiceOrder::STATUS_ACCEPTED, $order->fresh()->status);
    }

    public function test_presupuesto_con_propuesta_aceptada_sin_sena_no_puede_finalizarse(): void
    {
        $order = $this->orden([
            'order_type' => ServiceOrder::TYPE_QUOTE,
            'status' => ServiceOrder::STATUS_ACCEPTED,
        ]);

        ServiceQuote::create([
            'service_order_id' => $order->id,
            'provider_id' => $this->provider->id,
            'proposed_price' => 1500,
            'status' => ServiceQuote::STATUS_ACCEPTED,
            'attachments_json' => [],
        ]);

        $this->actingAs($this->providerUser)
            ->post('/api/v1/provider/service-orders/'.$order->id.'/complete', [
                'photo' => UploadedFile::fake()->image('propuesta-sin-sena.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'DEPOSIT_PAYMENT_REQUIRED')
            ->assertJsonPath('deposit_amount', 150);

        $this->assertSame(ServiceOrder::STATUS_ACCEPTED, $order->fresh()->status);
    }

    public function test_presupuesto_con_propuesta_aceptada_y_sena_verificada_puede_finalizarse(): void
    {
        $order = $this->orden([
            'order_type' => ServiceOrder::TYPE_QUOTE,
            'status' => ServiceOrder::STATUS_ACCEPTED,
        ]);
        $this->senaVerificada($order);

        ServiceQuote::create([
            'service_order_id' => $order->id,
            'provider_id' => $this->provider->id,
            'proposed_price' => 1500,
            'status' => ServiceQuote::STATUS_ACCEPTED,
            'attachments_json' => [],
        ]);

        $this->actingAs($this->providerUser)
            ->post('/api/v1/provider/service-orders/'.$order->id.'/complete', [
                'photo' => UploadedFile::fake()->image('propuesta-aceptada.jpg'),
            ], ['Accept' => 'application/json'])
            ->assertStatus(200)
            ->assertJsonPath('data.order.status', ServiceOrder::STATUS_COMPLETED);

        $this->assertSame(ServiceOrder::STATUS_COMPLETED, $order->fresh()->status);
    }

    public function test_api_movil_usa_la_misma_compuerta(): void
    {
        $order = $this->orden([
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'additional_cost' => 0,
            'total_amount' => 0,
        ]);

        $this->actingAs($this->providerUser, 'sanctum')
            ->post('/api/mobile/v1/provider/orders/'.$order->id.'/complete', [
                'photo' => UploadedFile::fake()->image('movil-sin-presupuesto.jpg'),
            ])
            ->assertStatus(409)
            ->assertJsonPath('code', 'BUDGET_REQUIRED');

        $this->assertSame(ServiceOrder::STATUS_PROVIDER_DISPATCHED, $order->fresh()->status);
    }

    private function orden(array $overrides = []): ServiceOrder
    {
        return ServiceOrder::create(array_merge([
            'customer_id' => $this->customer->id,
            'merchant_id' => $this->provider->id,
            'sub_group_id' => $this->subgroup->id,
            'order_type' => ServiceOrder::TYPE_EMERGENCY,
            'status' => ServiceOrder::STATUS_IN_PROGRESS,
            'visit_fee' => 0,
            'additional_cost' => 1500,
            'total_amount' => 1500,
            'deposit_amount' => 150,
            'escrow_status' => ServiceOrder::ESCROW_HOLDING,
        ], $overrides));
    }

    private function senaVerificada(ServiceOrder $order): Charge
    {
        return Charge::create([
            'module' => 'hogar',
            'order_type' => 'service_order',
            'order_id' => $order->id,
            'amount' => 150,
            'method' => Charge::METHOD_MERCADOPAGO,
            'status' => Charge::STATUS_VERIFIED,
        ]);
    }
}
