<?php

namespace Tests\Feature;

use App\Models\ContactInquiry;
use App\Models\TypeUser;
use App\Models\User;
use App\Models\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Ventana única en modo propio (web con sesión): Mis casos sin la página
 * de bandeja. La bandeja con `page:consultas-sugerencias` queda intacta.
 */
class ContactSupportMineTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_use_mine_endpoints(): void
    {
        $this->getJson('/contact-inquiries/mine')->assertStatus(401);
        $this->postJson('/contact-inquiries/mine', [])->assertStatus(401);
    }

    public function test_user_sees_only_own_cases_and_can_filter(): void
    {
        $client = $this->makeUser('Cliente');
        $other = $this->makeUser('Otro');

        ContactInquiry::create([
            'full_name' => 'Mia', 'email' => 'mia@example.com',
            'inquiry_type' => 'pedido', 'message' => 'Faltó una pizza.',
            'status' => 'new', 'user_id' => $client->id,
            'role' => 'cliente', 'priority' => 'urgent',
        ]);
        ContactInquiry::create([
            'full_name' => 'Ajena', 'email' => 'ajena@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Otra.',
            'status' => 'new', 'user_id' => $other->id, 'role' => 'cliente',
        ]);

        $response = $this->actingAs($client)
            ->getJson('/contact-inquiries/mine')
            ->assertOk();

        $this->assertCount(1, $response->json());
        $this->assertSame('Mia', $response->json('0.full_name'));

        // Filtro por estado sobre los propios.
        $this->actingAs($client)
            ->getJson('/contact-inquiries/mine?status=resolved')
            ->assertOk()
            ->assertJsonCount(0);
    }

    public function test_user_can_create_a_linked_case(): void
    {
        $client = $this->makeUser('Cliente');

        $this->actingAs($client)
            ->postJson('/contact-inquiries/mine', [
                'inquiry_type' => 'pagos',
                'message' => 'Me cobraron dos veces.',
                'priority' => 'urgent',
                'related_source' => 'commerce',
                'related_id' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('contact_inquiries', [
            'user_id' => $client->id,
            'role' => 'cliente',
            'inquiry_type' => 'pagos',
            'priority' => 'urgent',
            'related_source' => 'commerce',
            'related_id' => 3,
            'status' => 'new',
        ]);
    }

    public function test_owner_can_reply_in_thread_and_stranger_cannot(): void
    {
        $client = $this->makeUser('Cliente');
        $other = $this->makeUser('Otro');

        $inquiry = ContactInquiry::create([
            'full_name' => 'Mia', 'email' => 'mia@example.com',
            'inquiry_type' => 'pedido', 'message' => 'Faltó una pizza.',
            'status' => 'new', 'user_id' => $client->id, 'role' => 'cliente',
        ]);

        $this->actingAs($client)
            ->postJson("/contact-inquiries/mine/{$inquiry->id}/replies", [
                'body' => 'Adjunto el ticket.',
            ])
            ->assertCreated()
            ->assertJsonPath('success', true);

        // La primera respuesta mueve a en proceso.
        $this->assertSame('in_progress', $inquiry->fresh()->status);

        $this->actingAs($client)
            ->getJson("/contact-inquiries/mine/{$inquiry->id}/replies")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.body', 'Adjunto el ticket.');

        $this->actingAs($other)
            ->postJson("/contact-inquiries/mine/{$inquiry->id}/replies", [
                'body' => 'Yo no debería poder.',
            ])
            ->assertStatus(404);

        $this->actingAs($other)
            ->getJson("/contact-inquiries/mine/{$inquiry->id}/replies")
            ->assertStatus(404);
    }

    public function test_reply_reopens_a_resolved_case(): void
    {
        $client = $this->makeUser('Cliente');

        $inquiry = ContactInquiry::create([
            'full_name' => 'Mia', 'email' => 'mia@example.com',
            'inquiry_type' => 'pedido', 'message' => 'Faltó una pizza.',
            'status' => 'resolved', 'user_id' => $client->id, 'role' => 'cliente',
        ]);

        $this->actingAs($client)
            ->postJson("/contact-inquiries/mine/{$inquiry->id}/replies", [
                'body' => 'Sigue sin llegarme.',
            ])
            ->assertCreated();

        $this->assertSame('in_progress', $inquiry->fresh()->status);
    }

    public function test_admin_reply_emails_a_visitor_but_not_a_registered_user(): void
    {
        \Illuminate\Support\Facades\Mail::fake();

        $admin = $this->makeUser('Admin');
        $client = $this->makeUser('Cliente');

        $guest = ContactInquiry::create([
            'full_name' => 'Yolanda', 'email' => 'yolanda@example.com',
            'inquiry_type' => 'consulta', 'message' => 'Hola.',
            'status' => 'new', 'role' => 'visitante',
        ]);

        $owned = ContactInquiry::create([
            'full_name' => 'Mia', 'email' => 'mia@example.com',
            'inquiry_type' => 'pedido', 'message' => 'Faltó una pizza.',
            'status' => 'new', 'user_id' => $client->id, 'role' => 'cliente',
        ]);

        $this->actingAs($admin)
            ->postJson("/contact-inquiries/{$guest->id}/replies", ['body' => 'Hola Yolanda.'])
            ->assertCreated();

        $this->actingAs($admin)
            ->postJson("/contact-inquiries/{$owned->id}/replies", ['body' => 'Hola Mia.'])
            ->assertCreated();

        \Illuminate\Support\Facades\Mail::assertSent(
            \App\Mail\ContactInquiryReplyMail::class,
            function ($mail) {
                return $mail->hasTo('yolanda@example.com');
            }
        );
        \Illuminate\Support\Facades\Mail::assertNotSent(
            \App\Mail\ContactInquiryReplyMail::class,
            function ($mail) {
                return $mail->hasTo('mia@example.com');
            }
        );
    }

    private function makeUser(string $type): User
    {
        $typeUser = TypeUser::firstOrCreate(['description' => $type]);
        $status = UserStatus::firstOrCreate(['status' => 'Activo']);

        return User::create([
            'name' => $type.' Soporte',
            'email' => strtolower($type).'-'.uniqid().'@example.com',
            'type_user_id' => $typeUser->id,
            'user_status_id' => $status->id,
            'password' => 'secret123',
        ]);
    }
}
