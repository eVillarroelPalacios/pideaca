<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupStatus;
use App\Models\Module;
use App\Models\Provider;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicHomeTest extends TestCase
{
    use RefreshDatabase;

    private TypeUser $prestadorType;

    private UserStatus $userStatus;

    private Group $activeGroup;

    private Group $inactiveGroup;

    private SubGroup $activeSubGroup;

    private SubGroup $inactiveSubGroup;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prestadorType = TypeUser::create(['description' => 'Prestador']);
        $this->userStatus = UserStatus::firstOrCreate(['status' => 'Activo']);

        $this->activeGroup = Group::create([
            'description' => 'Grupo Activo Demo',
            'group_status_id' => GroupStatus::firstOrCreate(['description' => GroupStatus::STATUS_ACTIVE])->id,
        ]);

        $this->inactiveGroup = Group::create([
            'description' => 'Grupo Cerrado Demo',
            'group_status_id' => GroupStatus::firstOrCreate(['description' => GroupStatus::STATUS_INACTIVE])->id,
        ]);

        $this->activeSubGroup = SubGroup::create(['description' => 'Sub Grupo Activo', 'group_id' => $this->activeGroup->id]);
        $this->inactiveSubGroup = SubGroup::create(['description' => 'Sub Grupo Cerrado', 'group_id' => $this->inactiveGroup->id]);
    }

    private function createAdvertisedProvider(string $businessName, array $attributes = []): Provider
    {
        $user = User::create([
            'name' => $businessName,
            'email' => str()->slug($businessName).'@example.com',
            'type_user_id' => $this->prestadorType->id,
            'user_status_id' => $this->userStatus->id,
            'password' => 'password',
        ]);

        $provider = Provider::create(array_merge([
            'user_id' => $user->id,
            'business_name' => $businessName,
            'is_active' => true,
        ], $attributes));

        return $provider;
    }

    public function test_home_only_shows_active_groups_in_filters_and_service_structure(): void
    {
        $this->createAdvertisedProvider('Comercio Con Grupo Activo')
            ->subgroups()->attach($this->activeSubGroup->id);

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Estructura de Servicios')
            ->assertSee('Grupo Activo Demo')
            ->assertDontSee('Grupo Cerrado Demo');
    }

    public function test_home_hides_providers_that_only_belong_to_deactivated_groups(): void
    {
        $this->createAdvertisedProvider('Comercio Con Grupo Activo')
            ->subgroups()->attach($this->activeSubGroup->id);

        $this->createAdvertisedProvider('Comercio Solo Grupo Cerrado')
            ->subgroups()->attach($this->inactiveSubGroup->id);

        $this->createAdvertisedProvider('Comercio Con Categoria Cerrada', [
            'category_id' => $this->inactiveGroup->id,
        ]);

        $sinGrupos = $this->createAdvertisedProvider('Comercio Sin Grupos');

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Comercio Con Grupo Activo')
            ->assertSee($sinGrupos->business_name)
            ->assertDontSee('Comercio Solo Grupo Cerrado')
            ->assertDontSee('Comercio Con Categoria Cerrada');
    }

    public function test_home_keeps_a_deactivated_group_out_of_the_services_section(): void
    {
        $this->createAdvertisedProvider('Comercio Con Grupo Activo')
            ->subgroups()->attach($this->activeSubGroup->id);

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Estructura de Servicios')
            ->assertSee('Grupo Activo Demo')
            ->assertDontSee('Grupo Cerrado Demo');
    }

    public function test_home_keeps_providers_and_groups_without_status_visible(): void
    {
        $sinEstado = Group::create(['description' => 'Grupo Sin Estado']);
        $subGrupo = SubGroup::create(['description' => 'Sub Sin Estado', 'group_id' => $sinEstado->id]);

        $this->createAdvertisedProvider('Comercio Sin Estado De Grupo')
            ->subgroups()->attach($subGrupo->id);

        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Comercio Sin Estado De Grupo')
            ->assertSee('Grupo Sin Estado');
    }

    public function test_home_footer_shows_only_active_module_icons(): void
    {
        $module = Module::create(['description' => 'Mercado Demo', 'icon' => '<svg data-footer="mercado"></svg>']);
        $this->activeGroup->update(['module_id' => $module->id]);

        $inactiveModule = Module::create(['description' => 'Cerrado Demo', 'icon' => '<svg data-footer="cerrado"></svg>']);
        $this->inactiveGroup->update(['module_id' => $inactiveModule->id]);

        $html = $this->get('/')->assertOk()->getContent();
        $pos = strpos($html, '<footer');
        $this->assertNotFalse($pos);
        $footer = substr($html, $pos);

        $this->assertStringContainsString('data-footer="mercado"', $footer);
        $this->assertStringNotContainsString('data-footer="cerrado"', $footer);
        $this->assertSame(1, substr_count($footer, 'class="footer-group-icon"'));
    }

    public function test_home_muestra_comercios_sin_calificaciones_aun_y_oculta_calificaciones_bajas(): void
    {
        // Un rating 0.00 (sin calificaciones reales) no debe sacar al comercio
        // de la portada; la tarjeta lo muestra como "Sin calificaciones".
        $sinCalificaciones = $this->createAdvertisedProvider('Pizzería Sin Calificaciones', [
            'rating' => 0.00,
            'rating_count' => 0,
        ]);

        $bienCalificado = $this->createAdvertisedProvider('Pizzería Bien Calificada', [
            'rating' => 4.80,
            'rating_count' => 4,
        ]);

        $malCalificado = $this->createAdvertisedProvider('Pizzería Mal Calificada', [
            'rating' => 2.50,
            'rating_count' => 2,
        ]);

        $this->get('/')->assertOk()
            ->assertSee($sinCalificaciones->business_name)
            ->assertSee('Sin calificaciones')
            ->assertSee($bienCalificado->business_name)
            ->assertDontSee($malCalificado->business_name);
    }

    public function test_home_muestra_iniciales_en_circulo_cuando_no_hay_imagen_de_publicidad(): void
    {
        // Id alto para que no exista el archivo provider_<id>.<ext> y la tarjeta
        // quede sin imagen de publicidad.
        $user = User::create([
            'name' => 'Pizzeria Don Pepe',
            'email' => 'pizzeria.don.pepe@example.com',
            'type_user_id' => $this->prestadorType->id,
            'user_status_id' => $this->userStatus->id,
            'password' => 'password',
        ]);

        Provider::query()->insert([
            'id' => 9999,
            'user_id' => $user->id,
            'business_name' => 'Pizzería Don Pepe',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('>PD</div>', $html);
        $this->assertStringContainsString('ad-avatar', $html);
        $this->assertStringNotContainsString('images/publicidad/default.jpg', $html);
        $this->assertStringNotContainsString('provider_9999.', $html);
    }
}
