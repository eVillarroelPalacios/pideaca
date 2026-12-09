<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Module;
use App\Models\Page;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El prestador envía/modifica presupuestos con firstOrCreate + fill/save:
 * el aviso al cliente debe salir en el updated (el created nace con
 * precio 0 y se descarta), sin duplicar y sin avisar en aceptar/rechazar.
 */
class QuoteProposalNotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $providerUser;

    private Provider $provider;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $prestadorType = TypeUser::firstOrCreate(['description' => 'Prestador']);
        $clienteType = TypeUser::firstOrCreate(['description' => 'Cliente']);
        UserStatus::firstOrCreate(['status' => 'Activo']);

        $module = Module::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        Page::firstOrCreate(
            ['url' => 'solicitar-servicio'],
            ['description' => 'Solicitar Servicio', 'module_id' => $module->id]
        );

        $this->providerUser = User::create([
            'name' => 'Plomero', 'email' => 'plomero@example.com',
            'type_user_id' => $prestadorType->id, 'password' => 'secret123',
        ]);
        $this->provider = Provider::create([
            'user_id' => $this->providerUser->id,
            'business_name' => 'Plomería Express', 'is_active' => true,
        ]);
        $this->customer = User::create([
            'name' => 'Ana', 'email' => 'ana@example.com',
            'type_user_id' => $clienteType->id, 'password' => 'secret123',
        ]);

        $group = Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        config(['catalog.service_group_id' => $group->id]);
        $subgroup = SubGroup::firstOrCreate(['description' => 'Plomeros', 'group_id' => $group->id]);
        $this->provider->subgroups()->attach($subgroup->id);
        $this->subgroupId = $subgroup->id;

        $this->customer->pages()->syncWithoutDetaching(
            Page::where('url', 'solicitar-servicio')->value('id')
        );
    }

    private int $subgroupId;

    private function makeQuoteOrder(): ServiceOrder
    {
        return ServiceOrder::create([
            'customer_id' => $this->customer->id,
            'sub_group_id' => $this->subgroupId,
            'merchant_id' => null,
            'order_type' => ServiceOrder::TYPE_QUOTE,
            'status' => ServiceOrder::STATUS_REQUESTED,
            'visit_fee' => 0,
            'additional_cost' => 0,
            'total_amount' => 0,
            'escrow_status' => ServiceOrder::ESCROW_HOLDING,
            'description' => 'Pierde agua la canilla.',
        ]);
    }

    private function quoteNotifications(): int
    {
        return UserNotification::where('user_id', $this->customer->id)
            ->where('type', UserNotification::TYPE_QUOTE_PROPOSAL)
            ->count();
    }

    public function test_web_propose_notifies_customer_once_with_service_kind(): void
    {
        $order = $this->makeQuoteOrder();

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$order->id.'/quote-proposal', [
                'proposed_price' => 250000,
                'estimated_time' => '5 horas',
                'details' => 'Ese trabajo lo hago en ese tiempo',
            ])
            ->assertOk();

        $this->assertSame(1, $this->quoteNotifications());

        $row = UserNotification::where('user_id', $this->customer->id)
            ->where('type', UserNotification::TYPE_QUOTE_PROPOSAL)
            ->latest('id')->firstOrFail();

        $this->assertSame($order->id, $row->data['order_id']);
        $this->assertSame('service', $row->data['kind']);
    }

    public function test_web_modify_proposal_notifies_again(): void
    {
        $order = $this->makeQuoteOrder();

        $payload = [
            'proposed_price' => 250000,
            'estimated_time' => '5 horas',
        ];

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$order->id.'/quote-proposal', $payload)
            ->assertOk();

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$order->id.'/quote-proposal', [
                'proposed_price' => 230000,
                'estimated_time' => '4 horas',
            ])
            ->assertOk();

        $this->assertSame(2, $this->quoteNotifications());
    }

    public function test_mobile_propose_notifies_customer(): void
    {
        $order = $this->makeQuoteOrder();

        $this->actingAs($this->providerUser, 'sanctum')
            ->postJson('/api/mobile/v1/provider/orders/'.$order->id.'/propose', [
                'proposed_price' => 120000,
                'estimated_time' => '2 horas',
            ])
            ->assertCreated();

        $this->assertSame(1, $this->quoteNotifications());
    }

    public function test_identical_resubmit_still_notifies_once(): void
    {
        $order = $this->makeQuoteOrder();
        $payload = ['proposed_price' => 250000, 'estimated_time' => '5 horas'];

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$order->id.'/quote-proposal', $payload)
            ->assertOk();
        $this->assertSame(1, $this->quoteNotifications());

        // Mismo contenido: igual avisa (fue un envío explícito), una sola vez.
        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$order->id.'/quote-proposal', $payload)
            ->assertOk();
        $this->assertSame(2, $this->quoteNotifications());
    }

    public function test_accept_or_touch_does_not_send_quote_proposal(): void
    {
        $order = $this->makeQuoteOrder();

        $this->actingAs($this->providerUser)
            ->postJson('/api/v1/provider/service-orders/'.$order->id.'/quote-proposal', [
                'proposed_price' => 250000,
                'estimated_time' => '5 horas',
            ])
            ->assertOk();

        $this->assertSame(1, $this->quoteNotifications());

        $quote = $order->quotes()->whereNotNull('provider_id')->latest('id')->firstOrFail();

        // Aceptar cambia el estado: no debe avisar como propuesta nueva.
        $quote->update(['status' => 'accepted']);
        $this->assertSame(1, $this->quoteNotifications());

        // Toques sin cambios de contenido tampoco avisan.
        $quote->touch();
        $this->assertSame(1, $this->quoteNotifications());
    }
}
