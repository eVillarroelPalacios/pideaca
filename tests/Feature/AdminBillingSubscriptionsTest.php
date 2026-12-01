<?php

namespace Tests\Feature;

use App\Models\MembershipPlan;
use App\Models\MembershipSubscription;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBillingSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $type, string $name, string $email): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'type_user_id' => TypeUser::firstOrCreate(['description' => $type])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'secret123',
        ]);
    }

    private function makePlan(string $name = 'Plan Hogar Mensual'): MembershipPlan
    {
        return MembershipPlan::create([
            'name' => $name,
            'module' => 'hogar',
            'currency' => 'ARS',
            'price' => 20000,
            'billing_days' => 30,
            'grace_days' => 10,
            'active' => true,
        ]);
    }

    public function test_rechaza_invitados_y_no_admin(): void
    {
        $this->getJson('/admin/billing/subscriptions')->assertStatus(403);

        $this->actingAs($this->makeUser('Prestador', 'P', 'p@example.com'))
            ->getJson('/admin/billing/subscriptions')
            ->assertStatus(403);
    }

    public function test_admin_lista_suscripciones_con_filtros(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');
        $plan = $this->makePlan();
        $other = MembershipPlan::create([
            'name' => 'Plan Pro', 'module' => 'hogar', 'currency' => 'ARS',
            'price' => 50000, 'billing_days' => 30, 'grace_days' => 15, 'active' => true,
        ]);

        $u1 = $this->makeUser('Prestador', 'Plomero Uno', 'uno@example.com');
        $u2 = $this->makeUser('Prestador', 'Plomero Dos', 'dos@example.com');

        MembershipSubscription::create([
            'user_id' => $u1->id, 'membership_plan_id' => $plan->id,
            'status' => MembershipSubscription::STATUS_ACTIVE, 'started_at' => now(),
        ]);
        MembershipSubscription::create([
            'user_id' => $u2->id, 'membership_plan_id' => $other->id,
            'status' => MembershipSubscription::STATUS_CANCELLED, 'started_at' => now()->subMonth(),
        ]);

        $this->actingAs($admin)->getJson('/admin/billing/subscriptions')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['name' => 'Plomero Uno']);

        // Filtro por plan.
        $this->actingAs($admin)->getJson('/admin/billing/subscriptions?plan_id='.$plan->id)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Filtro por estado.
        $this->actingAs($admin)->getJson('/admin/billing/subscriptions?status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)->getJson('/admin/billing/subscriptions?status=cancelled')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_suscribir_aparece_en_el_listado(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');
        $plan = $this->makePlan();
        $user = $this->makeUser('Prestador', 'Nuevo', 'nuevo@example.com');

        $this->actingAs($admin)->postJson('/admin/billing/subscribe', [
            'user_id' => $user->id,
            'plan_id' => $plan->id,
        ])->assertCreated();

        $this->actingAs($admin)->getJson('/admin/billing/subscriptions')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.name', 'Nuevo');
    }
}
