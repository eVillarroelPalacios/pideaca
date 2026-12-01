<?php

namespace Tests\Feature;

use App\Models\MembershipInvoice;
use App\Models\MembershipPlan;
use App\Models\MembershipSubscription;
use App\Models\Provider;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Mis Pagos" del prestador del Hogar (solo lectura).
 */
class ProviderMembershipTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $type, string $email): User
    {
        return User::create([
            'name' => $type.' Test',
            'email' => $email,
            'type_user_id' => TypeUser::firstOrCreate(['description' => $type])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'secret123',
        ]);
    }

    private function makeProvider(User $owner): Provider
    {
        $provider = Provider::create([
            'user_id' => $owner->id,
            'business_name' => 'Hogar Test',
            'is_active' => true,
        ]);
        $group = \App\Models\Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        $sub = \App\Models\SubGroup::firstOrCreate(['description' => 'Plomeros', 'group_id' => $group->id]);
        $provider->subgroups()->attach($sub->id);

        return $provider;
    }

    private function makePlan(): MembershipPlan
    {
        return MembershipPlan::create([
            'name' => 'Plan Hogar', 'module' => 'hogar', 'currency' => 'ARS',
            'price' => 20000, 'billing_days' => 30, 'grace_days' => 10, 'active' => true,
        ]);
    }

    public function test_requiere_autenticacion_y_rol(): void
    {
        $this->getJson('/api/v1/provider/membership')->assertStatus(401);
        $this->actingAs($this->makeUser('Cliente', 'c@example.com'), 'sanctum')
            ->getJson('/api/mobile/v1/provider/membership')
            ->assertStatus(403);
    }

    public function test_muestra_plan_facturas_y_estado(): void
    {
        $owner = $this->makeUser('Prestador', 'p@example.com');
        $this->makeProvider($owner);
        $plan = $this->makePlan();

        MembershipSubscription::create([
            'user_id' => $owner->id, 'membership_plan_id' => $plan->id,
            'status' => MembershipSubscription::STATUS_ACTIVE, 'started_at' => now()->subDays(5),
        ]);
        MembershipInvoice::create([
            'user_id' => $owner->id, 'membership_plan_id' => $plan->id,
            'plan_name' => $plan->name, 'amount' => 20000, 'currency' => 'ARS',
            'period_start' => now()->subDays(5)->toDateString(),
            'period_end' => now()->addDays(25)->toDateString(),
            'due_date' => now()->addDays(25)->toDateString(),
            'status' => MembershipInvoice::STATUS_PENDING,
        ]);

        $res = $this->actingAs($owner, 'sanctum')->getJson('/api/mobile/v1/provider/membership')
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame('Plan Hogar', $res->json('subscription.plan.name'));
        $this->assertCount(1, $res->json('invoices'));
        $this->assertSame('pending', $res->json('account.status'));
        $this->assertEqualsWithDelta(20000, (float) $res->json('account.debt'), 0.01);
        $this->assertFalse((bool) $res->json('account.suspended'));
    }

    public function test_no_ve_datos_de_otro_prestador(): void
    {
        $owner = $this->makeUser('Prestador', 'p1@example.com');
        $this->makeProvider($owner);
        $other = $this->makeUser('Prestador', 'p2@example.com');
        $this->makeProvider($other);
        $plan = $this->makePlan();

        MembershipSubscription::create([
            'user_id' => $other->id, 'membership_plan_id' => $plan->id,
            'status' => MembershipSubscription::STATUS_ACTIVE, 'started_at' => now(),
        ]);

        $res = $this->actingAs($owner, 'sanctum')->getJson('/api/mobile/v1/provider/membership')
            ->assertOk();

        $this->assertNull($res->json('subscription'));
        $this->assertSame([], $res->json('invoices'));
        $this->assertSame('ok', $res->json('account.status'));
    }
}
