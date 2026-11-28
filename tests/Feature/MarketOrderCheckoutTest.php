<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\PayoutAccount;
use App\Models\Product;
use App\Models\Provider;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketOrderCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_comprador_sin_billetera_puede_pedir_con_mercadopago(): void
    {
        $buyer = $this->makeUser('Cliente');
        $seller = $this->makeUser('Prestador');
        $provider = Provider::create([
            'user_id' => $seller->id,
            'business_name' => 'Pizzería Checkout',
            'is_active' => true,
        ]);
        $category = Category::create([
            'provider_id' => $provider->id,
            'name' => 'Pizzas',
        ]);
        $product = Product::create([
            'provider_id' => $provider->id,
            'category_id' => $category->id,
            'name' => 'Muzzarella',
            'price' => 8500.00,
        ]);

        $this->assertSame(0, PayoutAccount::where('user_id', $buyer->id)->count());

        $response = $this->actingAs($buyer, 'sanctum')
            ->postJson('/api/mobile/v1/market/orders', [
                'provider_id' => $provider->id,
                'delivery_type' => 'takeaway',
                'payment_method' => 'mercadopago',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
            ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('order.payment_method', 'mercadopago');

        $this->assertDatabaseHas('orders', [
            'user_id' => $buyer->id,
            'provider_id' => $provider->id,
            'payment_method' => 'mercadopago',
        ]);
    }

    private function makeUser(string $type): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $type . ' Checkout',
            'email' => strtolower($type) . '-checkout-' . uniqid() . '@example.com',
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }
}
