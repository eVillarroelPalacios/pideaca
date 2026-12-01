<?php

namespace Tests\Feature;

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

        $this->makeProvider('Carlos Gómez', 'carlosgomez@example.com', 'Servicios del Hogar & Bienestar', 'Plomeros');
        // Comercio: no debe aparecer.
        $this->makeProvider('Carlos Pizzas', 'carlospizzas@example.com', 'Comercio & Gastronomía', 'Pizzerías');
        // Cliente con nombre parecido: tampoco.
        $this->makeUser('Cliente', 'Carlos Cliente', 'carloscliente@example.com');

        $res = $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=carlos')
            ->assertOk();

        $data = $res->json('data');
        $this->assertCount(1, $data);
        $this->assertSame('Carlos Gómez', $data[0]['name']);
        $this->assertSame('carlosgomez@example.com', $data[0]['email']);
        $this->assertArrayHasKey('id', $data[0]);
        $this->assertArrayHasKey('business_name', $data[0]);
    }

    public function test_filtra_por_email_y_telefono(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        $user = $this->makeUser('Prestador', 'Roberto Tel', 'roberto@example.com');
        $user->update(['phone' => '1122334455']);
        $provider = Provider::create(['user_id' => $user->id, 'business_name' => 'Roberto', 'is_active' => true]);
        $this->attachRubro($provider, 'Servicios del Hogar & Bienestar', 'Gasistas');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=roberto@example')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=223344')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_topea_ocho_resultados(): void
    {
        $admin = $this->makeUser('Admin', 'Adm', 'adm@example.com');

        for ($i = 0; $i < 10; $i++) {
            $this->makeProvider("Tope $i", "tope$i@example.com", 'Servicios del Hogar & Bienestar', 'Plomeros');
        }

        $this->actingAs($admin)->getJson('/admin/billing/providers/search?q=tope')
            ->assertOk()
            ->assertJsonCount(8, 'data');
    }
}
