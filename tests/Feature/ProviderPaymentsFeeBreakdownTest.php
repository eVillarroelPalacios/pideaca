<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\Order;
use App\Models\Provider;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderPaymentsFeeBreakdownTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $typeName, string $name): User
    {
        $type = TypeUser::firstOrCreate(['description' => $typeName]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $name,
            'email' => strtolower(str_replace(' ', '-', $name)).'-'.uniqid().'@example.com',
            'type_user_id' => $type->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function createOrderWithCharge(User $owner, Provider $provider, float $amount, float $fee, ?float $percent = 2): void
    {
        $client = $this->makeUser('Cliente', 'Cliente '.$provider->id);
        $order = Order::create([
            'provider_id' => $provider->id,
            'user_id' => $client->id,
            'order_number' => 'ORD-FEE-'.$provider->id.'-'.uniqid(),
            'status' => 'delivered',
            'total' => $amount,
            'payment_method' => 'mercadopago',
        ]);
        Charge::create([
            'module' => 'mercado',
            'order_type' => 'order',
            'order_id' => $order->id,
            'amount' => $amount,
            'currency' => 'ARS',
            'method' => Charge::METHOD_MERCADOPAGO,
            'status' => Charge::STATUS_VERIFIED,
            'transaction_reference' => 'MP-FEE-'.uniqid(),
            'fee_percent' => $percent,
            'fee_fixed' => 0,
            'fee_min' => 150,
            'fee' => $fee,
            'net' => round($amount - $fee, 2),
        ]);
    }

    public function test_mis_pagos_devuelve_porcentaje_monto_y_kpis_de_comision(): void
    {
        $owner = $this->makeUser('Prestador', 'Prestador Tarifas');
        $provider = Provider::create([
            'user_id' => $owner->id,
            'business_name' => 'Comercio Tarifas',
            'is_active' => true,
        ]);

        $this->createOrderWithCharge($owner, $provider, 7000, 150);
        $this->createOrderWithCharge($owner, $provider, 20000, 400);

        $r = $this->actingAs($owner)->getJson('/profile/payments/mp-dashboard?days=30');

        $r->assertOk()->assertJsonPath('success', true);
        $this->assertSame(550.0, (float) $r->json('kpis.fees'));
        $this->assertSame(2.04, (float) $r->json('kpis.fee_pct'));

        $txs = collect($r->json('transactions'))->keyBy('fee');
        $this->assertEquals(2.0, (float) $txs[150]['fee_percent']);
        $this->assertEquals(150.0, (float) $txs[150]['fee_min']);
        $this->assertEquals(2.14, (float) $txs[150]['fee_effective_percent']);
        $this->assertEquals(400.0, (float) $txs[400]['fee']);
        $this->assertEquals(2.0, (float) $txs[400]['fee_effective_percent']);
    }

    public function test_panel_admin_tambien_incluye_porcentajes(): void
    {
        $admin = $this->makeUser('Admin', 'Admin Tarifas');
        $owner = $this->makeUser('Prestador', 'Prestador Admin');
        $provider = Provider::create([
            'user_id' => $owner->id,
            'business_name' => 'Comercio Admin',
            'is_active' => true,
        ]);
        $this->createOrderWithCharge($owner, $provider, 10000, 200);

        $r = $this->actingAs($admin)->getJson('/profile/payments/mp-dashboard?scope=all&days=30')
            ->assertOk();
        $this->assertSame(200.0, (float) $r->json('kpis.fees'));
        $this->assertSame(2.0, (float) $r->json('kpis.fee_pct'));
        $this->assertSame(2.0, (float) $r->json('transactions.0.fee_percent'));
    }

    public function test_usuario_sin_prestador_recibe_estructura_vacia_con_kpis(): void
    {
        $user = $this->makeUser('Cliente', 'Cliente Sin Prestador');

        $r = $this->actingAs($user)->getJson('/profile/payments/mp-dashboard')
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertSame(0.0, (float) $r->json('kpis.fees'));
        $this->assertSame(0.0, (float) $r->json('kpis.fee_pct'));
        $this->assertSame([], $r->json('transactions'));
    }
}
