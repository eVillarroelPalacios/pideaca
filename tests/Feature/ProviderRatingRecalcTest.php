<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Calificar al cliente no debe dejar el rating publico del comercio en 0.00:
 * sin calificaciones contra el comercio se guarda null, asi sigue visible en
 * la portada como "Sin calificaciones".
 */
class ProviderRatingRecalcTest extends TestCase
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
            'business_name' => 'Pizzería Sin Rating',
        ]);
    }

    private function makeDeliveredOrder(): Order
    {
        return Order::create([
            'provider_id' => $this->provider->id,
            'user_id' => $this->client->id,
            'order_number' => 'PIDE-RATE-'.uniqid(),
            'status' => Order::STATUS_DELIVERED,
            'subtotal' => 6500,
            'total' => 6500,
            'payment_method' => 'mercadopago',
        ]);
    }

    public function test_la_web_no_guarda_rating_cero_al_calificar_el_comercio_al_cliente(): void
    {
        $order = $this->makeDeliveredOrder();

        $this->actingAs($this->owner)->postJson('/api/orders/'.$order->id.'/rate', ['stars' => 4])
            ->assertOk();

        $provider = $this->provider->fresh();
        $this->assertNull($provider->rating);
        $this->assertSame(0, (int) $provider->rating_count);
    }

    public function test_la_app_cliente_no_guarda_rating_cero_al_calificar_el_comercio_al_cliente(): void
    {
        $order = $this->makeDeliveredOrder();

        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/mobile/v1/market/orders/'.$order->id.'/rate', ['stars' => 4])
            ->assertOk();

        $provider = $this->provider->fresh();
        $this->assertNull($provider->rating);
        $this->assertSame(0, (int) $provider->rating_count);
    }

    public function test_el_despacho_movil_no_guarda_rating_cero_al_calificar_el_comercio_al_cliente(): void
    {
        $order = $this->makeDeliveredOrder();

        $this->actingAs($this->owner, 'sanctum')
            ->postJson('/api/mobile/v1/provider/dispatch/orders/'.$order->id.'/rate', ['stars' => 4])
            ->assertOk();

        $provider = $this->provider->fresh();
        $this->assertNull($provider->rating);
        $this->assertSame(0, (int) $provider->rating_count);
    }

    public function test_el_cliente_si_actualiza_el_rating_publico_del_comercio(): void
    {
        $order = $this->makeDeliveredOrder();

        $this->actingAs($this->client)->postJson('/api/orders/'.$order->id.'/rate', ['stars' => 5])
            ->assertOk();

        $provider = $this->provider->fresh();
        $this->assertEquals(5, (float) $provider->rating);
        $this->assertSame(1, (int) $provider->rating_count);
    }
}
