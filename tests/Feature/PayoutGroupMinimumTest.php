<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\FeeRule;
use App\Models\Group;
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

class PayoutGroupMinimumTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $type = TypeUser::firstOrCreate(['description' => 'Admin']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => 'Admin Minimo',
            'email' => 'admin-min-'.uniqid().'@example.com',
            'type_user_id' => $type->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function user(string $name, string $type): User
    {
        $t = TypeUser::firstOrCreate(['description' => $type]);
        $s = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@example.com',
            'type_user_id' => $t->id,
            'user_status_id' => $s->id,
            'password' => 'secret123',
        ]);
    }

    private function makeHogarSenaCharges(array $pairs): Provider
    {
        FeeRule::updateOrCreate(
            ['module' => 'hogar', 'country' => 'AR', 'currency' => 'ARS'],
            ['percent' => 2, 'min_fee' => 150, 'active' => true]
        );

        $owner = $this->user('Prestador Señas', 'Prestador');
        $provider = Provider::create(['user_id' => $owner->id, 'business_name' => 'Servicios Señas', 'is_active' => true]);
        PayoutAccount::create([
            'user_id' => $owner->id,
            'currency' => 'ARS',
            'holder_name' => 'Servicios Señas',
            'cbu' => '0000003100010000000123',
            'is_active' => true,
            'is_default' => true,
        ]);

        $group = Group::firstOrCreate(['description' => 'Hogar']);
        $subgroup = SubGroup::firstOrCreate(['description' => 'General', 'group_id' => $group->id]);
        $client = $this->user('Cliente Señas', 'Cliente');

        foreach ($pairs as $i => [$budget, $deposit]) {
            $so = ServiceOrder::create([
                'customer_id' => $client->id,
                'sub_group_id' => $subgroup->id,
                'merchant_id' => $provider->id,
                'order_type' => ServiceOrder::TYPE_QUOTE,
                'status' => ServiceOrder::STATUS_COMPLETED,
                'total_amount' => $budget,
                'deposit_amount' => $deposit,
                'escrow_status' => ServiceOrder::ESCROW_RELEASED,
            ]);
            Charge::create([
                'module' => 'hogar',
                'order_type' => 'service_order',
                'order_id' => $so->id,
                'amount' => $deposit,
                'currency' => 'ARS',
                'method' => Charge::METHOD_MERCADOPAGO,
                'status' => Charge::STATUS_VERIFIED,
                'transaction_reference' => 'MP-SENA-'.($i + 1),
            ]);
        }

        return $provider;
    }

    public function test_ocho_senas_aplican_minimo_una_sola_vez_y_transfieren_neto_positivo(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-TOKEN']);
        $captured = null;
        Http::fake(function ($request) use (&$captured) {
            if (str_contains($request->url(), '/v1/payouts')) {
                $captured = $request;

                return Http::response(['id' => 'POP-SENAS-1', 'status' => 'completed'], 202);
            }

            return Http::response([], 404);
        });

        $pairs = array_fill(0, 8, [300, 30]); // 8 señas de $30 (presupuesto $300 c/u)
        $provider = $this->makeHogarSenaCharges($pairs);
        $admin = $this->admin();

        $r = $this->actingAs($admin)->getJson('/admin/billing/payouts/summary?period=all')->assertOk();
        $r->assertJsonPath('kpis.total_gross', 240)
            ->assertJsonPath('kpis.total_fee', 150)
            ->assertJsonPath('kpis.total_net_pending', 90);

        $row = $r->json('rows.0');
        $this->assertSame(8, (int) $row['tx_count']);
        $this->assertSame(240.0, (float) $row['gross']);
        $this->assertSame(150.0, (float) $row['fee']);
        $this->assertSame(90.0, (float) $row['net']);
        $this->assertSame('pending_payment', $row['status']);

        // Reparto proporcional: $150 / 8 = $18.75 de fee por seña, neto $11.25 c/u.
        foreach ($row['items'] as $it) {
            $this->assertSame(18.75, (float) $it['fee']);
            $this->assertSame(11.25, (float) $it['net']);
        }

        // Antes de la opción (b) esta liquidación no se podía crear porque net era 0.
        $this->actingAs($admin)->postJson('/admin/billing/payouts/settle', [
            'provider_ids' => [$provider->id],
            'period' => 'all',
        ])->assertOk()->assertJsonPath('success', true);

        $settlement = Settlement::firstOrFail();
        $this->assertSame(240.0, (float) $settlement->gross);
        $this->assertSame(150.0, (float) $settlement->fee);
        $this->assertSame(90.0, (float) $settlement->net);
        $this->assertSame(Settlement::STATUS_PAID, $settlement->status);
        $this->assertSame(['currency' => 'ARS', 'value' => '90.00'], $captured->data()['transactions'][0]['amount']);
    }

    public function test_reparto_proporcional_no_pierde_centavos(): void
    {
        $provider = $this->makeHogarSenaCharges([[500, 50], [600, 60], [700, 70]]);

        $r = $this->actingAs($this->admin())->getJson('/admin/billing/payouts/summary?period=all')->assertOk();
        $row = collect($r->json('rows'))->firstWhere('provider_id', $provider->id);

        // Total recaudado $180 > mínimo $150 -> fee grupal = $150 (varFee = 36).
        $this->assertSame(180.0, (float) $row['gross']);
        $this->assertSame(150.0, (float) $row['fee']);
        $this->assertSame(30.0, (float) $row['net']);

        $items = collect($row['items'])->sortBy('gross')->values();
        // Cuotas exactas: 41.666..., 50.00, 58.333... -> mayores restos dan +0.01 a la primera.
        $this->assertSame(41.67, (float) $items[0]['fee']);
        $this->assertSame(50.0, (float) $items[1]['fee']);
        $this->assertSame(58.33, (float) $items[2]['fee']);

        $this->assertSame(8.33, (float) $items[0]['net']);
        $this->assertSame(10.0, (float) $items[1]['net']);
        $this->assertSame(11.67, (float) $items[2]['net']);

        $sumFee = round(collect($row['items'])->sum('fee'), 2);
        $sumNet = round(collect($row['items'])->sum('net'), 2);
        $this->assertSame(150.0, $sumFee);
        $this->assertSame(30.0, $sumNet);
    }

    public function test_total_recaudado_menor_o_igual_al_minimo_no_aplica_minimo(): void
    {
        // Caso 1: total recaudado $100 (< $150) -> solo % (2% de presupuestos $500+$500 = $20).
        $provider = $this->makeHogarSenaCharges([[500, 50], [500, 50]]);
        $row = collect($this->actingAs($this->admin())->getJson('/admin/billing/payouts/summary?period=all')->assertOk()->json('rows'))
            ->firstWhere('provider_id', $provider->id);
        $this->assertSame(100.0, (float) $row['gross']);
        $this->assertSame(20.0, (float) $row['fee']);
        $this->assertSame(80.0, (float) $row['net']);

        // Caso 2: total recaudado exactamente $150 (== mínimo) -> tampoco aplica mínimo (fee 2% de $1000 = $20).
        $provider2 = $this->makeHogarSenaCharges([[1000, 150]]);
        $row2 = collect($this->actingAs($this->admin())->getJson('/admin/billing/payouts/summary?period=all&status=pending')->assertOk()->json('rows'))
            ->firstWhere('provider_id', $provider2->id);
        $this->assertSame(150.0, (float) $row2['gross']);
        $this->assertSame(20.0, (float) $row2['fee']);
        $this->assertSame(130.0, (float) $row2['net']);
    }
}
