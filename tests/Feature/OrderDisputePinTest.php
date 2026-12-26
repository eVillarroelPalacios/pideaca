<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Module;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\Page;
use App\Models\Provider;
use App\Models\TypeUser;
use App\Models\User;
use App\Services\MercadoPagoGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * PIN de entrega + disputas "no me llegó" + reembolsos.
 * Todo aditivo: no toca estados del pedido ni flujos existentes.
 */
class OrderDisputePinTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $owner;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->client = User::factory()->create();
        $this->owner = User::factory()->create();
        $this->provider = Provider::create([
            'user_id' => $this->owner->id,
            'business_name' => 'Pizzería Test',
            'zone' => 'Centro',
        ]);
    }

    private function makeAdmin(): User
    {
        $type = TypeUser::firstOrCreate(['description' => 'Administrador']);

        return User::factory()->create(['type_user_id' => $type->id]);
    }

    private function makeOrder(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'provider_id' => $this->provider->id,
            'user_id' => $this->client->id,
            'order_number' => 'PIDE-TEST-'.uniqid(),
            'status' => Order::STATUS_CONFIRMED,
            'subtotal' => 6500,
            'delivery_fee' => 500,
            'total' => 7000,
            'payment_method' => 'efectivo',
            'delivery_type' => 'delivery',
            'delivery_status' => 'pending',
        ], $overrides));
    }

    public function test_el_pin_se_genera_solo_si_viene_vacio(): void
    {
        $auto = $this->makeOrder();
        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $auto->delivery_pin);

        $fixed = $this->makeOrder(['delivery_pin' => '4821', 'order_number' => 'PIDE-TEST-'.uniqid()]);
        $this->assertSame('4821', $fixed->delivery_pin);
    }

    public function test_pin_incorrecto_cuenta_intentos_y_al_tercero_avisa_revision(): void
    {
        $driver = User::factory()->create();
        $module = Module::firstOrCreate(['description' => 'Reparto']);
        $page = Page::firstOrCreate(
            ['url' => 'repartidor'],
            ['description' => 'Repartidor', 'module_id' => $module->id]
        );
        $driver->pages()->attach($page->id);

        $order = $this->makeOrder([
            'delivery_pin' => '4821',
            'driver_id' => $driver->id,
            'delivery_status' => 'assigned',
            'status' => Order::STATUS_ON_THE_WAY,
        ]);

        $this->actingAs($driver)->postJson(
            '/api/v1/delivery/orders/'.$order->id.'/confirm',
            ['delivery_pin' => '0000']
        )->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(1, (int) $order->fresh()->delivery_pin_attempts);

        $this->actingAs($driver)->postJson(
            '/api/v1/delivery/orders/'.$order->id.'/confirm',
            ['delivery_pin' => '0000']
        )->assertStatus(422);

        $this->actingAs($driver)->postJson(
            '/api/v1/delivery/orders/'.$order->id.'/confirm',
            ['delivery_pin' => '0000']
        )->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(3, (int) $order->fresh()->delivery_pin_attempts);

        // El PIN correcto sigue funcionando y resetea intentos.
        $this->actingAs($driver)->postJson(
            '/api/v1/delivery/orders/'.$order->id.'/confirm',
            ['delivery_pin' => '4821']
        )->assertOk()->assertJson(['success' => true]);

        $fresh = $order->fresh();
        $this->assertSame(Order::STATUS_DELIVERED, $fresh->status);
        $this->assertSame(0, (int) $fresh->delivery_pin_attempts);
    }

    public function test_el_comercio_no_recibe_el_pin_solo_flag_y_el_cliente_si(): void
    {
        $order = $this->makeOrder(['delivery_pin' => '4821']);

        $providerResponse = $this->actingAs($this->owner)->getJson(
            '/api/providers/'.$this->provider->id.'/orders'
        )->assertOk();

        $first = $providerResponse->json('orders.0');
        $this->assertArrayNotHasKey('delivery_pin', $first);
        $this->assertTrue((bool) ($first['has_delivery_pin'] ?? false));

        $mineResponse = $this->actingAs($this->client)->getJson('/api/orders/mine')->assertOk();
        $mine = collect($mineResponse->json('orders'))->firstWhere('id', $order->id);
        $this->assertSame('4821', $mine['delivery_pin']);
        $this->assertFalse((bool) $mine['has_open_dispute']);
    }

    public function test_el_cliente_no_recibe_el_pin_de_un_pedido_terminado(): void
    {
        $active = $this->makeOrder(['delivery_pin' => '4821']);
        $delivered = $this->makeOrder([
            'delivery_pin' => '4821',
            'order_number' => 'PIDE-TEST-'.uniqid(),
            'status' => Order::STATUS_DELIVERED,
            'delivery_status' => 'delivered',
        ]);
        $cancelled = $this->makeOrder([
            'delivery_pin' => '4821',
            'order_number' => 'PIDE-TEST-'.uniqid(),
            'status' => Order::STATUS_CANCELLED,
        ]);
        $closedDelivery = $this->makeOrder([
            'delivery_pin' => '4821',
            'order_number' => 'PIDE-TEST-'.uniqid(),
            'delivery_status' => 'delivered',
        ]);

        foreach (['/api/orders/mine', '/api/mobile/v1/market/orders'] as $url) {
            $orders = collect($this->actingAs($this->client)->getJson($url)->assertOk()->json('orders'));

            $this->assertSame('4821', $orders->firstWhere('id', $active->id)['delivery_pin']);
            foreach ([$delivered, $cancelled, $closedDelivery] as $closed) {
                $item = $orders->firstWhere('id', $closed->id);
                $this->assertNotNull($item);
                $this->assertArrayNotHasKey('delivery_pin', $item);
                $this->assertArrayHasKey('has_open_dispute', $item);
            }
        }

        // Tampoco puede regenerarse el PIN de un pedido con entrega cerrada.
        $this->actingAs($this->client)->postJson(
            '/api/orders/'.$closedDelivery->id.'/delivery-pin/regenerate'
        )->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_cerrar_con_pin_hace_desaparecer_el_pin_del_cliente(): void
    {
        $order = $this->makeOrder([
            'delivery_pin' => '4821',
            'status' => Order::STATUS_ON_THE_WAY,
        ]);

        $urls = ['/api/orders/mine', '/api/mobile/v1/market/orders'];
        foreach ($urls as $url) {
            $before = collect($this->actingAs($this->client)->getJson($url)->assertOk()->json('orders'))
                ->firstWhere('id', $order->id);
            $this->assertSame('4821', $before['delivery_pin']);
        }

        $this->actingAs($this->owner)->patchJson(
            '/api/orders/'.$order->id.'/status',
            ['status' => Order::STATUS_DELIVERED, 'delivery_pin' => '4821']
        )->assertOk()->assertJsonPath('status', Order::STATUS_DELIVERED);

        foreach ($urls as $url) {
            $after = collect($this->actingAs($this->client)->getJson($url)->assertOk()->json('orders'))
                ->firstWhere('id', $order->id);
            $this->assertNotNull($after);
            $this->assertSame(Order::STATUS_DELIVERED, $after['status']);
            $this->assertArrayNotHasKey('delivery_pin', $after);
        }

        $this->actingAs($this->client)->postJson(
            '/api/orders/'.$order->id.'/delivery-pin/regenerate'
        )->assertStatus(422)->assertJson(['success' => false]);
    }

    public function test_cliente_reporta_y_admin_resuelve_liberando(): void
    {
        $admin = $this->makeAdmin();
        $order = $this->makeOrder();

        $this->actingAs($this->client)->postJson(
            '/api/orders/'.$order->id.'/disputes',
            ['reason' => 'No me llegó el pedido']
        )->assertCreated()->assertJson(['success' => true]);

        // Idempotente: segundo reporte devuelve la misma abierta.
        $this->actingAs($this->client)->postJson(
            '/api/orders/'.$order->id.'/disputes',
            ['reason' => 'Otro texto']
        )->assertCreated();

        $this->assertSame(1, OrderDispute::where('order_id', $order->id)->count());

        // El flag aparece en Mis Pedidos.
        $mine = $this->actingAs($this->client)->getJson('/api/orders/mine')->assertOk();
        $flagged = collect($mine->json('orders'))->firstWhere('id', $order->id);
        $this->assertTrue((bool) $flagged['has_open_dispute']);

        // Otro usuario no puede reportar un pedido ajeno.
        $this->actingAs(User::factory()->create())->postJson(
            '/api/orders/'.$order->id.'/disputes',
            ['reason' => 'Yo no compré']
        )->assertStatus(422);

        $dispute = OrderDispute::where('order_id', $order->id)->first();

        $this->actingAs($admin)->postJson(
            '/api/admin/disputes/'.$dispute->id.'/resolve',
            ['resolution' => 'released', 'resolution_notes' => 'El pedido llegó bien.']
        )->assertOk()->assertJson(['success' => true]);

        $this->assertSame(OrderDispute::STATUS_RESOLVED, $dispute->fresh()->status);
        // El pedido sigue su curso: no se tocó su estado.
        $this->assertSame(Order::STATUS_CONFIRMED, $order->fresh()->status);
    }

    public function test_resolver_reembolsado_llama_a_mp_y_registra_monto(): void
    {
        $admin = $this->makeAdmin();
        $order = $this->makeOrder();
        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'reporter_id' => $this->client->id,
            'reason' => 'No llegó',
            'status' => OrderDispute::STATUS_OPEN,
        ]);

        Charge::where('order_type', 'order')->where('order_id', $order->id)->update([
            'module' => 'mercado',
            'amount' => 7000,
            'currency' => 'ARS',
            'method' => Charge::METHOD_MERCADOPAGO,
            'status' => Charge::STATUS_VERIFIED,
            'transaction_reference' => '123456789',
        ]);

        $gateway = $this->mock(MercadoPagoGateway::class);
        $gateway->shouldReceive('refundPayment')
            ->once()
            ->with('123456789', 7000.0, null)
            ->andReturn(['id' => 1, 'status' => 'approved']);

        $this->actingAs($admin)->postJson(
            '/api/admin/disputes/'.$dispute->id.'/resolve',
            ['resolution' => 'refunded']
        )->assertOk();

        $fresh = $dispute->fresh();
        $this->assertSame(OrderDispute::RESOLUTION_REFUNDED, $fresh->resolution);
        $this->assertEqualsWithDelta(
            7000.0,
            (float) Charge::where('order_type', 'order')->where('order_id', $order->id)->first()->refunded_amount,
            0.01
        );
    }

    public function test_reembolso_fallido_no_rompe_la_mediacion(): void
    {
        $admin = $this->makeAdmin();
        $order = $this->makeOrder();
        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'reporter_id' => $this->client->id,
            'reason' => 'No llegó',
            'status' => OrderDispute::STATUS_OPEN,
        ]);

        // Cobro sin payment id de MP: no hay a quién reembolsar.
        Charge::where('order_type', 'order')->where('order_id', $order->id)->update([
            'module' => 'mercado',
            'amount' => 7000,
            'currency' => 'ARS',
            'method' => Charge::METHOD_MERCADOPAGO,
            'status' => Charge::STATUS_VERIFIED,
            'transaction_reference' => 'pref-abc',
        ]);

        $this->actingAs($admin)->postJson(
            '/api/admin/disputes/'.$dispute->id.'/resolve',
            ['resolution' => 'refunded']
        )->assertOk();

        $this->assertSame(OrderDispute::RESOLUTION_REFUNDED, $dispute->fresh()->resolution);
        $this->assertEqualsWithDelta(
            0.0,
            (float) Charge::where('order_type', 'order')->where('order_id', $order->id)->first()->refunded_amount,
            0.01
        );
    }

    public function test_cliente_regenera_su_pin(): void
    {
        $order = $this->makeOrder(['delivery_pin' => '4821']);

        $response = $this->actingAs($this->client)->postJson(
            '/api/orders/'.$order->id.'/delivery-pin/regenerate'
        )->assertOk()->assertJson(['success' => true]);

        $this->assertMatchesRegularExpression('/^\d{4}$/', (string) $response->json('delivery_pin'));
        $this->assertSame(0, (int) $order->fresh()->delivery_pin_attempts);
    }

    public function test_el_comercio_cierra_en_la_web_solo_con_el_pin_correcto(): void
    {
        $order = $this->makeOrder([
            'delivery_pin' => '4821',
            'status' => Order::STATUS_ON_THE_WAY,
        ]);

        $this->actingAs($this->owner)->patchJson(
            '/api/orders/'.$order->id.'/status',
            ['status' => Order::STATUS_DELIVERED]
        )->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(Order::STATUS_ON_THE_WAY, $order->fresh()->status);

        $this->actingAs($this->owner)->patchJson(
            '/api/orders/'.$order->id.'/status',
            ['status' => Order::STATUS_DELIVERED, 'delivery_pin' => '0000']
        )->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(1, (int) $order->fresh()->delivery_pin_attempts);

        $this->actingAs($this->owner)->patchJson(
            '/api/orders/'.$order->id.'/status',
            ['status' => Order::STATUS_DELIVERED, 'delivery_pin' => '4821']
        )->assertOk()->assertJsonPath('status', Order::STATUS_DELIVERED);

        $fresh = $order->fresh();
        $this->assertSame(Order::STATUS_DELIVERED, $fresh->status);
        $this->assertSame('delivered', $fresh->delivery_status);
        $this->assertSame(0, (int) $fresh->delivery_pin_attempts);
    }

    public function test_el_comercio_cierra_en_la_app_movil_solo_con_el_pin_correcto(): void
    {
        $order = $this->makeOrder([
            'delivery_pin' => '4821',
            'status' => Order::STATUS_ON_THE_WAY,
            'delivery_type' => Order::DELIVERY_TYPE_TAKEAWAY,
        ]);

        $url = '/api/mobile/v1/provider/dispatch/orders/'.$order->id.'/status';

        $this->actingAs($this->owner)->patchJson(
            $url,
            ['status' => Order::STATUS_DELIVERED]
        )->assertStatus(422)->assertJson(['success' => false]);

        $this->actingAs($this->owner)->patchJson(
            $url,
            ['status' => Order::STATUS_DELIVERED, 'delivery_pin' => '9999']
        )->assertStatus(422)->assertJson(['success' => false]);

        $this->assertSame(1, (int) $order->fresh()->delivery_pin_attempts);

        $response = $this->actingAs($this->owner)->patchJson(
            $url,
            ['status' => Order::STATUS_DELIVERED, 'delivery_pin' => '4821']
        )->assertOk()->assertJsonPath('status', Order::STATUS_DELIVERED);

        $this->assertArrayNotHasKey('delivery_pin', $response->json('order'));
        $this->assertTrue((bool) $response->json('order.has_delivery_pin'));

        $fresh = $order->fresh();
        $this->assertSame('delivered', $fresh->delivery_status);
        $this->assertSame(0, (int) $fresh->delivery_pin_attempts);
    }

    public function test_cancelacion_del_cliente_y_pedidos_sin_pin_no_requieren_pin(): void
    {
        $order = $this->makeOrder(['delivery_pin' => '4821']);

        $this->actingAs($this->client)->patchJson(
            '/api/orders/'.$order->id.'/status',
            ['status' => Order::STATUS_CANCELLED]
        )->assertOk()->assertJsonPath('status', Order::STATUS_CANCELLED);

        // Pedidos anteriores al PIN no tienen codigo: no se bloquea su cierre.
        $legacy = $this->makeOrder([
            'status' => Order::STATUS_ON_THE_WAY,
            'order_number' => 'PIDE-TEST-'.uniqid(),
        ]);
        $legacy->forceFill(['delivery_pin' => ''])->saveQuietly();

        $this->actingAs($this->owner)->patchJson(
            '/api/orders/'.$legacy->id.'/status',
            ['status' => Order::STATUS_DELIVERED]
        )->assertOk()->assertJsonPath('status', Order::STATUS_DELIVERED);
    }
}
