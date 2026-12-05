<?php

namespace Tests\Feature;

use App\Models\ContactInquiry;
use App\Models\Module;
use App\Models\Page;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactSupportUserAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_assistant_sees_only_cases_of_assigned_users_including_future_ones(): void
    {
        $admin = $this->makeUser('Admin', 'admin@example.com');
        $assistant = $this->makeSecondary($admin, 'Ana Asistente');
        $this->makeSecondary($admin, 'Luis Asistente');
        $client = $this->makeUser('Cliente', 'cliente@example.com');
        $free = $this->makeUser('Cliente', 'libre@example.com');

        $client->update(['assigned_assistant_id' => $assistant->id]);

        $mine = ContactInquiry::create([
            'full_name' => 'Caso mío', 'email' => 'mio@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'user_id' => $client->id, 'role' => 'cliente',
        ]);
        ContactInquiry::create([
            'full_name' => 'Caso libre', 'email' => 'libre@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'user_id' => $free->id, 'role' => 'cliente',
        ]);
        ContactInquiry::create([
            'full_name' => 'Visitante', 'email' => 'vis@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'role' => 'visitante',
        ]);

        $this->actingAs($admin)->getJson('/contact-inquiries')->assertOk()->assertJsonCount(3);

        $response = $this->actingAs($assistant)->getJson('/contact-inquiries')->assertOk();
        $this->assertCount(1, $response->json());
        $this->assertSame($mine->id, $response->json()[0]['id']);

        $future = ContactInquiry::create([
            'full_name' => 'Caso futuro', 'email' => 'futuro@example.com',
            'inquiry_type' => 'reclamo', 'message' => 'Otro.',
            'status' => 'new', 'user_id' => $client->id, 'role' => 'cliente',
        ]);

        $again = $this->actingAs($assistant)->getJson('/contact-inquiries')->assertOk()->json();
        $this->assertCount(2, $again);
        $this->assertContains($future->id, array_column($again, 'id'));
    }

    public function test_assignees_lists_my_secondaries_with_the_page_regardless_of_type(): void
    {
        $admin = $this->makeUser('Admin', 'admin@example.com');
        $assistant = $this->makeSecondary($admin, 'Asistente#01');
        $adminTyped = $this->makeSecondary($admin, 'Asistente#02', type: 'Admin');
        $noPage = $this->makeSecondary($admin, 'Sin Página', withPage: false);
        $plain = $this->makeUser('Cliente', 'cliente@example.com');

        // Otro admin con su propio secundario: no se mezcla.
        $otherAdmin = $this->makeUser('Admin', 'otro@example.com');
        $foreign = $this->makeSecondary($otherAdmin, 'Ajeno');

        $list = $this->actingAs($admin)
            ->getJson('/contact-inquiries-assignees')
            ->assertOk()->assertJson(['success' => true])->json('data');
        $ids = array_column($list, 'id');

        $this->assertContains($assistant->id, $ids);
        $this->assertContains($adminTyped->id, $ids);
        $this->assertNotContains($noPage->id, $ids);
        $this->assertNotContains($plain->id, $ids);
        $this->assertNotContains($admin->id, $ids);
        $this->assertNotContains($foreign->id, $ids);
        $this->assertNotContains($otherAdmin->id, $ids);

        $this->actingAs($assistant)->getJson('/contact-inquiries-assignees')->assertForbidden();
    }

    public function test_support_users_lists_clients_with_type_status_and_assistant(): void
    {
        $admin = $this->makeUser('Admin', 'admin@example.com');
        $assistant = $this->makeSecondary($admin, 'Asistente#01');
        $client = $this->makeUser('Cliente', 'cliente@example.com');
        $client->update(['assigned_assistant_id' => $assistant->id]);

        $this->actingAs($assistant)->getJson('/contact-inquiries-users')->assertForbidden();

        $list = $this->actingAs($admin)
            ->getJson('/contact-inquiries-users')
            ->assertOk()->assertJson(['success' => true])->json('data');
        $byEmail = array_column($list, null, 'email');

        // Staff y admins afuera, cliente adentro con su asistente.
        $this->assertArrayNotHasKey('admin@example.com', $byEmail);
        $this->assertArrayNotHasKey('asistente#01@example.com', $byEmail);
        $this->assertArrayHasKey('cliente@example.com', $byEmail);
        $this->assertSame('Cliente', $byEmail['cliente@example.com']['type']);
        $this->assertSame('Activo', $byEmail['cliente@example.com']['status']);
        $this->assertSame($assistant->id, $byEmail['cliente@example.com']['assistant']['id']);
    }

    public function test_assign_modal_assigns_checked_and_releases_unchecked(): void
    {
        $admin = $this->makeUser('Admin', 'admin@example.com');
        $assistant = $this->makeSecondary($admin, 'Asistente#01');
        $a = $this->makeUser('Cliente', 'a@example.com');
        $b = $this->makeUser('Cliente', 'b@example.com');
        $c = $this->makeUser('Cliente', 'c@example.com');
        $b->update(['assigned_assistant_id' => $assistant->id]);

        $this->actingAs($assistant)
            ->postJson('/contact-inquiries-users/assign-modal', [
                'assignee_id' => $assistant->id, 'assign_ids' => [$a->id], 'unassign_ids' => [],
            ])
            ->assertForbidden();

        // Asistente ajeno a mi cuenta: 422.
        $otherAdmin = $this->makeUser('Admin', 'otro@example.com');
        $foreign = $this->makeSecondary($otherAdmin, 'Ajeno');
        $this->actingAs($admin)
            ->postJson('/contact-inquiries-users/assign-modal', [
                'assignee_id' => $foreign->id, 'assign_ids' => [$a->id], 'unassign_ids' => [],
            ])
            ->assertStatus(422);

        // Guardar: A entra, B sale.
        $this->actingAs($admin)
            ->postJson('/contact-inquiries-users/assign-modal', [
                'assignee_id' => $assistant->id,
                'assign_ids' => [$a->id, $c->id],
                'unassign_ids' => [$b->id],
            ])
            ->assertOk()
            ->assertJson(['success' => true, 'assigned' => 2, 'released' => 1]);

        $this->assertSame($assistant->id, $a->fresh()->assigned_assistant_id);
        $this->assertSame($assistant->id, $c->fresh()->assigned_assistant_id);
        $this->assertNull($b->fresh()->assigned_assistant_id);
    }

    public function test_assistant_manages_only_assigned_users_cases(): void {
        $admin = $this->makeUser('Admin', 'admin@example.com');
        $assistant = $this->makeSecondary($admin, 'Asistente#01');
        $client = $this->makeUser('Cliente', 'cliente@example.com');
        $stranger = $this->makeUser('Cliente', 'ajeno@example.com');
        $client->update(['assigned_assistant_id' => $assistant->id]);

        $mine = ContactInquiry::create([
            'full_name' => 'Mío', 'email' => 'mio@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'user_id' => $client->id, 'role' => 'cliente',
        ]);
        $theirs = ContactInquiry::create([
            'full_name' => 'Ajeno', 'email' => 'ajeno@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'user_id' => $stranger->id, 'role' => 'cliente',
        ]);

        $this->actingAs($assistant)->getJson("/contact-inquiries/{$mine->id}/replies")->assertOk();
        $this->actingAs($assistant)->getJson("/contact-inquiries/{$theirs->id}/replies")->assertNotFound();

        $this->actingAs($assistant)
            ->postJson("/contact-inquiries/{$mine->id}/replies", ['body' => 'Te ayudo.'])
            ->assertCreated();
        $this->actingAs($assistant)
            ->postJson("/contact-inquiries/{$theirs->id}/replies", ['body' => 'Te ayudo.'])
            ->assertForbidden();

        $this->actingAs($assistant)
            ->postJson("/contact-inquiries/{$mine->id}/status", ['status' => 'resolved'])
            ->assertOk();
        $this->actingAs($assistant)
            ->postJson("/contact-inquiries/{$theirs->id}/status", ['status' => 'resolved'])
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson("/contact-inquiries/{$theirs->id}/status", ['status' => 'resolved'])
            ->assertOk();
    }

    public function test_visitors_assigned_by_email_and_visible_to_assistant(): void
    {
        $admin = $this->makeUser('Admin', 'admin@example.com');
        $assistant = $this->makeSecondary($admin, 'Asistente#01');

        $mine = ContactInquiry::create([
            'full_name' => 'Yolanda', 'email' => 'yolanda@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'role' => 'visitante',
        ]);
        ContactInquiry::create([
            'full_name' => 'Pedro', 'email' => 'pedro@example.com',
            'inquiry_type' => 'reclamo', 'message' => 'Hola.',
            'status' => 'new', 'role' => 'visitante',
        ]);

        // Lista de visitantes con conteos, sin asistente.
        $list = $this->actingAs($admin)
            ->getJson('/contact-inquiries-visitors')
            ->assertOk()->assertJson(['success' => true])->json('data');
        $byEmail = array_column($list, null, 'email');
        $this->assertArrayHasKey('yolanda@example.com', $byEmail);
        $this->assertNull($byEmail['yolanda@example.com']['assistant']);
        $this->assertSame(1, $byEmail['yolanda@example.com']['cases']);

        $this->actingAs($assistant)->getJson('/contact-inquiries-visitors')->assertForbidden();

        // Asignar a otro asistente ajeno: 422.
        $otherAdmin = $this->makeUser('Admin', 'otro@example.com');
        $foreign = $this->makeSecondary($otherAdmin, 'Ajeno');
        $this->actingAs($admin)
            ->postJson('/contact-inquiries-visitors/assign-modal', [
                'assignee_id' => $foreign->id, 'assign_emails' => ['yolanda@example.com'], 'unassign_emails' => [],
            ])
            ->assertStatus(422);

        // Asignar y liberar.
        $this->actingAs($assistant)
            ->postJson('/contact-inquiries-visitors/assign-modal', [
                'assignee_id' => $assistant->id, 'assign_emails' => ['yolanda@example.com'], 'unassign_emails' => [],
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson('/contact-inquiries-visitors/assign-modal', [
                'assignee_id' => $assistant->id, 'assign_emails' => ['Yolanda@Example.com'], 'unassign_emails' => [],
            ])
            ->assertOk()->assertJson(['success' => true, 'assigned' => 1, 'released' => 0]);

        $this->assertDatabaseHas('visitor_assistant_assignments', [
            'email' => 'yolanda@example.com', 'assistant_id' => $assistant->id,
        ]);

        // El asistente ve solo el caso mapeado (con asistente incluido).
        $visible = $this->actingAs($assistant)->getJson('/contact-inquiries')->assertOk()->json();
        $this->assertCount(1, $visible);
        $this->assertSame($mine->id, $visible[0]['id']);
        $this->assertSame($assistant->id, $visible[0]['visitor_assistant']['id']);

        // Responder y cambiar estado en caso mapeado sí; en otro no.
        $this->actingAs($assistant)
            ->postJson("/contact-inquiries/{$mine->id}/replies", ['body' => 'Hola Yolanda.'])
            ->assertCreated();

        $other = ContactInquiry::where('email', 'pedro@example.com')->first();
        $this->actingAs($assistant)->getJson("/contact-inquiries/{$other->id}/replies")->assertNotFound();
        $this->actingAs($assistant)
            ->postJson("/contact-inquiries/{$other->id}/status", ['status' => 'resolved'])
            ->assertForbidden();

        // Liberar: vuelve a ser invisible.
        $this->actingAs($admin)
            ->postJson('/contact-inquiries-visitors/assign-modal', [
                'assignee_id' => $assistant->id, 'assign_emails' => [], 'unassign_emails' => ['yolanda@example.com'],
            ])
            ->assertOk()->assertJson(['released' => 1]);
        $this->actingAs($assistant)->getJson('/contact-inquiries')->assertOk()->assertJsonCount(0);
    }

    public function test_admin_type_secondary_sees_only_assigned_like_an_assistant(): void
    {
        $admin = $this->makeUser('Admin', 'admin@example.com');
        $secondary = $this->makeSecondary($admin, 'Asistente#01', type: 'Admin');
        $client = $this->makeUser('Cliente', 'cliente@example.com');
        $free = $this->makeUser('Cliente', 'libre@example.com');
        $client->update(['assigned_assistant_id' => $secondary->id]);

        $mine = ContactInquiry::create([
            'full_name' => 'Mío', 'email' => 'mio@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'user_id' => $client->id, 'role' => 'cliente',
        ]);
        ContactInquiry::create([
            'full_name' => 'Libre', 'email' => 'libre@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'user_id' => $free->id, 'role' => 'cliente',
        ]);

        // Sin poderes de admin en soporte aunque su tipo sea Admin.
        $this->actingAs($secondary)->getJson('/contact-inquiries-assignees')->assertForbidden();
        $this->actingAs($secondary)->getJson('/contact-inquiries-users')->assertForbidden();
        $this->actingAs($secondary)->getJson('/contact-inquiries-visitors')->assertForbidden();
        $this->actingAs($secondary)
            ->postJson('/contact-inquiries-users/assign-modal', [
                'assignee_id' => $secondary->id, 'assign_ids' => [], 'unassign_ids' => [],
            ])
            ->assertForbidden();

        // Bandeja recortada a lo asignado.
        $visible = $this->actingAs($secondary)->getJson('/contact-inquiries')->assertOk()->json();
        $this->assertCount(1, $visible);
        $this->assertSame($mine->id, $visible[0]['id']);

        // Gestiona lo suyo.
        $this->actingAs($secondary)
            ->postJson("/contact-inquiries/{$mine->id}/replies", ['body' => 'Te ayudo.'])
            ->assertCreated();
        $this->actingAs($secondary)
            ->postJson("/contact-inquiries/{$mine->id}/status", ['status' => 'resolved'])
            ->assertOk();

        // El principal sigue viendo todo.
        $this->actingAs($admin)->getJson('/contact-inquiries')->assertOk()->assertJsonCount(2);
    }

    public function test_non_assistant_with_page_sees_only_own_cases(): void
    {
        $admin = $this->makeUser('Admin', 'admin@example.com');
        $prestador = $this->makeUser('Prestador', 'prestador@example.com');

        $module = Module::firstOrCreate(['description' => 'Administrar']);
        $page = Page::firstOrCreate(
            ['url' => 'consultas-sugerencias'],
            ['description' => 'Consultas y Soporte', 'module_id' => $module->id]
        );
        $prestador->pages()->syncWithoutDetaching([$page->id]);

        // Cuenta propia con la página: no es asistente.
        $this->assertFalse($prestador->fresh()->isSupportAssistant());

        $mine = ContactInquiry::create([
            'full_name' => 'Mío', 'email' => 'mio@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'user_id' => $prestador->id, 'role' => 'prestador',
        ]);
        ContactInquiry::create([
            'full_name' => 'Otro', 'email' => 'otro@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'role' => 'cliente',
        ]);

        // Ve solo el suyo (como en Mis casos), no la bandeja recortada.
        $visible = $this->actingAs($prestador)->getJson('/contact-inquiries')->assertOk()->json();
        $this->assertCount(1, $visible);
        $this->assertSame($mine->id, $visible[0]['id']);

        // Y un secundario del admin con la página sí es asistente.
        $assistant = $this->makeSecondary($admin, 'Asistente#01');
        $this->assertTrue($assistant->isSupportAssistant());
    }

    private function makeUser(string $type, string $email): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $type.' '.$email,
            'email' => $email,
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }

    /**
     * Secundario de la cuenta del principal (mismo email), con o sin página.
     */
    private function makeSecondary(User $principal, string $name, bool $withPage = true, string $type = 'Soporte'): User
    {
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        $secondary = User::create([
            'name' => $name,
            'email' => $principal->email,
            'type_user_id' => TypeUser::firstOrCreate(['description' => $type])->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);

        if ($withPage) {
            $module = Module::firstOrCreate(['description' => 'Administrar']);
            $page = Page::firstOrCreate(
                ['url' => 'consultas-sugerencias'],
                ['description' => 'Consultas y Soporte', 'module_id' => $module->id]
            );
            $secondary->pages()->syncWithoutDetaching([$page->id]);
        }

        return $secondary->fresh();
    }
}
