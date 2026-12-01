<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\Country;
use App\Models\Group;
use App\Models\Provider;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Buscador de prestadores del Hogar para "Suscribir prestador".
 * Solo Admin, solo Hogar, sin DNI/foto (no existen en la base).
 */
class AdminBillingProviderSearchTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $type, string $name, string $email): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $name,
            'email' => $email,
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    private function attachRubro(Provider $provider, string $group, string $sub): void
    {
        $g = Group::firstOrCreate(['description' => $group]);
        $s = SubGroup::firstOrCreate(['description' => $sub, 'group_id' => $g->id]);
        $provider->subgroups()->attach($s->id);
    }

    private function makeProvider(string $name, string $email, string $group, string $sub): Provider
    {
        $user = $this->makeUser('Prestador', $name, $email);
        $provider = Provider::create([
            'user_id' => $user->id,
            'business_name' => $name.' SRL',
            'is_active' => true,
        ]);
        $this->attachRubro($provider, $group, $sub);

        return $provider;
    }

    private function setCountry(User $user, string $iso): void
    {
        $country = Country::firstOrCreate(['iso_code' => $iso], ['name' => $iso === 'AR' ? 'Argentina' : 'España']);

        Address::create([
            'user_id' => $user->id,
            'country_id' => $country->id,
            'street' => 'Calle Test',
            'number' => '123',
            'is_primary' => true,
            'sort_order' => 0,
        ]);
    }

    public function test_rechaza_invitados_y_no_admin(): void
    {
        $this->getJson('/admin/billing/providers/search?q=carlos')
            ->assertStatus(403);

        $this->actingAs($this->makeUser('Cliente', 'Cli', 'cli@example.com'))
            ->getJson('/admin/billing/providers/search?q=carlos')
            ->assertStatus(403);
    }

    public function test_exige_minimo_dos_caracteres(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=c')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_solo_prestadores_del_hogar(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        $hogar = $this->makeProvider('Carlos Gómez', 'carlosgomez@example.com', 'Servicios del Hogar & Bienestar', 'Plomeros');
        $this->setCountry($hogar->user, 'AR');
        // Comercio: no debe aparecer.
        $this->makeProvider('Carlos Pizzas', 'carlospizzas@example.com', 'Comercio & Gastronomía', 'Pizzerías');
        // Cliente con nombre parecido: tampoco.
        $this->makeUser('Cliente', 'Carlos Cliente', 'carloscliente@example.com');

        $res = $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=carlos&country=AR')
            ->assertOk();

        $data = $res->json('data');
        $this->assertCount(1, $data);
        $this->assertSame('Carlos Gómez', $data[0]['name']);
        $this->assertSame('carlosgomez@example.com', $data[0]['email']);
        $this->assertSame('AR', $data[0]['country']);
        $this->assertArrayHasKey('id', $data[0]);
        $this->assertArrayHasKey('business_name', $data[0]);
    }

    public function test_filtra_por_pais_y_excluye_sin_direccion(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        $ar = $this->makeProvider('Pedro AR', 'pedroar@example.com', 'Servicios del Hogar & Bienestar', 'Plomeros');
        $this->setCountry($ar->user, 'AR');
        $es = $this->makeProvider('Pedro ES', 'pedroes@example.com', 'Servicios del Hogar & Bienestar', 'Plomeros');
        $this->setCountry($es->user, 'ES');
        // Sin direccion principal: no aparece en ningun pais.
        $this->makeProvider('Pedro SinDir', 'pedrosindir@example.com', 'Servicios del Hogar & Bienestar', 'Plomeros');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=pedro&country=AR')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Pedro AR');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=pedro&country=ES')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Pedro ES');
    }

    public function test_acepta_grupo_hogar_simple_y_excluye_comercio_mixto(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        // Grupo llamado solo "Hogar": tambien es Hogar.
        $hogarSimple = $this->makeProvider('Lucas Hogar', 'lucashogar@example.com', 'Hogar', 'Plomeros');
        $this->setCountry($hogarSimple->user, 'AR');

        // Con rubro de Comercio (aunque tenga otro): excluido.
        $mixto = $this->makeProvider('Mixto Comercio', 'mixto@example.com', 'Hogar', 'Plomeros');
        $comercioGroup = Group::firstOrCreate(['description' => 'Comercio & Gastronomía']);
        $comercioSub = SubGroup::firstOrCreate(['description' => 'Pizzerías X', 'group_id' => $comercioGroup->id]);
        $mixto->subgroups()->attach($comercioSub->id);
        $this->setCountry($mixto->user, 'AR');

        // Sin ningun rubro: excluido.
        $sinRubro = $this->makeUser('Prestador', 'Sin Rubro', 'sinrubro@example.com');
        Provider::create(['user_id' => $sinRubro->id, 'business_name' => 'Sin Rubro', 'is_active' => true]);
        $addr = new \App\Models\Address(['country_id' => Country::firstOrCreate(['iso_code' => 'AR'], ['name' => 'Argentina'])->id, 'street' => 'X', 'number' => '1', 'is_primary' => true, 'sort_order' => 0]);
        $sinRubro->addresses()->save($addr);

        $res = $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=&country=AR');

        // q vacio (< 2 chars) devuelve lista vacia por diseno.
        $res->assertOk()->assertJsonCount(0, 'data');

        $res = $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=lucas&country=AR')
            ->assertOk();

        $this->assertSame('Lucas Hogar', $res->json('data.0.name'));

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=mixto&country=AR')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=sinrubro&country=AR')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_pais_invalido_es_422(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=carlos&country=XX')
            ->assertStatus(422);
    }

    public function test_filtra_por_email_y_telefono(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        $user = $this->makeUser('Prestador', 'Roberto Tel', 'roberto@example.com');
        $user->update(['phone' => '1122334455']);
        $provider = Provider::create(['user_id' => $user->id, 'business_name' => 'Roberto', 'is_active' => true]);
        $this->attachRubro($provider, 'Servicios del Hogar & Bienestar', 'Gasistas');
        $this->setCountry($user, 'AR');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=roberto@example&country=AR')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=223344&country=AR')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_topea_ocho_resultados(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        for ($i = 0; $i < 10; $i++) {
            $p = $this->makeProvider("Tope $i", "tope$i@example.com", 'Servicios del Hogar & Bienestar', 'Plomeros');
            $this->setCountry($p->user, 'AR');
        }

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=tope&country=AR')
            ->assertOk()
            ->assertJsonCount(8, 'data');
    }
}
