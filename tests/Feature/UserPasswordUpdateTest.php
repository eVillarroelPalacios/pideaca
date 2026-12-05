<?php

namespace Tests\Feature;

use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserPasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_only_update_works_and_touches_nothing_else(): void
    {
        $admin = $this->makeAdmin();
        $target = User::create([
            'name' => 'Pizzería Don Pepe',
            'email' => 'donpepe-'.uniqid().'@example.com',
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Comercio'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'vieja-clave',
        ]);

        $this->actingAs($admin)
            ->putJson('/admin/users/'.$target->id, ['password' => 'nueva-clave-123'])
            ->assertOk()
            ->assertJson(['success' => true]);

        $fresh = $target->fresh();
        $this->assertTrue(Hash::check('nueva-clave-123', $fresh->password));
        $this->assertSame('Pizzería Don Pepe', $fresh->name);
        $this->assertSame($target->email, $fresh->email);
        $this->assertSame($target->user_status_id, $fresh->user_status_id);
        $this->assertSame($target->type_user_id, $fresh->type_user_id);
    }

    public function test_full_update_still_validates_email(): void
    {
        $admin = $this->makeAdmin();
        $target = User::create([
            'name' => 'Objetivo',
            'email' => 'objetivo-'.uniqid().'@example.com',
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Cliente'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'secret123',
        ]);

        // Edición completa válida sigue funcionando.
        $this->actingAs($admin)
            ->putJson('/admin/users/'.$target->id, [
                'name' => 'Objetivo Editado',
                'email' => $target->email,
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        // Email inválido cuando se envía sigue siendo 422.
        $this->actingAs($admin)
            ->putJson('/admin/users/'.$target->id, ['email' => 'no-es-un-email'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'Admin',
            'email' => 'admin-'.uniqid().'@example.com',
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Admin'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'secret123',
        ]);
    }
}
