<?php

namespace Tests\Feature;

use App\Models\TypeUser;
use App\Models\Module;
use App\Models\Page;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientHomeTest extends TestCase
{
    use RefreshDatabase;

    public function test_cliente_ve_su_pantalla_de_inicio(): void
    {
        $client = $this->makeUser('Cliente');
        $client->pages()->sync($this->clientPages()->pluck('id')->all());

        $this->actingAs($client)->get('/')
            ->assertOk()
            ->assertSee('<section id="dash-inicio-cliente"', false)
            ->assertSee('Pedir comida', false)
            ->assertSee('Necesito un servicio', false)
            ->assertSee('Mis servicios', false)
            ->assertSee('viewBox="0 0 48 48"', false);
    }

    public function test_no_cliente_no_ve_la_pantalla_de_inicio(): void
    {
        $provider = $this->makeUser('Prestador');

        $this->actingAs($provider)->get('/')
            ->assertOk()
            ->assertDontSee('<section id="dash-inicio-cliente"', false);

        $admin = $this->makeUser('Admin');

        $this->actingAs($admin)->get('/')
            ->assertOk()
            ->assertDontSee('<section id="dash-inicio-cliente"', false);
    }

    private function makeUser(string $type): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $type . ' Inicio',
            'email' => strtolower($type) . '-inicio-' . uniqid() . '@example.com',
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function clientPages()
    {
        $module = Module::firstOrCreate(['description' => 'Pide acá']);

        foreach ([
            ['url' => 'comercios', 'description' => 'Comercios'],
            ['url' => 'solicitar-servicio', 'description' => 'Solicitudes'],
            ['url' => 'mis-pedidos', 'description' => 'Mis Pedidos'],
            ['url' => 'mis-servicios', 'description' => 'Mis Servicios'],
        ] as $row) {
            Page::firstOrCreate(['url' => $row['url']], ['description' => $row['description'], 'module_id' => $module->id]);
        }

        return Page::whereIn('url', ['comercios', 'solicitar-servicio', 'mis-pedidos', 'mis-servicios'])->get();
    }
}
