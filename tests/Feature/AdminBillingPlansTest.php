<?php

namespace Tests\Feature;

use App\Models\MembershipPlan;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBillingPlansTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $type = TypeUser::firstOrCreate(['description' => 'Admin']);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => 'Admin Planes',
            'email' => 'admin-planes-'.uniqid().'@example.com',
            'type_user_id' => $type->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Plan Hogar Mensual',
            'currency' => 'ARS',
            'price' => 15000,
            'billing_days' => 30,
            'grace_days' => 15,
            'active' => true,
        ], $overrides);
    }

    public function test_crea_plan_con_moneda_valida(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/billing/plans', $this->payload())
            ->assertCreated()
            ->assertJsonPath('plan.currency', 'ARS');
    }

    public function test_rechaza_moneda_invalida(): void
    {
        $this->actingAs($this->admin())->postJson('/admin/billing/plans', $this->payload(['currency' => 'ARG']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['currency']);

        $this->assertSame(0, MembershipPlan::count());
    }

    public function test_actualizar_moneda_invalida_falla(): void
    {
        $admin = $this->admin();
        $plan = MembershipPlan::create([
            'name' => 'Plan Test',
            'module' => 'hogar',
            'currency' => 'ARS',
            'price' => 10000,
            'billing_days' => 30,
            'grace_days' => 15,
            'active' => true,
        ]);

        $this->actingAs($admin)->putJson("/admin/billing/plans/{$plan->id}", ['currency' => 'USD'])
            ->assertStatus(422);

        $this->assertSame('ARS', $plan->fresh()->currency);
    }
}
