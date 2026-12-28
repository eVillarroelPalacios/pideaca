<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\FeeRule;
use App\Models\LedgerEntry;
use App\Models\Order;
use App\Models\PayoutAccount;
use App\Models\Provider;
use App\Models\Settlement;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PayoutSyncAndErrorsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return $this->user('Admin Payouts', 'Admin');
    }

    private function user(string $name, string $type = 'Prestador'): User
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

    private function setUpComercio(string $suffix, float $total = 10000): array
    {
        FeeRule::firstOrCreate(
            ['module' => 'mercado', 'country' => 'AR', 'currency' => 'ARS'],
            ['percent' => 2, 'min_fee' => 150, 'active' => true]
        );
        FeeRule::where('module', 'mercado')->update(['percent' => 2, 'min_fee' => 150, 'active' => true]);

        $owner = $this->user('Owner '.$suffix);
        $provider = Provider::create([
            'user_id' => $owner->id,
            'business_name' => 'Comercio '.$suffix,
            'is_active' => true,
        ]);
        PayoutAccount::create([
            'user_id' => $owner->id,
            'currency' => 'ARS',
            'holder_name' => 'Comercio '.$suffix,
            'cbu' => '000000310001000000'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
            'is_active' => true,
            'is_default' => true,
        ]);
        $client = $this->user('Cliente '.$suffix, 'Cliente');
        $order = Order::create([
            'provider_id' => $provider->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-'.$suffix,
            'status' => 'delivered',
            'total' => $total,
            'payment_method' => 'mercadopago',
        ]);
        Charge::create([
            'module' => 'mercado',
            'order_type' => 'order',
            'order_id' => $order->id,
            'amount' => $total,
            'currency' => 'ARS',
            'method' => Charge::METHOD_MERCADOPAGO,
            'status' => Charge::STATUS_VERIFIED,
            'transaction_reference' => 'MP-'.$suffix,
        ]);

        return [$owner, $provider];
    }

    private function makeProcessingSettlement(User $owner, string $payoutId, string $payoutStatus = 'created'): Settlement
    {
        return Settlement::create([
            'user_id' => $owner->id,
            'currency' => 'ARS',
            'gross' => 10000,
            'fee' => 200,
            'net' => 9800,
            'status' => Settlement::STATUS_PROCESSING,
            'payout_id' => $payoutId,
            'payout_status' => $payoutStatus,
            'payout_at' => now()->subHour(),
            'notes' => 'Liquidación de prueba',
        ]);
    }

    public function test_payout_aceptado_queda_en_proceso_y_sync_automatico_lo_liquida_sin_duplicar_ledger(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-TOKEN']);
        $state = ['payout_status' => 'created', 'tx_status' => 'pending', 'tx_detail' => 'pending'];
        Http::fake(function ($request) use (&$state) {
            if (str_contains($request->url(), '/transactions')) {
                return Http::response([
                    'transactions' => [['status' => $state['tx_status'], 'status_detail' => $state['tx_detail']]],
                ], 200);
            }
            if (strtoupper($request->method()) === 'GET') {
                return Http::response(['id' => 'POP-OK-1', 'status' => $state['payout_status']], 200);
            }

            return Http::response(['id' => 'POP-OK-1', 'status' => $state['payout_status']], 202);
        });

        $admin = $this->admin();
        [$owner, $provider] = $this->setUpComercio('OK1');

        $this->actingAs($admin)->postJson('/admin/billing/payouts/settle', [
            'provider_ids' => [$provider->id],
            'period' => 'all',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('settlements.0.payout.ok', true)
            ->assertJsonPath('settlements.0.payout.status', 'created');

        $settlement = Settlement::firstOrFail();
        $this->assertSame(Settlement::STATUS_PROCESSING, $settlement->status);
        $this->assertSame('created', $settlement->payout_status);
        $this->assertSame('POP-OK-1', $settlement->payout_id);

        $row = collect($this->actingAs($admin)->getJson('/admin/billing/payouts/summary?status=all&period=all')
            ->assertOk()->json('rows'))->first();
        $this->assertSame('En proceso (esperando MP)', $row['status_label']);
        $this->assertSame('POP-OK-1', $row['payout_id']);

        // Sync mientras MP sigue procesando: no liquida todavía.
        $this->actingAs($admin)->postJson('/admin/billing/payouts/'.$settlement->id.'/sync')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('settlement.status', Settlement::STATUS_PROCESSING);

        $this->assertSame(0, LedgerEntry::where('type', LedgerEntry::TYPE_PAYOUT)->count());

        // Cuando MP confirma, el comando artisan la liquida.
        $state = ['payout_status' => 'completed', 'tx_status' => 'success', 'tx_detail' => 'accredited'];

        $this->artisan('payouts:sync')->assertExitCode(0);

        $settlement->refresh();
        $this->assertSame(Settlement::STATUS_PAID, $settlement->status);
        $this->assertNotNull($settlement->paid_at);
        $this->assertSame(1, LedgerEntry::where('reference_type', 'settlement')->where('reference_id', $settlement->id)->where('type', LedgerEntry::TYPE_PAYOUT)->count());
        $this->assertSame(-9800.0, (float) LedgerEntry::where('reference_id', $settlement->id)->where('type', LedgerEntry::TYPE_PAYOUT)->value('amount'));

        // Re-sincronizar no duplica el asiento en ledger.
        $this->artisan('payouts:sync')->assertExitCode(0);
        $this->assertSame(1, LedgerEntry::where('type', LedgerEntry::TYPE_PAYOUT)->count());
    }

    public function test_payout_rechazado_por_mp_guarda_motivo_lo_muestra_en_tabla_y_lo_loguea(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-TOKEN']);
        Http::fake([
            '*/v1/payouts' => Http::response([
                'message' => 'Forbidden',
                'error' => 'forbidden',
                'status' => 403,
                'cause' => [['code' => 'invalid_signature', 'description' => 'X-signature header is required']],
            ], 403),
        ]);

        $logPath = storage_path('logs/payouts.log');
        $logExisted = File::exists($logPath);
        $originalLog = $logExisted ? File::get($logPath) : null;

        try {
            $admin = $this->admin();
            [, $provider] = $this->setUpComercio('REJ1');

            $r = $this->actingAs($admin)->postJson('/admin/billing/payouts/settle', [
                'provider_ids' => [$provider->id],
                'period' => 'all',
            ])->assertOk()->assertJsonPath('settlements.0.payout.ok', false);

            $this->assertSame('rejected', $r->json('settlements.0.payout.status'));
            $this->assertStringContainsString('X-signature', (string) $r->json('settlements.0.payout.message'));

            $settlement = Settlement::firstOrFail();
            $this->assertSame(Settlement::STATUS_PROCESSING, $settlement->status);
            $this->assertSame('rejected', $settlement->payout_status);
            $this->assertNull($settlement->payout_id);

            $row = collect($this->actingAs($admin)->getJson('/admin/billing/payouts/summary?status=processing&period=all')
                ->assertOk()->json('rows'))->first();
            $this->assertNotNull($row);
            $this->assertSame('Rechazada por MP', $row['status_label']);
            $this->assertStringContainsString('X-signature', (string) $row['payout_detail']);
            $this->assertStringContainsString('Liquidación automática', (string) $settlement->notes);
            $this->assertSame(1, substr_count((string) $settlement->notes, '[MP]'));

            $this->assertTrue(File::exists($logPath));
            $logContent = File::get($logPath);
            $this->assertStringContainsString('payout.rejected', $logContent);
            $this->assertStringContainsString('X-signature', $logContent);
        } finally {
            if ($logExisted) {
                File::put($logPath, (string) $originalLog);
            } elseif (File::exists($logPath)) {
                File::delete($logPath);
            }
        }
    }

    public function test_timeout_en_create_payout_no_marca_rechazado_y_avisa_verificar_en_mp(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-TOKEN']);
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 20001 milliseconds'));

        $admin = $this->admin();
        [, $provider] = $this->setUpComercio('TIMEOUT1');

        $r = $this->actingAs($admin)->postJson('/admin/billing/payouts/settle', [
            'provider_ids' => [$provider->id],
            'period' => 'all',
        ])->assertOk()->assertJsonPath('settlements.0.payout.ok', false);

        $this->assertSame('timeout', $r->json('settlements.0.payout.status'));
        $this->assertSame(0, (int) $r->json('settlements.0.payout.http_status'));
        $this->assertStringContainsString('antes de usar pago manual', mb_strtolower((string) $r->json('settlements.0.payout.message')));

        $settlement = Settlement::firstOrFail();
        $this->assertSame(Settlement::STATUS_PROCESSING, $settlement->status);
        $this->assertSame('timeout', $settlement->payout_status);
        $this->assertNull($settlement->payout_id);

        $row = collect($this->actingAs($admin)->getJson('/admin/billing/payouts/summary?status=all&period=all')
            ->assertOk()->json('rows'))->first();
        $this->assertSame('Sin respuesta de MP', $row['status_label']);
        $this->assertNotNull($row['payout_detail']);
    }

    public function test_timeout_al_consultar_sync_devuelve_422_y_mantiene_estado(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-TOKEN']);
        $owner = $this->user('Owner Sync Timeout');
        $settlement = $this->makeProcessingSettlement($owner, 'POP-TIMEOUT', 'created');

        Http::fake(fn () => throw new ConnectionException('Connection timed out'));

        $this->actingAs($this->admin())
            ->postJson('/admin/billing/payouts/'.$settlement->id.'/sync')
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $settlement->refresh();
        $this->assertSame(Settlement::STATUS_PROCESSING, $settlement->status);
        $this->assertSame('created', $settlement->payout_status);
    }

    public function test_sync_no_degrada_una_liquidacion_ya_pagada_manualmente(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-TOKEN']);
        $owner = $this->user('Owner Pagado Manual');
        $settlement = $this->makeProcessingSettlement($owner, 'POP-MANUAL', 'approved');
        $paidAt = now()->subMinutes(30)->startOfSecond();
        $settlement->update([
            'status' => Settlement::STATUS_PAID,
            'payout_status' => 'approved',
            'paid_at' => $paidAt,
        ]);
        LedgerEntry::create([
            'user_id' => $owner->id,
            'type' => LedgerEntry::TYPE_PAYOUT,
            'currency' => 'ARS',
            'amount' => -9800,
            'reference_type' => 'settlement',
            'reference_id' => $settlement->id,
            'description' => 'Pago manual previo',
        ]);

        Http::fake([
            '*/v1/payouts/POP-MANUAL/transactions' => Http::response(['transactions' => [['status' => 'pending', 'status_detail' => 'pending']]], 200),
            '*/v1/payouts/POP-MANUAL' => Http::response(['id' => 'POP-MANUAL', 'status' => 'created'], 200),
        ]);

        $this->actingAs($this->admin())
            ->postJson('/admin/billing/payouts/'.$settlement->id.'/sync')
            ->assertOk()
            ->assertJsonPath('success', true);

        $settlement->refresh();
        $this->assertSame(Settlement::STATUS_PAID, $settlement->status);
        $this->assertSame('approved', $settlement->payout_status);
        $this->assertSame($paidAt->toDateTimeString(), $settlement->paid_at->toDateTimeString());
        $this->assertSame(1, LedgerEntry::where('reference_id', $settlement->id)->where('type', LedgerEntry::TYPE_PAYOUT)->count());
    }

    public function test_comando_payouts_sync_dry_run_no_consulta_mp_ni_modifica(): void
    {
        $owner = $this->user('Owner Dry Run');
        $settlement = $this->makeProcessingSettlement($owner, 'POP-DRY', 'created');

        Http::fake();
        $this->artisan('payouts:sync', ['--dry-run' => true])->assertExitCode(0);
        Http::assertNothingSent();

        $settlement->refresh();
        $this->assertSame(Settlement::STATUS_PROCESSING, $settlement->status);
        $this->assertSame('created', $settlement->payout_status);
    }

    public function test_sync_marca_rechazado_cuando_mp_cancela_el_payout(): void
    {
        config(['services.mercadopago.access_token' => 'TEST-TOKEN']);
        $owner = $this->user('Owner Cancelado');
        $settlement = $this->makeProcessingSettlement($owner, 'POP-CANC', 'created');

        Http::fake([
            '*/v1/payouts/POP-CANC/transactions' => Http::response(['transactions' => [['status' => 'canceled', 'status_detail' => 'cancelled_by_recipient_account_problem']]], 200),
            '*/v1/payouts/POP-CANC' => Http::response(['id' => 'POP-CANC', 'status' => 'canceled'], 200),
        ]);

        $this->artisan('payouts:sync')->assertExitCode(0);

        $settlement->refresh();
        $this->assertSame(Settlement::STATUS_PROCESSING, $settlement->status);
        $this->assertSame('rejected', $settlement->payout_status);
        $this->assertLessThanOrEqual(20, strlen((string) $settlement->payout_status));
    }
}
