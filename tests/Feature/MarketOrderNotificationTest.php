<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Provider;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketOrderNotificationTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(string $deliveryType, string $status): Order
    {
        $customer = User::factory()->create();
        $provider = Provider::create([
            'user_id' => User::factory()->create()->id,
            'business_name' => 'Comercio Test',
            'slug' => 'comercio-test-'.Order::count(),
            'is_active' => true,
        ]);

        return Order::create([
            'user_id' => $customer->id,
            'provider_id' => $provider->id,
            'order_number' => 'FD-TEST-'.Order::count(),
            'status' => $status,
            'delivery_type' => $deliveryType,
            'payment_method' => 'mercadopago',
            'subtotal' => 1000,
            'discount' => 0,
            'delivery_fee' => 0,
            'total' => 1000,
        ]);
    }

    public function test_takeaway_order_notifies_ready_for_pickup_instead_of_on_the_way(): void
    {
        $order = $this->makeOrder(Order::DELIVERY_TYPE_TAKEAWAY, Order::STATUS_CONFIRMED);

        $order->status = Order::STATUS_ON_THE_WAY;
        $order->save();

        $notification = UserNotification::where('user_id', $order->user_id)
            ->where('type', UserNotification::TYPE_ORDER_DISPATCHED)
            ->latest('id')
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame('¡Tu pedido está listo para retirar!', $notification->title);
        $this->assertSame('Pasá a retirarlo cuando quieras.', $notification->body);
        $this->assertStringNotContainsString('camino', strtolower($notification->title.' '.$notification->body));
    }

    public function test_delivery_order_keeps_on_the_way_notification(): void
    {
        $order = $this->makeOrder(Order::DELIVERY_TYPE_DELIVERY, Order::STATUS_CONFIRMED);

        $order->status = Order::STATUS_ON_THE_WAY;
        $order->save();

        $notification = UserNotification::where('user_id', $order->user_id)
            ->where('type', UserNotification::TYPE_ORDER_DISPATCHED)
            ->latest('id')
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame('¡Tu pedido va en camino!', $notification->title);
    }

    public function test_takeaway_delivered_notifies_picked_up(): void
    {
        $order = $this->makeOrder(Order::DELIVERY_TYPE_TAKEAWAY, Order::STATUS_ON_THE_WAY);

        $order->status = Order::STATUS_DELIVERED;
        $order->save();

        $notification = UserNotification::where('user_id', $order->user_id)
            ->where('type', UserNotification::TYPE_ORDER_COMPLETED)
            ->latest('id')
            ->first();

        $this->assertNotNull($notification);
        $this->assertSame('Pedido retirado', $notification->title);
    }
}
