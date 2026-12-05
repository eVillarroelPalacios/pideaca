<?php

namespace Tests\Feature;

use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecondaryLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_secondary_inherits_principal_verification_on_web_create(): void
    {
        $admin = $this->makePrincipal(true);

        $response = $this->actingAs($admin)->postJson('/admin/users', [
            'name' => 'Asistente#01',
            'email' => $admin->email,
            'password' => 'clave-secundaria',
            'password_confirmation' => 'clave-secundaria',
        ]);

        $response->assertOk();
        $secondary = User::where('name', 'Asistente#01')->firstOrFail();
        $this->assertNotNull($secondary->email_verified_at);
        $this->assertSame(
            $admin->fresh()->email_verified_at->toIso8601String(),
            $secondary->email_verified_at->toIso8601String()
        );
    }

    public function test_secondary_of_unverified_principal_stays_unverified(): void
    {
        $principal = $this->makePrincipal(false);

        $this->actingAs($principal)->postJson('/admin/users', [
            'name' => 'Asistente#01',
            'email' => $principal->email,
            'password' => 'clave-secundaria',
            'password_confirmation' => 'clave-secundaria',
        ])->assertOk();

        $this->assertNull(User::where('name', 'Asistente#01')->firstOrFail()->email_verified_at);
    }

    public function test_direct_login_distinguishes_principal_and_secondary(): void
    {
        $admin = $this->makePrincipal(true, 'clave-principal');

        $secondary = User::create([
            'name' => 'Asistente#01',
            'email' => $admin->email,
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Soporte'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'clave-secundaria',
            'email_verified_at' => $admin->email_verified_at,
        ]);

        // Login como secundario con SU clave.
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'clave-secundaria'])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertAuthenticatedAs($secondary);

        // Login como principal con SU clave.
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'clave-principal'])
            ->assertOk()->assertJson(['success' => true]);
        $this->assertAuthenticatedAs($admin);
    }

    public function test_unverified_secondary_cannot_login_directly(): void
    {
        $admin = $this->makePrincipal(false, 'clave-principal');

        User::create([
            'name' => 'Asistente#01',
            'email' => $admin->email,
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Soporte'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => 'clave-secundaria',
        ]);

        $this->postJson('/login', ['email' => $admin->email, 'password' => 'clave-secundaria'])
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'ACCOUNT_INACTIVE']);
        $this->assertGuest();
    }

    private function makePrincipal(bool $verified, string $password = 'secret123'): User
    {
        return User::create([
            'name' => 'Principal',
            'email' => 'principal-'.uniqid().'@example.com',
            'type_user_id' => TypeUser::firstOrCreate(['description' => 'Admin'])->id,
            'user_status_id' => UserStatus::firstOrCreate(['status' => 'Activo'])->id,
            'password' => $password,
            'email_verified_at' => $verified ? now() : null,
        ]);
    }
}
