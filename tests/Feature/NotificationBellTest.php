<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\ContactInquiry;
use App\Models\Country;
use App\Models\Order;
use App\Models\Provider;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserStatus;
use App\Models\VisitorAssistantAssignment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationBellTest extends TestCase
{
    use RefreshDatabase;

    public function test_recent_read_and_read_all(): void
    {
        $user = $this->makeUser('Cliente');
        $other = $this->makeUser('Cliente');

        $mine = UserNotification::create([
            'user_id' => $user->id, 'type' => 'support_reply',
            'title' => 'Hola', 'body' => 'Mundo', 'data' => ['inquiry_id' => 1],
        ]);
        $theirs = UserNotification::create([
            'user_id' => $other->id, 'type' => 'support_reply',
            'title' => 'Ajeno', 'body' => null, 'data' => null,
        ]);

        $response = $this->actingAs($user)
            ->getJson('/notifications/recent')
            ->assertOk()
            ->assertJson(['success' => true, 'unread_count' => 1]);

        $this->assertCount(1, $response->json('data'));
        $this->assertSame($mine->id, $response->json('data.0.id'));
        $this->assertSame(['inquiry_id' => 1], $response->json('data.0.data'));

        // Marcar ajena: 404, no toca nada.
        $this->actingAs($user)->postJson("/notifications/{$theirs->id}/read")->assertNotFound();
        $this->assertNull($theirs->fresh()->read_at);

        // Marcar propia.
        $this->actingAs($user)->postJson("/notifications/{$mine->id}/read")->assertOk();
        $this->assertNotNull($mine->fresh()->read_at);

        // Marcar todas.
        UserNotification::create(['user_id' => $user->id, 'type' => 'order_confirmed', 'title' => 'X', 'body' => null, 'data' => null]);
        $this->actingAs($user)
            ->postJson('/notifications/read-all')
            ->assertOk();
        $this->actingAs($user)
            ->getJson('/notifications/recent')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }

    public function test_new_support_case_notifies_principal_admins_and_assignee(): void
    {
        $admin = $this->makeUser('Admin');
        $assistant = $this->makeAssistant($admin, 'Asistente#01');
        $client = $this->makeUser('Cliente');
        $client->update(['assigned_assistant_id' => $assistant->id]);

        $this->actingAs($client)->postJson('/contact-inquiries/mine', [
            'inquiry_type' => 'consulta',
            'message' => 'Se rompió todo, ayuda por favor.',
        ])->assertCreated();

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $admin->id, 'type' => 'support_assigned',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $assistant->id, 'type' => 'support_assigned',
        ]);
    }

    public function test_new_visitor_case_notifies_admins(): void
    {
        $admin = $this->makeUser('Admin');

        $this->postJson('/contact-inquiries', [
            'full_name' => 'Yolanda',
            'email' => 'yolanda@example.com',
            'inquiry_type' => 'reclamo',
            'message' => 'Tengo un problema.',
        ])->assertCreated();

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $admin->id, 'type' => 'support_assigned',
        ]);
    }

    public function test_support_detail_opens_for_allowed_users_only(): void
    {
        $admin = $this->makeUser('Admin');
        $assistant = $this->makeAssistant($admin, 'Asistente#01');
        $client = $this->makeUser('Cliente');
        $stranger = $this->makeUser('Cliente');
        $client->update(['assigned_assistant_id' => $assistant->id]);

        $inquiry = ContactInquiry::create([
            'full_name' => 'Caso', 'email' => 'caso@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'user_id' => $client->id, 'role' => 'cliente',
        ]);

        $this->actingAs($admin)->getJson("/contact-inquiries/{$inquiry->id}/detail")->assertOk();
        $this->actingAs($client)->getJson("/contact-inquiries/{$inquiry->id}/detail")->assertOk();
        $this->actingAs($assistant)->getJson("/contact-inquiries/{$inquiry->id}/detail")->assertOk();
        $this->actingAs($stranger)->getJson("/contact-inquiries/{$inquiry->id}/detail")->assertNotFound();
    }

    public function test_support_detail_requires_login(): void
    {
        $inquiry = ContactInquiry::create([
            'full_name' => 'Caso', 'email' => 'caso@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'role' => 'visitante',
        ]);

        $this->getJson("/contact-inquiries/{$inquiry->id}/detail")->assertStatus(401);
        $this->getJson('/notifications/recent')->assertStatus(401);
    }

    public function test_market_order_lifecycle_notifies_both_sides(): void
    {
        [$client, $providerUser, $order] = $this->makeMarketOrder();

        // Creación: avisa al comercio.
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $providerUser->id,
            'type' => 'order_assigned',
        ]);

        // Confirmación: avisa al cliente con kind market.
        $order->update(['status' => 'confirmed']);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $client->id,
            'type' => 'order_confirmed',
        ]);

        $notif = UserNotification::where('user_id', $client->id)->where('type', 'order_confirmed')->latest('id')->firstOrFail();
        $this->assertSame($order->id, $notif->data['order_id']);
        $this->assertSame('market', $notif->data['kind']);

        // Entrega: avisa al cliente.
        $order->update(['status' => 'on_the_way']);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $client->id,
            'type' => 'order_dispatched',
        ]);

        $order->update(['status' => 'delivered']);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $client->id,
            'type' => 'order_completed',
        ]);
    }

    public function test_market_order_cancel_notifies_both_sides(): void
    {
        [$client, $providerUser, $order] = $this->makeMarketOrder();
        $order->update(['status' => 'confirmed']);

        UserNotification::query()->delete();

        $order->update(['status' => 'cancelled']);

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $client->id,
            'type' => 'order_cancelled',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $providerUser->id,
            'type' => 'order_cancelled',
        ]);
    }

    private function makeMarketOrder(): array
    {
        $clientType = TypeUser::firstOrCreate(['description' => 'Cliente']);
        $sellerType = TypeUser::firstOrCreate(['description' => 'Comercio']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);
        $country = Country::firstOrCreate(['name' => 'Argentina'], ['iso_code' => 'AR']);

        $seller = User::create([
            'name' => 'Comercio Campana', 'email' => 'campana-'.uniqid().'@example.com',
            'type_user_id' => $sellerType->id, 'user_status_id' => $status->id, 'password' => 'secret123',
        ]);
        $provider = Provider::create([
            'user_id' => $seller->id, 'business_name' => 'Campana Store', 'is_active' => true,
        ]);
        $client = User::create([
            'name' => 'Cliente Campana', 'email' => 'buycampana-'.uniqid().'@example.com',
            'type_user_id' => $clientType->id, 'user_status_id' => $status->id, 'password' => 'secret123',
        ]);
        $address = Address::create([
            'user_id' => $client->id, 'country_id' => $country->id,
            'street' => 'Calle', 'number' => '1', 'is_primary' => true,
        ]);
        $order = Order::create([
            'provider_id' => $provider->id, 'user_id' => $client->id, 'address_id' => $address->id,
            'order_number' => 'PIDE-'.uniqid(), 'status' => 'pending',
            'subtotal' => 1000, 'delivery_fee' => 0, 'discount' => 0, 'total' => 1000,
            'payment_method' => 'mercadopago',
        ]);

        return [$client, $seller, $order->fresh()];
    }

    private function makeUser(string $type): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $type.' Campana',
            'email' => strtolower($type).'-campana-'.uniqid().'@example.com',
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function makeAssistant(User $principal, string $name): User
    {
        $secondary = User::create([
            'name' => $name,
            'email' => $principal->email,
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Soporte'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'secret123',
        ]);

        $module = \App\Models\Module::firstOrCreate(['description' => 'Administrar']);
        $page = \App\Models\Page::firstOrCreate(
            ['url' => 'consultas-sugerencias'],
            ['description' => 'Consultas y Soporte', 'module_id' => $module->id]
        );
        $secondary->pages()->syncWithoutDetaching([$page->id]);

        return $secondary->fresh();
    }
}
