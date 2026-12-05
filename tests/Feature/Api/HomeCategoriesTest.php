<?php

namespace Tests\Feature\Api;

use App\Models\Group;
use App\Models\Module;
use App\Models\SubGroup;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_categories_requires_a_token(): void
    {
        $this->getJson('/api/mobile/v1/home-categories')->assertStatus(401);
    }

    public function test_returns_food_and_home_categories_without_page_permission(): void
    {
        $client = $this->makeClient();

        $mercado = Module::create(['description' => 'Mercado']);
        $hogar = Module::create(['description' => 'Hogar']);

        $comercio = Group::create(['description' => 'Comercio', 'module_id' => $mercado->id]);
        SubGroup::create(['description' => 'Pizzerías', 'group_id' => $comercio->id]);
        SubGroup::create(['description' => 'Rotiserías', 'group_id' => $comercio->id]);

        $hogarGroup = Group::create(['description' => 'Hogar', 'module_id' => $hogar->id]);
        SubGroup::create(['description' => 'Plomeros', 'group_id' => $hogarGroup->id]);
        SubGroup::create(['description' => 'Electricistas', 'group_id' => $hogarGroup->id]);

        // Sin módulo: no entra en ningún lado.
        $other = Group::create(['description' => 'Auxilio Vial']);
        SubGroup::create(['description' => 'Grúas', 'group_id' => $other->id]);

        // El cliente no tiene ninguna página asignada y aun así ve todo.
        $this->assertSame(0, $client->pages()->count());

        $this->actingAs($client, 'sanctum')
            ->getJson('/api/mobile/v1/home-categories')
            ->assertOk()
            ->assertJson([
                'success' => true,
                'data' => [
                    'food' => ['Pizzerías', 'Rotiserías'],
                    'home' => ['Plomeros', 'Electricistas'],
                ],
            ]);
    }

    private function makeClient(): User
    {
        $type = TypeUser::create(['description' => 'Cliente']);
        $status = UserStatus::create(['status' => 'Activo']);

        return User::create([
            'name' => 'Cliente Hub',
            'email' => 'hub@example.com',
            'type_user_id' => $type->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }
}
