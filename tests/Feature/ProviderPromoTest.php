<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Provider;
use App\Models\ProviderPromo;
use App\Models\SubGroup;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Mis promociones" del prestador (Fase A: gestión + exhibición).
 * Sin dinero: las promos solo se muestran, no alteran ningún cálculo.
 */
class ProviderPromoTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Provider $provider;

    protected function setUp(): void
    {
        parent::setUp();

        $prestador = \App\Models\TypeUser::firstOrCreate(['description' => 'Prestador']);
        $this->owner = User::factory()->create(['type_user_id' => $prestador->id]);
        $this->provider = Provider::create([
            'user_id' => $this->owner->id,
            'business_name' => 'Plomería Test',
            'zone' => 'Centro',
            'is_active' => true,
        ]);

        // Rubro Hogar: sin esto el prestador clasifica como comercio.
        $group = Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        $sub = SubGroup::firstOrCreate(['description' => 'Plomeros Test', 'group_id' => $group->id]);
        $this->provider->subgroups()->attach($sub->id);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'titulo' => '10% en tu primer servicio',
            'tipo' => 'percent',
            'valor' => 10,
            'aplica_a' => 'first_service',
            'service_types' => ['EMERGENCY'],
            'vigente_desde' => null,
            'vigente_hasta' => null,
            'activa' => true,
        ], $overrides);
    }

    public function test_dueno_crea_lista_actualiza_y_elimina(): void
    {
        $created = $this->actingAs($this->owner)->postJson(
            '/api/v1/provider/promos',
            $this->payload()
        )->assertCreated()->assertJson(['success' => true]);

        $id = $created->json('promo.id');

        $this->actingAs($this->owner)->getJson('/api/v1/provider/promos')
            ->assertOk()
            ->assertJsonCount(1, 'promos');

        $this->actingAs($this->owner)->putJson(
            "/api/v1/provider/promos/{$id}",
            $this->payload(['titulo' => '20% en tu primer servicio', 'valor' => 20])
        )->assertOk()->assertJsonPath('promo.titulo', '20% en tu primer servicio');

        $this->actingAs($this->owner)->deleteJson("/api/v1/provider/promos/{$id}")
            ->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, ProviderPromo::count());
    }

    public function test_sin_comercio_o_sin_permiso_no_gestiona(): void
    {
        // Invitado.
        $this->postJson('/api/v1/provider/promos', $this->payload())->assertStatus(401);

        // Cliente sin comercio.
        $this->actingAs(User::factory()->create())->postJson(
            '/api/v1/provider/promos',
            $this->payload()
        )->assertStatus(422);

        // Otro prestador (de Hogar) no toca promos ajenas.
        $prestador = \App\Models\TypeUser::firstOrCreate(['description' => 'Prestador']);
        $other = User::factory()->create(['type_user_id' => $prestador->id]);
        $otherProvider = Provider::create(['user_id' => $other->id, 'business_name' => 'Otro', 'is_active' => true]);
        $hogarGroup = Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        $hogarSub = SubGroup::firstOrCreate(['description' => 'Plomeros Test', 'group_id' => $hogarGroup->id]);
        $otherProvider->subgroups()->attach($hogarSub->id);
        $promo = $this->provider->promos()->create($this->payload());

        $this->actingAs($other)->putJson(
            "/api/v1/provider/promos/{$promo->id}",
            $this->payload(['titulo' => 'Hack'])
        )->assertStatus(403);

        $this->assertSame('10% en tu primer servicio', $promo->fresh()->titulo);
    }

    public function test_comercio_no_puede_gestionar_promos(): void
    {
        $comercioGroup = Group::firstOrCreate(['description' => 'Comercio & Gastronomía']);
        $comercioSub = SubGroup::firstOrCreate(['description' => 'Pizzerías Test', 'group_id' => $comercioGroup->id]);

        $prestadorType = \App\Models\TypeUser::firstOrCreate(['description' => 'Prestador']);
        $owner = User::factory()->create(['type_user_id' => $prestadorType->id]);
        $provider = Provider::create([
            'user_id' => $owner->id,
            'business_name' => 'Pizzería Test',
            'is_active' => true,
        ]);
        $provider->subgroups()->attach($comercioSub->id);

        $this->actingAs($owner)->postJson('/api/v1/provider/promos', $this->payload())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['provider']);

        $this->actingAs($owner)->getJson('/api/v1/provider/promos')
            ->assertStatus(422);

        $this->actingAs($owner, 'sanctum')->postJson('/api/mobile/v1/provider/promos', $this->payload())
            ->assertStatus(403);

        // El flag móvil lo excluye.
        $this->actingAs($owner, 'sanctum')->getJson('/api/mobile/v1/profile')
            ->assertOk()
            ->assertJsonPath('flags.can_manage_promos', false);

        $this->assertSame(0, ProviderPromo::count());
    }

    public function test_admin_puede_gestionar_en_comercio_y_flag_hogar_ok(): void
    {
        $type = \App\Models\TypeUser::firstOrCreate(['description' => 'Administrador']);
        $admin = User::factory()->create(['type_user_id' => $type->id]);
        $comercioGroup = Group::firstOrCreate(['description' => 'Comercio & Gastronomía']);
        $comercioSub = SubGroup::firstOrCreate(['description' => 'Pizzerías Admin', 'group_id' => $comercioGroup->id]);
        $provider = Provider::create(['user_id' => $admin->id, 'business_name' => 'Admin Comercio', 'is_active' => true]);
        $provider->subgroups()->attach($comercioSub->id);

        // Bypass de admin: crea aunque sea comercio.
        $this->actingAs($admin)->postJson('/api/v1/provider/promos', $this->payload())
            ->assertCreated();

        // Hogar: flag en true.
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/mobile/v1/profile')
            ->assertOk()
            ->assertJsonPath('flags.can_manage_promos', true);
    }

    public function test_validacion_y_normalizacion(): void
    {
        // Tipo inválido.
        $this->actingAs($this->owner)->postJson(
            '/api/v1/provider/promos',
            $this->payload(['tipo' => 'magia'])
        )->assertStatus(422)->assertJsonValidationErrors(['tipo']);

        // Hasta anterior al desde.
        $this->actingAs($this->owner)->postJson(
            '/api/v1/provider/promos',
            $this->payload(['vigente_desde' => '2026-12-31', 'vigente_hasta' => '2026-01-01'])
        )->assertStatus(422)->assertJsonValidationErrors(['vigente_hasta']);

        // % mayor a 100 se topa en 100.
        $response = $this->actingAs($this->owner)->postJson(
            '/api/v1/provider/promos',
            $this->payload(['valor' => 150])
        )->assertCreated();

        $this->assertEqualsWithDelta(100, (float) $response->json('promo.valor'), 0.01);

        // service_types vacío se guarda null (= todos).
        $response = $this->actingAs($this->owner)->postJson(
            '/api/v1/provider/promos',
            $this->payload(['service_types' => []])
        )->assertCreated();

        $this->assertNull($response->json('promo.service_types'));
    }

    public function test_vigencia_filtra_lo_que_se_exhibe(): void
    {
        $this->provider->promos()->create($this->payload()); // vigente
        $this->provider->promos()->create($this->payload([
            'titulo' => 'Vencida',
            'vigente_hasta' => now()->subDay()->toDateString(),
        ]));

        $vigentes = $this->provider->fresh()->promosVigentes();

        $this->assertCount(1, $vigentes);
        $this->assertSame('10% en tu primer servicio', $vigentes->first()->titulo);
    }

    public function test_etiqueta_legible(): void
    {
        $promo = new ProviderPromo(['titulo' => '', 'tipo' => 'percent', 'valor' => 10, 'aplica_a' => 'first_service']);

        $this->assertSame('10% de descuento en tu primer servicio', $promo->etiqueta());

        $promo->titulo = 'Promo invierno';
        $promo->aplica_a = 'all';

        $this->assertSame('Promo invierno', $promo->etiqueta());
    }

    public function test_browse_expone_promos_y_legacy_como_fallback(): void
    {
        $cliente = \App\Models\TypeUser::firstOrCreate(['description' => 'Cliente']);
        $customer = User::create([
            'name' => 'Cliente Uno',
            'email' => 'cliente1@example.com',
            'type_user_id' => $cliente->id,
            'password' => 'password',
        ]);
        $module = \App\Models\Module::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        $page = \App\Models\Page::firstOrCreate(
            ['description' => 'Solicitar Servicio'],
            ['url' => 'solicitar-servicio', 'module_id' => $module->id]
        );
        $customer->pages()->attach($page->id);

        $group = \App\Models\Group::firstOrCreate(['description' => 'Servicios del Hogar & Bienestar']);
        config(['catalog.service_group_id' => $group->id]);
        $sub = \App\Models\SubGroup::firstOrCreate(['description' => 'Plomeros', 'group_id' => $group->id]);
        $this->provider->subgroups()->attach($sub->id);

        // Con promo estructurada: viaja en promos y el legacy queda atrás.
        $this->provider->update(['promo' => '2x1 en empanadas']);
        $this->provider->promos()->create($this->payload());

        $res = $this->actingAs($customer)->getJson('/api/v1/service-providers?search=Plom')
            ->assertOk();

        $found = collect($res->json('data.providers'))->firstWhere('id', $this->provider->id);
        $this->assertNotNull($found);
        $this->assertCount(1, $found['promos']);
        $this->assertSame('10% en tu primer servicio', $found['promos'][0]['titulo']);
        $this->assertSame('2x1 en empanadas', $found['promo']);

        // Sin promos estructuradas: lista vacía y legacy intacto.
        \App\Models\ProviderPromo::query()->delete();

        $res = $this->actingAs($customer)->getJson('/api/v1/service-providers?search=Plom')
            ->assertOk();

        $found = collect($res->json('data.providers'))->firstWhere('id', $this->provider->id);
        $this->assertSame([], $found['promos']);
        $this->assertSame('2x1 en empanadas', $found['promo']);
    }

    public function test_movil_crud_con_sanctum(): void
    {
        $created = $this->actingAs($this->owner, 'sanctum')->postJson(
            '/api/mobile/v1/provider/promos',
            $this->payload()
        )->assertCreated()->assertJson(['success' => true]);

        $this->actingAs($this->owner, 'sanctum')->getJson('/api/mobile/v1/provider/promos')
            ->assertOk()
            ->assertJsonCount(1, 'promos');

        $this->actingAs($this->owner, 'sanctum')->deleteJson(
            '/api/mobile/v1/provider/promos/'.$created->json('promo.id')
        )->assertOk();

        $this->assertSame(0, ProviderPromo::count());
    }
}
