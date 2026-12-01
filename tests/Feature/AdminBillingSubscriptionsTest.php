<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\MembershipPlan;
use App\Models\MembershipSubscription;
use App\Models\Provider;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBillingSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $type, string $name, string $email, ?string $country = null): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'type_user_id' => TypeUser::firstOrCreate(['description' => $type])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'secret123',
        ]);

        if ($country) {
            $cid = \App\Models\Country::firstOrCreate(['iso_code' => $country], ['name' => $country])->id;
            \App\Models\Address::create([
                'user_id' => $user->id, 'country_id' => $cid,
                'street' => 'Calle', 'number' => '1',
                'is_primary' => true, 'sort_order' => 0,
            ]);
        }

        return $user;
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

    private function makeProvider(string $name, string $email, string $group, string $sub): Provider
    {
        $user = $this->makeUser('Prestador', $name, $email);
        $provider = Provider::create([
            'user_id' => $user->id,
            'business_name' => $name.' SRL',
            'is_active' => true,
        ]);
        $g = Group::firstOrCreate(['description' => $group]);
        $s = SubGroup::firstOrCreate(['description' => $sub, 'group_id' => $g->id]);
        $provider->subgroups()->attach($s->id);

        return $provider;
    }

    private function setCountry(User $user, string $iso): void
    {
        $cid = \App\Models\Country::firstOrCreate(['iso_code' => $iso], ['name' => $iso])->id;
        \App\Models\Address::create([
            'user_id' => $user->id, 'country_id' => $cid,
            'street' => 'Calle', 'number' => '1',
            'is_primary' => true, 'sort_order' => 0,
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

    public function test_filtra_por_pais_del_suscripto(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');
        $plan = $this->makePlan();

        $ar = $this->makeUser('Prestador', 'Sus AR', 'susar@example.com', 'AR');
        $es = $this->makeUser('Prestador', 'Sus ES', 'suses@example.com', 'ES');
        $sinPais = $this->makeUser('Prestador', 'Sus Sin', 'sussin@example.com');

        foreach ([$ar, $es, $sinPais] as $u) {
            \App\Models\MembershipSubscription::create([
                'user_id' => $u->id, 'membership_plan_id' => $plan->id,
                'status' => \App\Models\MembershipSubscription::STATUS_ACTIVE,
                'started_at' => now(),
            ]);
        }

        // Sin filtro de pais: los tres.
        $this->actingAs($admin)->getJson('/admin/billing/subscriptions')
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->actingAs($admin)->getJson('/admin/billing/subscriptions?country=AR')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.name', 'Sus AR');

        $this->actingAs($admin)->getJson('/admin/billing/subscriptions?country=ES')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.name', 'Sus ES');

        $this->actingAs($admin)->getJson('/admin/billing/subscriptions?country=XX')
            ->assertStatus(422);
    }

    public function test_dar_de_baja_cancela_sin_borrar(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');
        $plan = $this->makePlan();
        $user = $this->makeUser('Prestador', 'Baja', 'baja@example.com');

        $sub = \App\Models\MembershipSubscription::create([
            'user_id' => $user->id, 'membership_plan_id' => $plan->id,
            'status' => \App\Models\MembershipSubscription::STATUS_ACTIVE,
            'started_at' => now(),
        ]);

        $this->actingAs($this->makeUser('Prestador', 'Otro', 'otro@example.com'))
            ->postJson("/admin/billing/subscriptions/{$sub->id}/cancel")
            ->assertStatus(403);

        $this->actingAs($admin)
            ->postJson("/admin/billing/subscriptions/{$sub->id}/cancel")
            ->assertOk()
            ->assertJson(['success' => true]);

        $fresh = $sub->fresh();
        $this->assertSame(\App\Models\MembershipSubscription::STATUS_CANCELLED, $fresh->status);
        $this->assertNotNull($fresh->cancelled_at);

        // Idempotente.
        $this->actingAs($admin)->postJson("/admin/billing/subscriptions/{$sub->id}/cancel")
            ->assertOk();

        // Ya no sale en activas, sigue en todas.
        $this->actingAs($admin)->getJson('/admin/billing/subscriptions?status=active')
            ->assertOk()
            ->assertJsonCount(0, 'data');
        $this->actingAs($admin)->getJson('/admin/billing/subscriptions')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_cambiar_de_plan_migra_la_suscripcion(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');
        $planA = $this->makePlan('Plan A');
        $planB = $this->makePlan('Plan B');
        $user = $this->makeUser('Prestador', 'Cambio', 'cambio@example.com');

        $this->actingAs($admin)->postJson('/admin/billing/subscribe', [
            'user_id' => $user->id, 'plan_id' => $planA->id,
        ])->assertCreated();

        $this->actingAs($admin)->postJson('/admin/billing/subscribe', [
            'user_id' => $user->id, 'plan_id' => $planB->id,
        ])->assertCreated();

        // Una sola suscripcion, ahora en el plan B.
        $this->assertSame(1, \App\Models\MembershipSubscription::where('user_id', $user->id)->count());
        $this->assertSame($planB->id, (int) \App\Models\MembershipSubscription::where('user_id', $user->id)->first()->membership_plan_id);
    }

    public function test_filtra_por_usuario(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');
        $plan = $this->makePlan();
        $u1 = $this->makeUser('Prestador', 'Uno', 'uno@example.com');
        $u2 = $this->makeUser('Prestador', 'Dos', 'dos@example.com');

        foreach ([$u1, $u2] as $u) {
            \App\Models\MembershipSubscription::create([
                'user_id' => $u->id, 'membership_plan_id' => $plan->id,
                'status' => \App\Models\MembershipSubscription::STATUS_ACTIVE,
                'started_at' => now(),
            ]);
        }

        $this->actingAs($admin)->getJson('/admin/billing/subscriptions?user_id='.$u1->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user.name', 'Uno');
    }

    public function test_solo_prestadores_sin_plan_activo(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        // Hogar + AR, sin suscripcion: aparece.
        $libre = $this->makeProvider('Libre Hogar', 'libre@example.com', 'Hogar', 'Plomeros');
        $this->setCountry($libre->user, 'AR');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=libre&country=AR')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Al suscribirlo deja de aparecer en el buscador.
        $plan = $this->makePlan();
        $this->actingAs($admin)->postJson('/admin/billing/subscribe', [
            'user_id' => $libre->user->id, 'plan_id' => $plan->id,
        ])->assertCreated();

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=libre&country=AR')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
