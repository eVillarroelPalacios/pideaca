<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Charge;
use App\Models\Country;
use App\Models\Module;
use App\Models\Order;
use App\Models\Page;
use App\Models\Provider;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Puerta de pago verificado: un pedido con Mercado Pago no avanza de
 * estado (comercio, despacho ni repartidor) sin cobro VERIFIED.
 * Efectivo y transferencia mantienen su flujo; cancelar siempre puede.
 */
class MarketOrderPaymentGateTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $merchant;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $clienteType = TypeUser::firstOrCreate(['description' => 'Cliente']);
        $comercioType = TypeUser::firstOrCreate(['description' => 'Comercio']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        $this->client = User::create([
            'name' => 'Cliente Puerta', 'email' => 'puerta-'.uniqid().'@example.com',
            'type_user_id' => $clienteType->id, 'user_status_id' => $status->id, 'password' => 'secret123',
        ]);
        $this->merchant = User::create([
            'name' => 'Comercio Puerta', 'email' => 'puertashop-'.uniqid().'@example.com',
            'type_user_id' => $comercioType->id, 'user_status_id' => $status->id, 'password' => 'secret123',
        ]);
        $this->provider = Provider::create([
            'user_id' => $this->merchant->id, 'business_name' => 'Puerta Store', 'is_active' => true,
        ]);

        $module = Module::firstOrCreate(['description' => 'Mercado']);
        Page::firstOrCreate(['url' => 'mis-pedidos'], ['description' => 'Mis Pedidos', 'module_id' => $module->id]);
        Page::firstOrCreate(['url' => 'pedidos'], ['description' => 'Pedidos', 'module_id' => $module->id]);
    }

    private function makeMpOrder(string $status = 'pending'): Order
    {
        $country = Country::firstOrCreate(['name' => 'Argentina'], ['iso_code' => 'AR']);
        $address = Address::create([
            'user_id' => $this->client->id, 'country_id' => $country->id,
            'street' => 'Calle', 'number' => '1', 'is_primary' => true,
        ]);

        return Order::create([
            'provider_id' => $this->provider->id, 'user_id' => $this->client->id,
            'address_id' => $address->id,
            'order_number' => 'PIDE-'.uniqid(), 'status' => $status,
            'delivery_type' => 'delivery', 'delivery_status' => 'pending',
            'payment_method' => 'mercadopago',
            'subtotal' => 1000, 'delivery_fee' => 0, 'discount' => 0, 'total' => 1000,
        ]);
    }

    private function verifyCharge(Order $order): void
    {
        Charge::create([
            'module' => 'mercado', 'order_type' => 'order', 'order_id' => $order->id,
            'amount' => $order->total, 'currency' => 'ARS', 'method' => 'mercadopago',
            'status' => Charge::STATUS_VERIFIED,
        ]);
    }

    public function test_comercio_cannot_confirm_unpaid_mp_order_on_web(): void
    {
        $order = $this->makeMpOrder();

        $this->actingAs($this->merchant)
            ->patchJson("/api/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El pago aún no está acreditado. Verificá el pago antes de continuar.');

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_comercio_confirms_once_charge_is_verified(): void
    {
        $order = $this->makeMpOrder();
        $this->verifyCharge($order);

        $this->actingAs($this->merchant)
            ->patchJson("/api/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertOk();

        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_cash_and_transfer_keep_flowing_without_verification(): void
    {
        foreach (['efectivo', 'transferencia'] as $method) {
            $order = $this->makeMpOrder();
            $order->update(['payment_method' => $method]);

            $this->actingAs($this->merchant)
                ->patchJson("/api/orders/{$order->id}/status", ['status' => 'confirmed'])
                ->assertOk();
        }
    }

    public function test_cancel_is_always_allowed(): void
    {
        $order = $this->makeMpOrder();

        $this->actingAs($this->client)
            ->patchJson("/api/orders/{$order->id}/status", ['status' => 'cancelled'])
            ->assertOk();

        $this->assertSame('cancelled', $order->fresh()->status);
    }

    public function test_mobile_dispatch_cannot_advance_unpaid_mp_order(): void
    {
        $order = $this->makeMpOrder();

        $this->actingAs($this->merchant, 'sanctum')
            ->patchJson("/api/mobile/v1/provider/dispatch/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertStatus(422);

        $this->verifyCharge($order);

        $this->actingAs($this->merchant, 'sanctum')
            ->patchJson("/api/mobile/v1/provider/dispatch/orders/{$order->id}/status", ['status' => 'confirmed'])
            ->assertOk();
    }

    public function test_driver_cannot_pickup_or_deliver_unpaid_mp_order(): void
    {
        $driver = User::create([
            'name' => 'Repartidor Puerta', 'email' => 'repa-'.uniqid().'@example.com',
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Repartidor'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'secret123',
        ]);
        $order = $this->makeMpOrder();
        $order->update([
            'driver_id' => $driver->id,
            'delivery_status' => 'assigned',
            'delivery_pin' => '1234',
        ]);

        $this->actingAs($driver, 'sanctum')
            ->postJson("/api/mobile/v1/driver/orders/{$order->id}/pickup")
            ->assertStatus(422);

        $this->verifyCharge($order);

        $this->actingAs($driver, 'sanctum')
            ->postJson("/api/mobile/v1/driver/orders/{$order->id}/pickup")
            ->assertOk();

        // Entregar sin pago verificado también se frena (pedido nuevo).
        $other = $this->makeMpOrder();
        $other->update([
            'driver_id' => $driver->id,
            'delivery_status' => 'picked_up',
            'delivery_pin' => '1234',
        ]);

        $this->actingAs($driver, 'sanctum')
            ->postJson("/api/mobile/v1/driver/orders/{$other->id}/confirm", ['delivery_pin' => '1234'])
            ->assertStatus(422);

        $this->verifyCharge($other);

        $this->actingAs($driver, 'sanctum')
            ->postJson("/api/mobile/v1/driver/orders/{$other->id}/confirm", ['delivery_pin' => '1234'])
            ->assertOk();
        $this->assertSame('delivered', $other->fresh()->status);
    }
}
