<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Charge;
use App\Models\Country;
use App\Models\Group;
use App\Models\Order;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use App\Services\ServiceEscrowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Acreditación instantánea de cobros de Mercado Pago sin depender del webhook:
 * polling de estado del pedido, retorno de Checkout Pro, seña de Hogar,
 * seguridad anti-replay/pertinencia y comando de reconciliación.
 */
class InstantChargeVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $merchantUser;

    private Provider $provider;

    private SubGroup $subgroup;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.mercadopago.access_token', 'TEST-MP-TOKEN');
        Config::set('services.mercadopago.base_url', 'https://api.mercadopago.com');
        Config::set('services.mercadopago.webhook_secret', 'WH-SECRET');

        $clientType = TypeUser::firstOrCreate(['description' => 'Cliente']);
        $merchantType = TypeUser::firstOrCreate(['description' => 'Comercio']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        $this->client = User::create([
            'name' => 'Cliente Instant',
            'email' => 'instant-client-'.uniqid().'@example.com',
            'type_user_id' => $clientType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
        $this->merchantUser = User::create([
            'name' => 'Comercio Instant',
            'email' => 'instant-shop-'.uniqid().'@example.com',
            'type_user_id' => $merchantType->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
        $this->provider = Provider::create([
            'user_id' => $this->merchantUser->id,
            'business_name' => 'Instant Store',
            'is_active' => true,
        ]);

        $group = Group::firstOrCreate(['description' => 'Servicios Instant']);
        config(['catalog.service_group_id' => $group->id]);
        $this->subgroup = SubGroup::firstOrCreate([
            'description' => 'Plomería Instant',
            'group_id' => $group->id,
        ]);
        $this->provider->subgroups()->attach($this->subgroup->id);
    }

    public function test_web_payment_status_acredita_al_instante_sin_webhook(): void
    {
        $order = $this->makeMpOrder();
        $charge = $this->makePendingCharge('order', $order->id, 1000);

        Http::fake([
            '*/v1/payments/search*' => Http::response([
                'results' => [[
                    'id' => '9001001',
                    'status' => 'approved',
                    'external_reference' => 'charge:'.$charge->id,
                ]],
            ], 200),
        ]);

        $this->actingAs($this->client)
            ->getJson("/api/orders/{$order->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('charge.status', 'verified')
            ->assertJsonPath('charge.paid', true);

        $fresh = $charge->fresh();
        $this->assertSame(Charge::STATUS_VERIFIED, $fresh->status);
        $this->assertSame('9001001', $fresh->transaction_reference);
        Http::assertSentCount(1);
    }

    public function test_mobile_payment_status_acredita_al_instante_sin_webhook(): void
    {
        $order = $this->makeMpOrder();
        $charge = $this->makePendingCharge('order', $order->id, 1000);

        Http::fake([
            '*/v1/payments/search*' => Http::response([
                'results' => [[
                    'id' => '9001002',
                    'status' => 'approved',
                    'external_reference' => 'charge:'.$charge->id,
                ]],
            ], 200),
        ]);

        $this->actingAs($this->client, 'sanctum')
            ->getJson("/api/mobile/v1/market/orders/{$order->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('charge.status', 'verified')
            ->assertJsonPath('charge.paid', true);

        $this->assertSame(Charge::STATUS_VERIFIED, $charge->fresh()->status);
    }

    public function test_payment_status_aplica_throttle_y_force_lo_omite(): void
    {
        $order = $this->makeMpOrder();
        $charge = $this->makePendingCharge('order', $order->id, 1000);

        Http::fake([
            '*/v1/payments/search*' => Http::response([
                'results' => [[
                    'id' => '9001003',
                    'status' => 'pending',
                    'external_reference' => 'charge:'.$charge->id,
                ]],
            ], 200),
        ]);

        // Primer poll: consulta MP. Segundo inmediato: cacheado (throttle).
        $this->actingAs($this->client)->getJson("/api/orders/{$order->id}/payment-status")->assertOk()->assertJsonPath('charge.paid', false);
        $this->actingAs($this->client)->getJson("/api/orders/{$order->id}/payment-status")->assertOk()->assertJsonPath('charge.paid', false);
        Http::assertSentCount(1);

        // Botón "Verificar ahora" (?force=1): consulta MP en el acto.
        $this->actingAs($this->client)->getJson("/api/orders/{$order->id}/payment-status?force=1")->assertOk()->assertJsonPath('charge.paid', false);
        Http::assertSentCount(2);
    }

    public function test_payment_status_rechaza_usuario_ajeno_sin_llamar_a_mp(): void
    {
        $order = $this->makeMpOrder();
        $this->makePendingCharge('order', $order->id, 1000);

        $other = User::create([
            'name' => 'Otro',
            'email' => 'otro-'.uniqid().'@example.com',
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Cliente'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'secret123',
        ]);

        Http::fake();

        $this->actingAs($other)
            ->getJson("/api/orders/{$order->id}/payment-status?force=1")
            ->assertStatus(403);

        Http::assertNothingSent();
    }

    public function test_retorno_web_acredita_con_payment_id_sin_buscar_ni_webhook(): void
    {
        $order = $this->makeMpOrder();
        $charge = $this->makePendingCharge('order', $order->id, 1000);

        Http::fake([
            '*/v1/payments/9002001' => Http::response([
                'id' => '9002001',
                'status' => 'approved',
                'external_reference' => 'charge:'.$charge->id,
            ], 200),
        ]);

        $this->get("/checkout/return?status=success&charge_id={$charge->id}&payment_id=9002001")
            ->assertOk()
            ->assertSee('Pago acreditado', false);

        $fresh = $charge->fresh();
        $this->assertSame(Charge::STATUS_VERIFIED, $fresh->status);
        $this->assertSame('9002001', $fresh->transaction_reference);
        Http::assertSentCount(1);
    }

    public function test_retorno_con_payment_id_ignora_throttle_de_un_poll_previo(): void
    {
        $order = $this->makeMpOrder();
        $charge = $this->makePendingCharge('order', $order->id, 1000);

        // t=0: poll de fondo consulta MP y todavía figura pendiente (deja throttle).
        Http::fake([
            '*/v1/payments/search*' => Http::response([
                'results' => [[
                    'id' => '9002500',
                    'status' => 'pending',
                    'external_reference' => 'charge:'.$charge->id,
                ]],
            ], 200),
            '*/v1/payments/9002500' => Http::response([
                'id' => '9002500',
                'status' => 'approved',
                'external_reference' => 'charge:'.$charge->id,
            ], 200),
        ]);

        $this->actingAs($this->client)
            ->getJson("/api/orders/{$order->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('charge.paid', false);

        // t=1s: el cliente vuelve de MP con payment_id aprobado. Debe acreditar igual.
        $this->get("/checkout/return?status=success&charge_id={$charge->id}&payment_id=9002500")
            ->assertOk()
            ->assertSee('Pago acreditado', false);

        $this->assertSame(Charge::STATUS_VERIFIED, $charge->fresh()->status);
        $this->assertSame('9002500', $charge->fresh()->transaction_reference);
    }

    public function test_retorno_movil_acredita_sena_y_avanza_orden_de_servicio(): void
    {
        $serviceOrder = $this->makeQuotedServiceOrder();
        $charge = $this->makePendingCharge('service_order', $serviceOrder->id, 150, 200.0);

        Http::fake([
            '*/v1/payments/9003001' => Http::response([
                'id' => '9003001',
                'status' => 'approved',
                'external_reference' => 'charge:'.$charge->id,
            ], 200),
        ]);

        $this->get("/movil/pago?status=success&charge_id={$charge->id}&payment_id=9003001")
            ->assertOk()
            ->assertSee('Pago acreditado', false);

        $this->assertSame(Charge::STATUS_VERIFIED, $charge->fresh()->status);

        $so = $serviceOrder->fresh();
        $this->assertSame(ServiceOrder::STATUS_IN_PROGRESS, $so->status);
        $this->assertSame(ServiceOrder::ESCROW_HOLDING, $so->escrow_status);
        $expectedDeposit = round(1500 * \App\Support\DepositSettings::percent() / 100, 2);
        $this->assertGreaterThan(0, $expectedDeposit);
        $this->assertSame($expectedDeposit, (float) $so->deposit_amount);
    }

    public function test_retorno_no_acredita_si_payment_id_pertenece_a_otro_cobro(): void
    {
        $myOrder = $this->makeMpOrder();
        $otherOrder = $this->makeMpOrder();
        $myCharge = $this->makePendingCharge('order', $myOrder->id, 1000);
        $otherCharge = $this->makePendingCharge('order', $otherOrder->id, 5000);

        // El payment_id 9999 está aprobado pero pertenece a OTRO charge.
        Http::fake([
            '*/v1/payments/9999' => Http::response([
                'id' => '9999',
                'status' => 'approved',
                'external_reference' => 'charge:'.$otherCharge->id,
            ], 200),
            '*/v1/payments/search*' => Http::response(['results' => []], 200),
        ]);

        $this->get("/checkout/return?status=success&charge_id={$myCharge->id}&payment_id=9999")
            ->assertOk()
            ->assertSee('Pago en proceso', false)
            ->assertDontSee('Pago acreditado', false);

        $this->assertSame(Charge::STATUS_PENDING, $myCharge->fresh()->status);
        $this->assertSame('PREF-ORIGINAL', $myCharge->fresh()->transaction_reference);
    }

    public function test_pago_no_aprobado_sigue_pendiente_y_conserva_preferencia(): void
    {
        $order = $this->makeMpOrder();
        $charge = $this->makePendingCharge('order', $order->id, 1000);

        Http::fake([
            '*/v1/payments/search*' => Http::response([
                'results' => [
                    [
                        'id' => '9004001',
                        'status' => 'in_process',
                        'external_reference' => 'charge:'.$charge->id,
                    ],
                    [
                        'id' => '9003009',
                        'status' => 'rejected',
                        'external_reference' => 'charge:'.$charge->id,
                    ],
                ],
            ], 200),
        ]);

        $this->actingAs($this->client)
            ->getJson("/api/orders/{$order->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('charge.status', Charge::STATUS_PENDING)
            ->assertJsonPath('charge.paid', false);

        $fresh = $charge->fresh();
        $this->assertSame(Charge::STATUS_PENDING, $fresh->status);
        // No pisa el preference_id mientras el pago no esté aprobado.
        $this->assertSame('PREF-ORIGINAL', $fresh->transaction_reference);
    }

    public function test_deposit_paid_consulta_mp_solo_en_modo_sincronizacion(): void
    {
        $serviceOrder = $this->makeQuotedServiceOrder();
        $charge = $this->makePendingCharge('service_order', $serviceOrder->id, 150, 200.0);

        $calls = 0;
        Http::fake(function ($request) use (&$calls, $charge) {
            $calls++;

            return Http::response([
                'results' => [[
                    'id' => '9005001',
                    'status' => 'approved',
                    'external_reference' => 'charge:'.$charge->id,
                ]],
            ], 200);
        });

        $escrow = app(ServiceEscrowService::class);

        // Listados (por defecto): solo lee BD, cero HTTP.
        $this->assertFalse($escrow->depositPaid($serviceOrder));
        $this->assertSame(0, $calls);

        // Acción puntual: consulta MP, acredita y avanza la orden.
        $this->assertTrue($escrow->depositPaid($serviceOrder, true));
        $this->assertSame(1, $calls);
        $this->assertSame(Charge::STATUS_VERIFIED, $charge->fresh()->status);
        $this->assertSame(ServiceOrder::STATUS_IN_PROGRESS, $serviceOrder->fresh()->status);

        // Segunda llamada: ya verificada, no vuelve a consultar MP.
        $this->assertTrue($escrow->depositPaid($serviceOrder, true));
        $this->assertSame(1, $calls);
    }

    public function test_si_webhook_no_tiene_secret_da_403_pero_polling_acredita_igual(): void
    {
        Config::set('services.mercadopago.webhook_secret', '');

        $order = $this->makeMpOrder();
        $charge = $this->makePendingCharge('order', $order->id, 1000);

        Http::fake([
            '*/v1/payments/search*' => Http::response([
                'results' => [[
                    'id' => '9006001',
                    'status' => 'approved',
                    'external_reference' => 'charge:'.$charge->id,
                ]],
            ], 200),
        ]);

        // El webhook rechaza por falta de secreta: el cobro sigue pendiente.
        $this->postJson('/webhooks/mercadopago', ['type' => 'payment', 'data' => ['id' => '9006001']], [
            'x-signature' => 'ts=1,v1=bad',
            'x-request-id' => 'req-1',
        ])->assertStatus(403);

        $this->assertSame(Charge::STATUS_PENDING, $charge->fresh()->status);

        // Sin webhook, el polling lo acredita directo contra MP.
        $this->actingAs($this->client)
            ->getJson("/api/orders/{$order->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('charge.paid', true);

        $this->assertSame(Charge::STATUS_VERIFIED, $charge->fresh()->status);
        $this->assertSame('9006001', $charge->fresh()->transaction_reference);
    }

    public function test_webhook_valido_sigue_acreditando_y_es_idempotente_con_polling(): void
    {
        $order = $this->makeMpOrder();
        $charge = $this->makePendingCharge('order', $order->id, 1000);

        Http::fake([
            '*/v1/payments/search*' => Http::response([
                'results' => [[
                    'id' => '9007001',
                    'status' => 'approved',
                    'external_reference' => 'charge:'.$charge->id,
                ]],
            ], 200),
            '*/v1/payments/9007001' => Http::response([
                'id' => '9007001',
                'status' => 'approved',
                'external_reference' => 'charge:'.$charge->id,
            ], 200),
        ]);

        // 1) Polling acredita primero.
        $this->actingAs($this->client)
            ->getJson("/api/orders/{$order->id}/payment-status")
            ->assertOk()
            ->assertJsonPath('charge.paid', true);

        // 2) Llega el webhook del mismo pago: ya existe verificado, no consulta MP de nuevo.
        $dataId = '9007001';
        $requestId = 'req-'.uniqid();
        $ts = (string) time();
        $sig = hash_hmac('sha256', "id:{$dataId};request-id:{$requestId};ts:{$ts};", 'WH-SECRET');

        $this->postJson('/webhooks/mercadopago', ['type' => 'payment', 'data' => ['id' => $dataId]], [
            'x-signature' => "ts={$ts},v1={$sig}",
            'x-request-id' => $requestId,
        ])->assertOk()->assertJsonPath('status', 'verified');

        Http::assertSentCount(1);
        $this->assertSame(Charge::STATUS_VERIFIED, $charge->fresh()->status);

        // 3) Webhook con secreta configurada también acredita un cobro nuevo (firma válida).
        $order2 = $this->makeMpOrder();
        $charge2 = $this->makePendingCharge('order', $order2->id, 1200);
        Http::fake([
            '*/v1/payments/9007002' => Http::response([
                'id' => '9007002',
                'status' => 'approved',
                'external_reference' => 'charge:'.$charge2->id,
            ], 200),
        ]);
        $dataId2 = '9007002';
        $ts2 = (string) time();
        $req2 = 'req-'.uniqid();
        $sig2 = hash_hmac('sha256', "id:{$dataId2};request-id:{$req2};ts:{$ts2};", 'WH-SECRET');

        $this->postJson('/webhooks/mercadopago', ['type' => 'payment', 'data' => ['id' => $dataId2]], [
            'x-signature' => "ts={$ts2},v1={$sig2}",
            'x-request-id' => $req2,
        ])->assertOk()->assertJsonPath('status', 'verified');

        $this->assertSame(Charge::STATUS_VERIFIED, $charge2->fresh()->status);
    }

    public function test_anti_replay_un_pago_ya_acreditado_no_acredita_otro_cobro(): void
    {
        $order1 = $this->makeMpOrder();
        $order2 = $this->makeMpOrder();

        $this->makePendingCharge('order', $order1->id, 1000, 10.0)->update([
            'status' => Charge::STATUS_VERIFIED,
            'transaction_reference' => '5550001',
        ]);

        $second = $this->makePendingCharge('order', $order2->id, 1000);

        Http::fake([
            '*/v1/payments/search*' => Http::response([
                'results' => [[
                    'id' => '5550001',
                    'status' => 'approved',
                    'external_reference' => 'charge:'.$second->id,
                ]],
            ], 200),
        ]);

        $this->actingAs($this->client)
            ->getJson("/api/orders/{$order2->id}/payment-status?force=1")
            ->assertOk()
            ->assertJsonPath('charge.paid', false);

        $this->assertSame(Charge::STATUS_PENDING, $second->fresh()->status);
    }

    public function test_comando_verify_pending_acredita_aprobados_y_dry_run_no_consulta(): void
    {
        $orderA = $this->makeMpOrder();
        $orderB = $this->makeMpOrder();
        $orderC = $this->makeMpOrder();

        $chargeA = $this->makePendingCharge('order', $orderA->id, 1000);
        $chargeB = $this->makePendingCharge('order', $orderB->id, 1000);
        $chargeC = $this->makePendingCharge('order', $orderC->id, 1000);

        Http::fake(function ($request) use ($chargeA) {
            if ((string) ($request['external_reference'] ?? '') === 'charge:'.$chargeA->id) {
                return Http::response([
                    'results' => [[
                        'id' => '9100001',
                        'status' => 'approved',
                        'external_reference' => 'charge:'.$chargeA->id,
                    ]],
                ], 200);
            }

            return Http::response(['results' => []], 200);
        });

        $this->artisan('charges:verify-pending', ['--dry-run' => true])
            ->assertExitCode(0);

        Http::assertNothingSent();
        $this->assertSame(Charge::STATUS_PENDING, $chargeA->fresh()->status);

        $this->artisan('charges:verify-pending')->assertExitCode(0);

        $this->assertSame(Charge::STATUS_VERIFIED, $chargeA->fresh()->status);
        $this->assertSame('9100001', $chargeA->fresh()->transaction_reference);
        $this->assertSame(Charge::STATUS_PENDING, $chargeB->fresh()->status);
        $this->assertSame(Charge::STATUS_PENDING, $chargeC->fresh()->status);
    }

    // ------------------------------------------------------------- helpers

    private function makeMpOrder(): Order
    {
        $country = Country::firstOrCreate(['name' => 'Argentina'], ['iso_code' => 'AR']);
        $address = Address::create([
            'user_id' => $this->client->id,
            'country_id' => $country->id,
            'street' => 'Calle',
            'number' => '123',
            'is_primary' => true,
        ]);

        return Order::create([
            'provider_id' => $this->provider->id,
            'user_id' => $this->client->id,
            'address_id' => $address->id,
            'order_number' => 'PIDE-'.uniqid(),
            'status' => 'pending',
            'delivery_type' => 'delivery',
            'delivery_status' => 'pending',
            'payment_method' => 'mercadopago',
            'subtotal' => 1000,
            'delivery_fee' => 0,
            'discount' => 0,
            'total' => 1000,
        ]);
    }

    private function makeQuotedServiceOrder(): ServiceOrder
    {
        return ServiceOrder::create([
            'customer_id' => $this->client->id,
            'merchant_id' => $this->provider->id,
            'sub_group_id' => $this->subgroup->id,
            'order_type' => ServiceOrder::TYPE_EMERGENCY,
            'status' => ServiceOrder::STATUS_QUOTED,
            'visit_fee' => 0,
            'additional_cost' => 1500,
            'total_amount' => 1500,
            'escrow_status' => ServiceOrder::ESCROW_HOLDING,
        ]);
    }

    private function makePendingCharge(string $orderType, int $orderId, float $amount, float $fee = 10.0): Charge
    {
        return Charge::create([
            'module' => $orderType === 'service_order' ? 'hogar' : 'mercado',
            'order_type' => $orderType,
            'order_id' => $orderId,
            'amount' => $amount,
            'currency' => 'ARS',
            'method' => Charge::METHOD_MERCADOPAGO,
            'status' => Charge::STATUS_PENDING,
            'transaction_reference' => 'PREF-ORIGINAL',
            'fee' => $fee,
            'net' => $amount - $fee,
            'split_marketplace' => false,
        ]);
    }
}
