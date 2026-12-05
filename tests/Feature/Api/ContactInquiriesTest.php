<?php

namespace Tests\Feature\Api;

use App\Models\ContactInquiry;
use App\Models\Module;
use App\Models\Page;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactInquiriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_requires_a_token(): void
    {
        $this->getJson('/api/mobile/v1/contact-inquiries')->assertStatus(401);
    }

    public function test_user_without_the_page_permission_sees_only_own_cases(): void
    {
        $client = $this->makeUser('Cliente');
        $other = $this->makeUser('Otro');

        $mine = $this->makeInquiry('Mia', 'new');
        $mine->update(['user_id' => $client->id, 'role' => 'cliente']);

        $theirs = $this->makeInquiry('Ajena', 'new');
        $theirs->update(['user_id' => $other->id, 'role' => 'cliente']);

        // Sin la página ya no es 403: cada usuario ve sus propios casos.
        $response = $this->actingAs($client, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 1);

        $this->assertSame('Mia', $response->json('data.0.full_name'));
    }

    public function test_admin_can_list_with_counts_and_status_filter(): void
    {
        // El Admin omite la validacion de paginas, igual que en la web.
        $admin = $this->makeUser('Admin');

        $this->makeInquiry('Ana', 'new');
        $this->makeInquiry('Beto', 'in_progress');
        $this->makeInquiry('Caro', 'resolved');

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('counts.all', 3)
            ->assertJsonPath('counts.new', 1)
            ->assertJsonPath('counts.in_progress', 1)
            ->assertJsonPath('counts.resolved', 1)
            ->assertJsonPath('filters.statuses', ['new', 'in_progress', 'resolved', 'closed']);

        $this->assertCount(3, $response->json('data'));

        $filtered = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries?status=new')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            // Los conteos siempre reflejan el total por estado, no el filtro.
            ->assertJsonPath('counts.all', 3);

        $this->assertSame('Ana', $filtered->json('data.0.full_name'));
        $this->assertSame('new', $filtered->json('data.0.status'));
    }

    public function test_an_assigned_user_without_admin_sees_only_own_cases(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->contactInquiriesPage()->id]);

        $guest = $this->makeInquiry('Ajena', 'new');
        $mine = $this->makeInquiry('Mia', 'new');
        $mine->update(['user_id' => $user->id]);

        // Con la página pero sin ser admin: ya no hay bandeja.
        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame('Mia', $response->json('data.0.full_name'));
    }

    public function test_only_admin_resolves_and_sees_stats(): void
    {
        $user = $this->makeUser('Cliente');
        $user->pages()->sync([$this->contactInquiriesPage()->id]);
        $inquiry = $this->makeInquiry('Ana', 'new');

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id.'/status', [
                'status' => 'resolved',
            ])
            ->assertStatus(403);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries/visits-stats')
            ->assertStatus(403);

        $this->assertSame('new', $inquiry->fresh()->status);
    }

    public function test_show_returns_the_inquiry_detail(): void
    {
        $admin = $this->makeUser('Admin');
        $inquiry = $this->makeInquiry('Ana', 'new', 'sugerencia', 'Me gustaria mas cobertura.');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id)
            ->assertOk()
            ->assertJsonPath('data.contact_inquiry.full_name', 'Ana')
            ->assertJsonPath('data.contact_inquiry.email', 'ana@example.com')
            ->assertJsonPath('data.contact_inquiry.inquiry_type', 'sugerencia')
            ->assertJsonPath('data.contact_inquiry.message', 'Me gustaria mas cobertura.')
            ->assertJsonPath('data.contact_inquiry.status', 'new')
            ->assertJsonPath('data.statuses', ['new', 'in_progress', 'resolved', 'closed']);
    }

    public function test_update_status_changes_the_record(): void
    {
        $admin = $this->makeUser('Admin');
        $inquiry = $this->makeInquiry('Ana', 'new');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id.'/status', [
                'status' => 'resolved',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Estado actualizado correctamente.')
            ->assertJsonPath('contact_inquiry.status', 'resolved');

        $this->assertSame('resolved', $inquiry->fresh()->status);
    }

    public function test_update_status_rejects_an_invalid_value(): void
    {
        $admin = $this->makeUser('Admin');
        $inquiry = $this->makeInquiry('Ana', 'new');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id.'/status', [
                'status' => 'archived',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('status');

        $this->assertSame('new', $inquiry->fresh()->status);
    }

    public function test_user_can_create_a_case_linked_to_themselves(): void
    {
        $client = $this->makeUser('Cliente');

        $response = $this->actingAs($client, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries', [
                'inquiry_type' => 'pedido',
                'message' => 'Mi pedido llegó incompleto.',
                'priority' => 'urgent',
                'related_source' => 'commerce',
                'related_id' => 7,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('contact_inquiries', [
            'user_id' => $client->id,
            'role' => 'cliente',
            'inquiry_type' => 'pedido',
            'priority' => 'urgent',
            'related_source' => 'commerce',
            'related_id' => 7,
            'status' => 'new',
        ]);
        $this->assertSame($client->name, $response->json('contact_inquiry.full_name'));
        $this->assertSame($client->email, $response->json('contact_inquiry.email'));
    }

    public function test_store_rejects_a_guest_and_an_invalid_category(): void
    {
        $this->postJson('/api/mobile/v1/contact-inquiries', [
            'inquiry_type' => 'pedido',
            'message' => 'Hola.',
        ])->assertStatus(401);

        $client = $this->makeUser('Cliente');

        $this->actingAs($client, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries', [
                'inquiry_type' => 'inexistente',
                'message' => 'Hola.',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('inquiry_type');
    }

    public function test_owner_can_read_own_case_but_not_others(): void
    {
        $client = $this->makeUser('Cliente');
        $other = $this->makeUser('Otro');

        $mine = $this->makeInquiry('Mia', 'new');
        $mine->update(['user_id' => $client->id]);

        $theirs = $this->makeInquiry('Ajena', 'new');
        $theirs->update(['user_id' => $other->id]);

        $this->actingAs($client, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries/'.$mine->id)
            ->assertOk()
            ->assertJsonPath('data.contact_inquiry.full_name', 'Mia');

        $this->actingAs($client, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries/'.$theirs->id)
            ->assertStatus(404);
    }

    public function test_owner_and_admin_can_reply_and_owner_gets_notified(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'exp.host/*' => \Illuminate\Support\Facades\Http::response(['data' => [['status' => 'ok']]], 200),
        ]);

        $admin = $this->makeUser('Admin');
        $client = $this->makeUser('Cliente');
        $client->pushTokens()->create(['token' => 'ExponentPushToken[cli]', 'platform' => 'android']);

        $inquiry = $this->makeInquiry('Mia', 'new');
        $inquiry->update(['user_id' => $client->id]);

        // El autor responde en su propio caso.
        $this->actingAs($client, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id.'/replies', [
                'body' => 'Agrego una foto del problema.',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        // La primera respuesta mueve el caso a en proceso.
        $this->assertSame('in_progress', $inquiry->fresh()->status);

        // El admin responde y el autor queda notificado.
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id.'/replies', [
                'body' => 'Lo estamos revisando.',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('contact_inquiry_replies', [
            'contact_inquiry_id' => $inquiry->id,
            'body' => 'Lo estamos revisando.',
        ]);
        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $client->id,
            'type' => 'support_reply',
        ]);

        // Un tercero no puede responder.
        $other = $this->makeUser('Tercero');

        $this->actingAs($other, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id.'/replies', [
                'body' => 'Yo no debería poder.',
            ])
            ->assertStatus(403);
    }

    public function test_reply_reopens_a_closed_case(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'exp.host/*' => \Illuminate\Support\Facades\Http::response(['data' => [['status' => 'ok']]], 200),
        ]);

        $client = $this->makeUser('Cliente');

        $inquiry = $this->makeInquiry('Mia', 'closed');
        $inquiry->update(['user_id' => $client->id]);

        $this->actingAs($client, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id.'/replies', [
                'body' => 'Sigue sin funcionar.',
            ])
            ->assertCreated();

        $this->assertSame('in_progress', $inquiry->fresh()->status);
    }

    public function test_closed_status_is_supported_and_notifies_on_resolve(): void
    {
        \Illuminate\Support\Facades\Http::fake([
            'exp.host/*' => \Illuminate\Support\Facades\Http::response(['data' => [['status' => 'ok']]], 200),
        ]);

        $admin = $this->makeUser('Admin');
        $client = $this->makeUser('Cliente');
        $client->pushTokens()->create(['token' => 'ExponentPushToken[cli]', 'platform' => 'android']);

        $inquiry = $this->makeInquiry('Mia', 'new');
        $inquiry->update(['user_id' => $client->id]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$inquiry->id.'/status', [
                'status' => 'closed',
            ])
            ->assertOk()
            ->assertJsonPath('contact_inquiry.status', 'closed');

        $this->assertDatabaseHas('user_notifications', [
            'user_id' => $client->id,
            'type' => 'support_resolved',
        ]);
    }

    private function makeUser(string $type, ?string $email = null): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);
        $email = $email ?? strtolower($type).'-'.uniqid().'@example.com';

        return User::create([
            'name' => $type.' Contactos',
            'email' => $email,
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    public function test_assistant_sees_assigned_users_and_mapped_visitors(): void
    {
        $admin = $this->makeUser('Admin', 'admin-'.uniqid().'@example.com');
        $assistant = $this->makeSecondary($admin, 'Asistente#01');
        $client = $this->makeUser('Cliente', 'cliente-'.uniqid().'@example.com');
        $free = $this->makeUser('Cliente', 'libre-'.uniqid().'@example.com');
        $client->update(['assigned_assistant_id' => $assistant->id]);

        $mine = $this->makeInquiry('Mia', 'new');
        $mine->update(['user_id' => $client->id, 'role' => 'cliente']);
        $theirs = $this->makeInquiry('Ajena', 'new');
        $theirs->update(['user_id' => $free->id, 'role' => 'cliente']);
        $visitor = $this->makeInquiry('Yolanda', 'new');
        $visitor->update(['email' => 'yolanda@example.com', 'role' => 'visitante']);
        \App\Models\VisitorAssistantAssignment::create([
            'email' => 'yolanda@example.com',
            'assistant_id' => $assistant->id,
        ]);

        $response = $this->actingAs($assistant, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('filters.is_assistant', true);

        $names = array_column($response->json('data'), 'full_name');
        $this->assertContains('Mia', $names);
        $this->assertContains('Yolanda', $names);
        $this->assertNotContains('Ajena', $names);

        $byName = array_column($response->json('data'), null, 'full_name');
        $this->assertSame($assistant->id, $byName['Mia']['assignee']['id']);
        $this->assertSame($assistant->id, $byName['Yolanda']['assignee']['id']);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);
    }

    public function test_admin_type_secondary_is_not_privileged_on_mobile(): void
    {
        $admin = $this->makeUser('Admin', 'admin-'.uniqid().'@example.com');
        $assistant = $this->makeSecondary($admin, 'Asistente#01', 'Admin');
        $client = $this->makeUser('Cliente', 'cliente-'.uniqid().'@example.com');

        $this->assertFalse($assistant->isAdminPrincipal());
        $this->assertTrue($assistant->fresh()->isSupportAssistant());

        $mine = $this->makeInquiry('Mia', 'new');
        $mine->update(['user_id' => $client->id, 'role' => 'cliente']);
        $other = $this->makeInquiry('Otra', 'new');

        $client->update(['assigned_assistant_id' => $assistant->id]);
        $visible = $this->actingAs($assistant, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries')
            ->assertOk()
            ->json('data');
        $this->assertCount(1, $visible);
        $this->assertSame($mine->id, $visible[0]['id']);

        $this->actingAs($assistant, 'sanctum')
            ->getJson('/api/mobile/v1/contact-inquiries/visits-stats')
            ->assertStatus(403);
        $this->actingAs($assistant, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$other->id.'/status', ['status' => 'resolved'])
            ->assertStatus(403);

        $this->actingAs($assistant, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$mine->id.'/replies', ['body' => 'Te ayudo.'])
            ->assertCreated();
        $this->actingAs($assistant, 'sanctum')
            ->postJson('/api/mobile/v1/contact-inquiries/'.$mine->id.'/status', ['status' => 'resolved'])
            ->assertOk();
    }

    private function makeSecondary(User $principal, string $name, string $type = 'Soporte'): User
    {
        $secondary = $this->makeUser($type, $principal->email);
        $secondary->update(['name' => $name]);
        $secondary->pages()->syncWithoutDetaching([$this->contactInquiriesPage()->id]);

        return $secondary->fresh();
    }

    private function contactInquiriesPage(): Page
    {
        $module = Module::firstOrCreate(['description' => 'Administrar']);

        return Page::firstOrCreate(
            ['url' => 'consultas-sugerencias'],
            ['description' => 'Consultas y sugerencias', 'module_id' => $module->id],
        );
    }

    private function makeInquiry(
        string $name,
        string $status,
        string $type = 'consulta',
        string $message = 'Mensaje de prueba.',
    ): ContactInquiry {
        return ContactInquiry::create([
            'full_name' => $name,
            'email' => strtolower($name).'@example.com',
            'inquiry_type' => $type,
            'message' => $message,
            'status' => $status,
        ]);
    }
}
