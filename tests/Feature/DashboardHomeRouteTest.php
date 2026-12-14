<?php

namespace Tests\Feature;

use App\Models\TypeUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El panel vive en la raiz del proyecto: la URL /dashboard queda solo como
 * redireccion de compatibilidad para accesos guardados.
 */
class DashboardHomeRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_panel_vive_en_la_raiz_para_usuarios_autenticados(): void
    {
        $response = $this->actingAs($this->makeClient())->get('/');

        $response->assertOk()
            ->assertSee('PideAca - Mi Panel')
            ->assertSee('id="profile-sidebar"', false);
    }

    public function test_la_raiz_muestra_la_landing_publica_para_visitantes(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('PideAca')
            ->assertDontSee('id="profile-sidebar"', false);
    }

    public function test_panel_muestra_boton_descarga_en_android(): void
    {
        // Regresión: el botón del NAV usaba $esAndroid antes de su
        // definición y rompía el panel con 500 (Undefined variable).
        $this->actingAs($this->makeClient())
            ->get('/', ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14)'])
            ->assertOk()
            ->assertSee('id="nav-apk-dl"', false);
    }

    public function test_panel_no_muestra_boton_descarga_en_escritorio(): void
    {
        $this->actingAs($this->makeClient())
            ->get('/', ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)'])
            ->assertOk()
            ->assertDontSee('id="nav-apk-dl"', false);
    }

    public function test_la_url_vieja_del_panel_redirige_a_la_raiz(): void
    {
        $this->get('/dashboard')
            ->assertStatus(302)
            ->assertRedirect('/');
    }

    public function test_la_url_vieja_redirige_a_la_raiz_tambien_con_sesion(): void
    {
        $user = $this->makeClient();

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertStatus(302)
            ->assertRedirect('/');

        // La query se conserva para no perder la seccion abierta.
        $this->actingAs($user)
            ->get('/dashboard?section=pedidos')
            ->assertStatus(302)
            ->assertRedirect('/?section=pedidos');
    }

    public function test_las_subrutas_directas_del_panel_viven_en_la_raiz(): void
    {
        // /repartidor y /ordenes-gestion entran al panel con su seccion abierta
        // desde la raiz del proyecto, sin el segmento /dashboard.
        $this->get('/repartidor')->assertRedirect();
        $this->get('/ordenes-gestion')->assertRedirect();
    }

    private function makeClient(): User
    {
        $type = TypeUser::firstOrCreate(['description' => 'Cliente']);

        return User::create([
            'name' => 'Cliente Raíz',
            'email' => 'cliente.raiz@example.com',
            'type_user_id' => $type->id,
            'password' => 'password',
        ]);
    }
}
