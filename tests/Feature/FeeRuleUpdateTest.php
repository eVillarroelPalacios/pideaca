<?php

namespace Tests\Feature;

use App\Models\FeeRule;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeeRuleUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_rechaza_invitados(): void
    {
        $rule = $this->makeRule();

        $this->putJson('/admin/billing/fee-rules/'.$rule->id, ['percent' => 5])
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->assertEquals(2, $rule->fresh()->percent);
    }

    public function test_rechaza_usuarios_no_admin(): void
    {
        $user = $this->makeUser('Cliente');
        $rule = $this->makeRule();

        $this->actingAs($user)->putJson('/admin/billing/fee-rules/'.$rule->id, ['percent' => 5])
            ->assertStatus(403)
            ->assertJsonPath('success', false);
        $this->assertEquals(2, $rule->fresh()->percent);
    }

    public function test_admin_actualiza_valores_sin_tocar_modulo(): void
    {
        $admin = $this->makeUser('Admin');
        $rule = $this->makeRule();

        $this->actingAs($admin)->putJson('/admin/billing/fee-rules/'.$rule->id, [
            'percent' => 5,
            'min_fee' => 300,
            'module' => 'hogar',
        ])->assertOk()->assertJsonPath('success', true);

        $fresh = $rule->fresh();
        $this->assertEquals(5, $fresh->percent);
        $this->assertEquals(300, $fresh->min_fee);
        $this->assertSame('mercado', $fresh->module);
    }

    public function test_rechaza_porcentaje_invalido_con_422(): void
    {
        $admin = $this->makeUser('Admin');
        $rule = $this->makeRule();

        $this->actingAs($admin)->putJson('/admin/billing/fee-rules/'.$rule->id, ['percent' => 150])
            ->assertStatus(422)->assertJsonValidationErrors(['percent']);
        $this->assertEquals(2, $rule->fresh()->percent);
    }

    public function test_actualizar_inexistente_da_404(): void
    {
        $admin = $this->makeUser('Admin');

        $this->actingAs($admin)->putJson('/admin/billing/fee-rules/999999', ['percent' => 5])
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
