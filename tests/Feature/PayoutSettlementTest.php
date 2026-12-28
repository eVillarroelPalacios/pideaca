<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\FeeRule;
use App\Models\Group;
use App\Models\Order;
use App\Models\PayoutAccount;
use App\Models\Provider;
use App\Models\ServiceOrder;
use App\Models\Settlement;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PayoutSettlementTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $type = TypeUser::firstOrCreate(['description' => 'Admin']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => 'Admin Liquidaciones',
            'email' => 'admin-liq-'.uniqid().'@example.com',
            'type_user_id' => $type->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function user(string $name): User
    {
        $type = TypeUser::firstOrCreate(['description' => 'Prestador']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@example.com',
            'type_user_id' => $type->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function provider(User $owner, string $businessName): Provider
    {
        return Provider::create([
            'user_id' => $owner->id,
            'business_name' => $businessName,
            'is_active' => true,
        ]);
    }

    private function feeRules(): void
    {
        FeeRule::create(['module' => 'mercado', 'country' => 'AR', 'currency' => 'ARS', 'percent' => 2, 'min_fee' => 150, 'active' => true]);
        FeeRule::create(['module' => 'hogar', 'country' => 'AR', 'currency' => 'ARS', 'percent' => 2, 'min_fee' => 150, 'active' => true]);
    }

    private function mpCharge(string $module, string $orderType, int $orderId, float $amount, string $mpId): Charge
    {
        return Charge::create([
            'module' => $module,
            'order_type' => $orderType,
            'order_id' => $orderId,
            'amount' => $amount,
            'currency' => 'ARS',
            'method' => Charge::METHOD_MERCADOPAGO,
            'status' => Charge::STATUS_VERIFIED,
            'transaction_reference' => $mpId,
        ]);
    }

    public function test_resumen_agrupa_por_prestador_y_aplica_regla_vigente(): void
    {
        $this->feeRules();
        $admin = $this->admin();

        $comercioOwner = $this->user('Comercio Uno');
        $comercio = $this->provider($comercioOwner, 'Tienda Uno');
        PayoutAccount::create([
            'user_id' => $comercioOwner->id,
            'currency' => 'ARS',
            'holder_name' => 'Tienda Uno',
            'cbu' => '0000003100010000000001',
            'alias_cbu' => 'tienda.uno',
            'is_active' => true,
            'is_default' => true,
        ]);

        $client = $this->user('Cliente Uno');
        $order = Order::create([
            'provider_id' => $comercio->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-1001',
            'status' => 'delivered',
            'total' => 10000,
            'payment_method' => 'mercadopago',
        ]);
        $this->mpCharge('mercado', 'order', $order->id, 10000, 'MP-1001');

        // Pedido NO finalizado: debe quedar excluido.
        $pendingOrder = Order::create([
            'provider_id' => $comercio->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-1002',
            'status' => 'confirmed',
            'total' => 20000,
            'payment_method' => 'mercadopago',
        ]);
        $this->mpCharge('mercado', 'order', $pendingOrder->id, 20000, 'MP-1002');

        // Hogar: seña 10% de presupuesto $100.000 = $10.000; comisión 2% del presupuesto = $2.000.
        $hogarOwner = $this->user('Hogar Uno');
        $hogar = $this->provider($hogarOwner, 'Electricista Uno');
        $group = Group::create(['description' => 'Hogar']);
        $subgroup = SubGroup::create(['description' => 'Electricidad', 'group_id' => $group->id]);
        $so = ServiceOrder::create([
            'customer_id' => $client->id,
            'sub_group_id' => $subgroup->id,
            'merchant_id' => $hogar->id,
            'order_type' => ServiceOrder::TYPE_QUOTE,
            'status' => ServiceOrder::STATUS_COMPLETED,
            'total_amount' => 100000,
            'deposit_amount' => 10000,
            'escrow_status' => ServiceOrder::ESCROW_RELEASED,
        ]);
        $this->mpCharge('hogar', 'service_order', $so->id, 10000, 'MP-2001');

        $r = $this->actingAs($admin)->getJson('/admin/billing/payouts/summary?period=all')->assertOk();
        $r->assertJsonPath('kpis.total_gross', 20000)
            ->assertJsonPath('kpis.total_fee', 2200) // 2000 (2% x presupuesto hogar) + 200 (2% x 10000 comercio)
            ->assertJsonPath('kpis.total_gross_count', 2)
            ->assertJsonPath('kpis.hogar_providers', 1)
            ->assertJsonPath('kpis.comercio_providers', 1);

        $rows = collect($r->json('rows'));
        $this->assertCount(2, $rows);
        $comercioRow = $rows->firstWhere('sector', 'comercio');
        $hogarRow = $rows->firstWhere('sector', 'hogar');
        $this->assertSame('1 Pedido Con Éxito', $comercioRow['items_label']);
        $this->assertSame(200.0, (float) $comercioRow['fee']);
        $this->assertSame(9800.0, (float) $comercioRow['net']);
        $this->assertSame('tienda.uno', $comercioRow['alias']);
        $this->assertSame('1 Trabajo Finalizado', $hogarRow['items_label']);
        $this->assertSame(2000.0, (float) $hogarRow['fee']);
        $this->assertSame(8000.0, (float) $hogarRow['net']);
    }

    public function test_sena_chica_menor_al_minimo_de_liquidacion_cobra_solo_porcentaje(): void
    {
        $this->feeRules();
        $admin = $this->admin();
        $owner = $this->user('Hogar Chico');
        $provider = $this->provider($owner, 'Servicio Chico');
        $group = Group::create(['description' => 'Hogar']);
        $subgroup = SubGroup::create(['description' => 'Plomeria', 'group_id' => $group->id]);
        $client = $this->user('Cliente Chico');
        $so = ServiceOrder::create([
            'customer_id' => $client->id,
            'sub_group_id' => $subgroup->id,
            'merchant_id' => $provider->id,
            'order_type' => ServiceOrder::TYPE_QUOTE,
            'status' => ServiceOrder::STATUS_COMPLETED,
            'total_amount' => 500,
            'deposit_amount' => 50,
            'escrow_status' => ServiceOrder::ESCROW_RELEASED,
        ]);
        $this->mpCharge('hogar', 'service_order', $so->id, 50, 'MP-3001');

        $r = $this->actingAs($admin)->getJson('/admin/billing/payouts/summary?period=all')->assertOk();
        $row = $r->json('rows.0');
        // Total recaudado ($50) no supera el mínimo ($150): no aplica mínimo y cobra solo 2% de $500 = $10.
        $this->assertSame(50.0, (float) $row['gross']);
        $this->assertSame(10.0, (float) $row['fee']);
        $this->assertSame(40.0, (float) $row['net']);
    }

    public function test_cobro_chico_no_aplica_minimo_y_cobra_solo_porcentaje(): void
    {
        $this->feeRules();
        $admin = $this->admin();
        $owner = $this->user('Comercio Chico');
        $provider = $this->provider($owner, 'Tienda Chica');
        PayoutAccount::create([
            'user_id' => $owner->id,
            'currency' => 'ARS',
            'holder_name' => 'Tienda Chica',
            'cbu' => '0000003100010000000099',
            'is_active' => true,
        ]);
        $client = $this->user('Cliente Chico 2');
        $order = Order::create([
            'provider_id' => $provider->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-CHICO-1',
            'status' => 'delivered',
            'total' => 100,
            'payment_method' => 'mercadopago',
        ]);
        $this->mpCharge('mercado', 'order', $order->id, 100, 'MP-CHICO-1');

        $r = $this->actingAs($admin)->getJson('/admin/billing/payouts/summary?period=all')->assertOk();
        $row = $r->json('rows.0');
        $this->assertSame(100.0, (float) $row['gross']);
        $this->assertSame(2.0, (float) $row['fee']); // 2% de $100, sin mínimo $150
        $this->assertSame(98.0, (float) $row['net']);
    }

    public function test_no_permite_transferir_cuando_el_neto_es_cero(): void
    {
        $this->feeRules();
        // Comisión variable del 100%: el neto queda en $0 aunque se saltee el mínimo.
        FeeRule::where('module', 'mercado')->update(['percent' => 100, 'min_fee' => 150]);
        $admin = $this->admin();
        $owner = $this->user('Hogar Neto Cero');
        $provider = $this->provider($owner, 'Servicio Neto Cero');
        $client = $this->user('Cliente Neto Cero');
        $order = Order::create([
            'provider_id' => $provider->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-CERO-1',
            'status' => 'delivered',
            'total' => 100,
            'payment_method' => 'mercadopago',
        ]);
        $this->mpCharge('mercado', 'order', $order->id, 100, 'MP-CERO-1');

        $this->actingAs($admin)->getJson('/admin/billing/payouts/summary?period=all')->assertOk()
            ->assertJsonPath('rows.0.net', 0);

        $this->actingAs($admin)->postJson('/admin/billing/payouts/settle', [
            'provider_ids' => [$provider->id],
            'period' => 'all',
        ])->assertStatus(422)->assertJsonPath('success', false);

        $this->assertSame(0, Settlement::count());
    }

    public function test_liquidacion_individual_crea_settlement_y_bloquea_duplicado(): void
    {
        $this->feeRules();
        $admin = $this->admin();
        $owner = $this->user('Comercio Dos');
        $provider = $this->provider($owner, 'Tienda Dos');
        PayoutAccount::create([
            'user_id' => $owner->id,
            'currency' => 'ARS',
            'holder_name' => 'Tienda Dos',
            'cbu' => '0000003100010000000009',
            'is_active' => true,
        ]);
        $client = $this->user('Cliente Dos');
        $order = Order::create([
            'provider_id' => $provider->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-2001',
            'status' => 'delivered',
            'total' => 10000,
            'payment_method' => 'mercadopago',
        ]);
        $this->mpCharge('mercado', 'order', $order->id, 10000, 'MP-4001');

        // Sin access token de MP: queda en proceso para transferencia manual.
        $r = $this->actingAs($admin)->postJson('/admin/billing/payouts/settle', [
            'provider_ids' => [$provider->id],
            'period' => 'all',
        ])->assertOk()->assertJsonPath('success', true);

        $settlement = Settlement::firstOrFail();
        $this->assertSame($owner->id, $settlement->user_id);
        $this->assertSame(10000.0, (float) $settlement->gross);
        $this->assertSame(200.0, (float) $settlement->fee);
        $this->assertSame(9800.0, (float) $settlement->net);
        $this->assertSame(Settlement::STATUS_PROCESSING, $settlement->status);

        // No debería quedar pendiente para nueva liquidación.
        $this->actingAs($admin)->postJson('/admin/billing/payouts/settle', [
            'provider_ids' => [$provider->id],
            'period' => 'all',
        ])->assertStatus(422);
    }

    public function test_payout_mp_usa_payload_oficial_y_marca_liquidacion_pagada(): void
    {
        $this->feeRules();
        config(['services.mercadopago.access_token' => 'TEST-ACCESS-TOKEN']);

        $captured = null;
        Http::fake(function ($request) use (&$captured) {
            if (str_contains($request->url(), '/v1/payouts')) {
                $captured = $request;

                return Http::response(['id' => 'POP-123', 'status' => 'completed'], 202);
            }

            return Http::response([], 404);
        });

        $admin = $this->admin();
        $owner = $this->user('Comercio Payout');
        $provider = $this->provider($owner, 'Tienda Payout');
        PayoutAccount::create([
            'user_id' => $owner->id,
            'currency' => 'ARS',
            'holder_name' => 'Tienda Payout',
            'cbu' => '0000003100010000000009',
            'is_active' => true,
        ]);
        $client = $this->user('Cliente Payout');
        $order = Order::create([
            'provider_id' => $provider->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-PAY-1',
            'status' => 'delivered',
            'total' => 10000,
            'payment_method' => 'mercadopago',
        ]);
        $this->mpCharge('mercado', 'order', $order->id, 10000, 'MP-PAY-1');

        $this->actingAs($admin)->postJson('/admin/billing/payouts/settle', [
            'provider_ids' => [$provider->id],
            'period' => 'all',
        ])->assertOk()->assertJsonPath('success', true);

        $settlement = Settlement::firstOrFail();
        $this->assertSame('https://api.mercadopago.com/v1/payouts', $captured->url());
        $this->assertSame('settlement-'.$settlement->id, $captured->header('X-Idempotency-Key')[0]);
        $body = $captured->data();
        $this->assertSame('settlement-'.$settlement->id, $body['external_reference']);
        $this->assertSame('account', $body['transactions'][0]['type']);
        $this->assertSame('0000003100010000000009', $body['transactions'][0]['account']['number']);
        $this->assertSame('Tienda Payout', $body['transactions'][0]['account']['holder']);
        $this->assertSame(['currency' => 'ARS', 'value' => '9800.00'], $body['transactions'][0]['amount']);
        $this->assertSame(Settlement::STATUS_PAID, $settlement->fresh()->status);
        $this->assertSame('POP-123', $settlement->fresh()->payout_id);
    }

    public function test_exporta_csv_con_detalle_filtrado(): void
    {
        $this->feeRules();
        $admin = $this->admin();
        $owner = $this->user('Comercio Tres');
        $provider = $this->provider($owner, 'Tienda Tres');
        $client = $this->user('Cliente Tres');
        $order = Order::create([
            'provider_id' => $provider->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-3001',
            'status' => 'delivered',
            'total' => 10000,
            'payment_method' => 'mercadopago',
        ]);
        $this->mpCharge('mercado', 'order', $order->id, 10000, 'MP-5001');

        $r = $this->actingAs($admin)->get('/admin/billing/payouts/export?period=all');
        $r->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('Tienda Tres', $r->getContent());
        $this->assertStringContainsString('MP-5001', $r->getContent());
    }

    public function test_no_admin_no_accede(): void
    {
        $this->actingAs($this->user('No Admin'))
            ->getJson('/admin/billing/payouts/summary')
            ->assertForbidden();
    }
}
