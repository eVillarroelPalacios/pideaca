<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Country;
use App\Models\Group;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderMessage;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Chat del trabajo: la conversacion entre el cliente y el prestador de una
 * orden de servicio. Solo los dos pueden leerla y escribir en ella.
 */
class ServiceChatTest extends TestCase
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

        $this->customer = User::create([
            'name' => 'Cliente Chat',
            'email' => 'chat-cliente@example.com',
            'type_user_id' => $clienteType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        $this->otherCustomer = User::create([
            'name' => 'Otro Cliente',
            'email' => 'chat-otro@example.com',
            'type_user_id' => $clienteType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        $this->providerUser = User::create([
            'name' => 'Prestador Chat',
            'email' => 'chat-prestador@example.com',
            'type_user_id' => $prestadorType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        $this->provider = Provider::create([
            'user_id' => $this->providerUser->id,
            'business_name' => 'Casa Chat',
            'rating' => 4,
            'balance' => 0,
            'is_active' => true,
        ]);

        $group = Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        config(['catalog.service_group_id' => $group->id]);

        $this->subgroup = SubGroup::firstOrCreate(
            ['description' => 'Plomeros Chat', 'group_id' => $group->id]
        );

        $this->provider->subgroups()->attach($this->subgroup->id);
    }

    public function test_el_cliente_escribe_y_el_prestador_lee_el_mensaje(): void
    {
        $orden = $this->orden();

        $this->actingAs($this->customer)
            ->postJson('/api/v1/customer/service-orders/'.$orden->id.'/messages', [
                'body' => 'Hola, ya puede venir?',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.message.body', 'Hola, ya puede venir?')
            ->assertJsonPath('data.message.mine', true);

        $this->assertDatabaseHas('service_order_messages', [
            'service_order_id' => $orden->id,
            'sender_user_id' => $this->customer->id,
            'body' => 'Hola, ya puede venir?',
        ]);

        $this->actingAs($this->providerUser)
            ->getJson('/api/v1/provider/service-orders/'.$orden->id.'/messages')
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'Hola, ya puede venir?')
            ->assertJsonPath('data.messages.0.mine', false)
            ->assertJsonPath('data.messages.0.sender.role', 'cliente')
            ->assertJsonPath('data.unread_count', 1);
    }

    public function test_el_prestador_responde_en_el_chat(): void
    {
        $orden = $this->orden();

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$orden->id.'/messages', [
                'body' => 'Voy en camino.',
            ])
            ->assertOk();

        $this->actingAs($this->customer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/messages')
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'Voy en camino.')
            ->assertJsonPath('data.messages.0.sender.role', 'prestador');
    }

    public function test_la_api_movil_comparte_el_chat(): void
    {
        $orden = $this->orden();

        $this->actingAs($this->customer, 'sanctum')
            ->postJson('/api/mobile/v1/service-orders/'.$orden->id.'/messages', [
                'body' => 'Desde la app',
            ])
            ->assertOk();

        $this->actingAs($this->providerUser, 'sanctum')
            ->getJson('/api/mobile/v1/provider/orders/'.$orden->id.'/messages')
            ->assertOk()
            ->assertJsonPath('data.messages.0.body', 'Desde la app');

        $this->actingAs($this->providerUser, 'sanctum')
            ->postJson('/api/mobile/v1/provider/orders/'.$orden->id.'/messages', [
                'body' => 'Recibido',
            ])
            ->assertOk();

        $this->assertSame(2, ServiceOrderMessage::where('service_order_id', $orden->id)->count());
    }

    public function test_un_tercero_no_puede_leer_ni_escribir_en_el_chat(): void
    {
        $orden = $this->orden();

        $this->actingAs($this->otherCustomer)
            ->getJson('/api/v1/customer/service-orders/'.$orden->id.'/messages')
            ->assertStatus(404);

        $this->actingAs($this->otherCustomer)
            ->postJson('/api/v1/customer/service-orders/'.$orden->id.'/messages', [
                'body' => 'Me meto',
            ])
            ->assertStatus(404);

        $this->assertSame(0, ServiceOrderMessage::where('service_order_id', $orden->id)->count());
    }

    public function test_el_mensaje_no_puede_estar_vacio(): void
    {
        $orden = $this->orden();

        $this->actingAs($this->customer)
            ->postJson('/api/v1/customer/service-orders/'.$orden->id.'/messages', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['body']);

        $this->actingAs($this->customer)
            ->postJson('/api/v1/customer/service-orders/'.$orden->id.'/messages', ['body' => '   '])
            ->assertStatus(422);

        $this->assertSame(0, ServiceOrderMessage::where('service_order_id', $orden->id)->count());
    }

    public function test_marcar_leidos_limpia_el_contador_del_otro(): void
    {
        $orden = $this->orden();

        $this->actingAs($this->customer)
            ->postJson('/api/v1/customer/service-orders/'.$orden->id.'/messages', ['body' => 'Hola'])
            ->assertOk();

        $this->actingAs($this->providerUser)
            ->getJson('/api/v1/provider/service-orders/'.$orden->id.'/messages')
            ->assertJsonPath('data.unread_count', 1);

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$orden->id.'/messages/read')
            ->assertOk();

        $this->actingAs($this->providerUser)
            ->getJson('/api/v1/provider/service-orders/'.$orden->id.'/messages')
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_el_mensaje_avisa_al_otro_por_push(): void
    {
        $orden = $this->orden();

        $this->actingAs($this->customer)
            ->postJson('/api/v1/customer/service-orders/'.$orden->id.'/messages', ['body' => 'Avisame cuando llegues'])
            ->assertOk();

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $this->providerUser->id,
            'type' => 'chat_message',
        ]);
    }

    private function orden(array $overrides = []): ServiceOrder
    {
        return ServiceOrder::create(array_merge([
            'customer_id' => $this->customer->id,
            'merchant_id' => $this->provider->id,
            'sub_group_id' => $this->subgroup->id,
            'order_type' => ServiceOrder::TYPE_EMERGENCY,
            'status' => ServiceOrder::STATUS_PROVIDER_DISPATCHED,
            'latitude' => -34.6037,
            'longitude' => -58.3816,
            'visit_fee' => 0,
            'additional_cost' => 1500,
            'total_amount' => 1500,
            'escrow_status' => ServiceOrder::ESCROW_HOLDING,
        ], $overrides));
    }
}
