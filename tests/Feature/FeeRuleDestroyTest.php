<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\FeeRule;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeeRuleDestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_rechaza_invitados(): void
    {
        $rule = $this->makeRule();

        $this->deleteJson('/admin/billing/fee-rules/'.$rule->id)
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->assertDatabaseHas('fee_rules', ['id' => $rule->id]);
    }

    public function test_rechaza_usuarios_no_admin(): void
    {
        $user = $this->makeUser('Cliente');
        $rule = $this->makeRule();

        $this->actingAs($user)->deleteJson('/admin/billing/fee-rules/'.$rule->id)
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->assertDatabaseHas('fee_rules', ['id' => $rule->id]);
    }

    public function test_admin_elimina_regla(): void
    {
        $admin = $this->makeUser('Admin');
        $rule = $this->makeRule();

        $this->actingAs($admin)->deleteJson('/admin/billing/fee-rules/'.$rule->id)
            ->assertOk()
            ->assertJsonPath('success', true);
        $this->assertDatabaseMissing('fee_rules', ['id' => $rule->id]);
    }

    public function test_eliminar_nula_referencia_en_cobros_y_conserva_montos(): void
    {
        $admin = $this->makeUser('Admin');
        $rule = $this->makeRule();
        $charge = Charge::create([
            'module' => 'mercado', 'order_type' => 'order', 'order_id' => 999,
            'amount' => 10000, 'currency' => 'ARS', 'method' => 'mercadopago',
            'status' => 'verified', 'fee_rule_id' => $rule->id,
            'fee_percent' => 2, 'fee_fixed' => 0, 'fee_min' => 0,
            'fee' => 200, 'net' => 9800,
        ]);

        $this->actingAs($admin)->deleteJson('/admin/billing/fee-rules/'.$rule->id)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('fee_rules', ['id' => $rule->id]);
        $fresh = $charge->fresh();
        $this->assertNull($fresh->fee_rule_id);
        $this->assertEquals(200, $fresh->fee);
        $this->assertEquals(9800, $fresh->net);
        $this->assertEquals(10000, $fresh->amount);
    }

    public function test_eliminar_inexistente_da_404(): void
    {
        $admin = $this->makeUser('Admin');

        $this->actingAs($admin)->deleteJson('/admin/billing/fee-rules/999999')
            ->assertStatus(404);
    }

    private function makeRule(): FeeRule
    {
        return FeeRule::create([
            'module' => 'mercado', 'country' => 'AR', 'currency' => 'ARS',
            'percent' => 2, 'fixed_fee' => 0, 'min_fee' => 0, 'active' => true,
        ]);
    }

    private function makeUser(string $type): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $type.' Comisiones',
            'email' => strtolower($type).'-'.uniqid().'@example.com',
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }
}
