<?php

namespace Tests\Feature;

use App\Mail\EmailVerification;
use App\Models\EmailList;
use App\Models\MessageList;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\ApiHelpers;
use Tests\TestCase;

class MessageListTest extends TestCase
{
    use RefreshDatabase, ApiHelpers;

    private function ownerEmail(): string
    {
        return config('portfolio.contact_email');
    }

    private function createEmail(array $attributes = []): EmailList
    {
        return EmailList::create(array_merge([
            'name' => 'Pengirim',
            'email' => 'pengirim@example.test',
            'token' => 'token-'.uniqid(),
            'verified' => false,
        ], $attributes));
    }

    private function createMessage(EmailList $email, array $attributes = []): MessageList
    {
        return MessageList::create(array_merge([
            'email_from_id' => $email->id,
            'email_to' => $this->ownerEmail(),
            'subject' => 'Halo',
            'message' => 'Isi pesan',
        ], $attributes));
    }

    public function test_admin_can_list_messages(): void
    {
        $admin = $this->createAdmin();
        $email = $this->createEmail();
        $this->createMessage($email, ['subject' => 'Satu']);
        $this->createMessage($email, ['subject' => 'Dua']);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/message-list')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonCount(2, 'data.data');
    }

    public function test_non_admin_cannot_list_messages(): void
    {
        $user = $this->createUser();

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/message-list')
            ->assertStatus(403);
    }

    public function test_admin_can_show_one_message(): void
    {
        $admin = $this->createAdmin();
        $email = $this->createEmail();
        $message = $this->createMessage($email);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/message-list/'.$message->id)
            ->assertOk()
            ->assertJsonPath('data.id', $message->id);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/message-list/999999')
            ->assertStatus(404);
    }

    public function test_public_can_send_message_and_receives_verification_email(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/message-list', [
            'name' => 'Pengunjung',
            'email' => 'pengunjung@example.test',
            'email_to' => $this->ownerEmail(),
            'subject' => 'Halo pemilik',
            'message' => 'Saya ingin bertanya.',
        ]);

        $response->assertOk()->assertJson(['message' => 'Pesan baru berhasil ditambahkan']);

        $email = EmailList::where('email', 'pengunjung@example.test')->firstOrFail();
        $this->assertFalse((bool) $email->verified);

        $this->assertDatabaseHas('message_list', [
            'email_from_id' => $email->id,
            'email_to' => $this->ownerEmail(),
            'subject' => 'Halo pemilik',
        ]);

        Mail::assertQueued(EmailVerification::class, function (EmailVerification $mail) {
            $url = $mail->mailData['verificationUrl'] ?? '';

            return $mail->hasTo('pengunjung@example.test')
                && str_starts_with($url, rtrim(config('portfolio.frontend_url'), '/').'/verification/')
                && ! str_contains($url, 'verification-message')
                && ! str_contains($mail->mailData['token'], '/');
        });
    }

    public function test_verification_email_uses_frontend_verification_link(): void
    {
        $frontend = rtrim(config('portfolio.frontend_url'), '/');
        $mail = new EmailVerification([
            'id' => 'email-id',
            'token' => 'v2.token-aman',
            'verificationUrl' => $frontend.'/verification/email-id/v2.token-aman/1?name=Test',
            'name' => 'Test',
            'subject' => 'Halo',
            'message' => 'Isi',
            'messageId' => 1,
        ]);

        $html = $mail->render();

        $this->assertStringContainsString($frontend.'/verification/email-id/v2.token-aman/1', $html);
        $this->assertStringNotContainsString('verification-message', $html);
    }

    public function test_sending_message_reuses_existing_email_record(): void
    {
        Mail::fake();
        $existing = $this->createEmail(['email' => 'pengunjung@example.test']);

        $this->postJson('/api/message-list', [
            'name' => 'Nama Baru',
            'email' => 'pengunjung@example.test',
            'email_to' => $this->ownerEmail(),
            'subject' => 'Kedua',
            'message' => 'Pesan kedua',
        ])->assertOk();

        $this->assertSame(1, EmailList::where('email', 'pengunjung@example.test')->count());
        $this->assertDatabaseHas('message_list', [
            'email_from_id' => $existing->id,
            'subject' => 'Kedua',
        ]);
    }

    public function test_send_message_validates_input(): void
    {
        $headers = ['Accept' => 'application/json'];

        $this->postJson('/api/message-list', [], $headers)->assertStatus(400);

        $this->postJson('/api/message-list', [
            'name' => 'X',
            'email' => 'bukan-email',
            'email_to' => $this->ownerEmail(),
            'subject' => 'Halo',
            'message' => 'Isi',
        ], $headers)->assertStatus(400);

        $this->postJson('/api/message-list', [
            'name' => 'X',
            'email' => 'x@example.test',
            'email_to' => $this->ownerEmail(),
            'subject' => 'Halo',
            'message' => str_repeat('a', 1001),
        ], $headers)->assertStatus(400);
    }

    public function test_admin_can_edit_message(): void
    {
        $admin = $this->createAdmin();
        $email = $this->createEmail();
        $message = $this->createMessage($email);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/message-list/'.$message->id, [
                'subject' => 'Subjek Baru',
                'message' => 'Isi baru',
            ])
            ->assertOk()
            ->assertJsonPath('data.subject', 'Subjek Baru');

        $this->assertDatabaseHas('message_list', [
            'id' => $message->id,
            'subject' => 'Subjek Baru',
            'message' => 'Isi baru',
        ]);
    }

    public function test_admin_can_change_message_sender_email(): void
    {
        $admin = $this->createAdmin();
        $email = $this->createEmail();
        $otherEmail = $this->createEmail(['email' => 'lain@example.test']);
        $message = $this->createMessage($email);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/message-list/'.$message->id, [
                'email_from_id' => $otherEmail->id,
            ])
            ->assertOk();

        $message->refresh();
        $this->assertSame($otherEmail->id, $message->email_from_id);
    }

    public function test_edit_message_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/message-list/999999', ['subject' => 'X'])
            ->assertStatus(404);
    }

    public function test_admin_can_delete_message(): void
    {
        $admin = $this->createAdmin();
        $email = $this->createEmail();
        $message = $this->createMessage($email);

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/message-list/'.$message->id)
            ->assertOk();

        $this->assertDatabaseMissing('message_list', ['id' => $message->id]);
    }

    public function test_delete_message_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/message-list/999999')
            ->assertStatus(404);
    }

    public function test_message_rejects_recipients_other_than_the_owner(): void
    {
        Mail::fake();

        $this->postJson('/api/message-list', [
            'name' => 'Pengunjung',
            'email' => 'pengunjung@example.test',
            'email_to' => 'korban@example.test',
            'subject' => 'Spam',
            'message' => 'Isi',
        ])->assertStatus(400);

        $this->assertDatabaseCount('message_list', 0);
        Mail::assertNothingQueued();
    }

    public function test_registration_rate_limit_does_not_block_public_message(): void
    {
        Mail::fake();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/register', [
                'name' => 'User '.$i,
                'email' => 'user'.$i.'@example.test',
                'password' => 'secret123',
                'confirm_password' => 'secret123',
            ])->assertOk();
        }

        $this->postJson('/api/auth/register', [
            'name' => 'User 6',
            'email' => 'user6@example.test',
            'password' => 'secret123',
            'confirm_password' => 'secret123',
        ])->assertStatus(429);

        $this->postJson('/api/message-list', [
            'name' => 'Pengunjung',
            'email' => 'pengunjung@example.test',
            'email_to' => $this->ownerEmail(),
            'subject' => 'Halo',
            'message' => 'Isi pesan',
        ])->assertOk();
    }

    public function test_message_endpoint_is_rate_limited(): void
    {
        Mail::fake();

        $payload = [
            'name' => 'Pengunjung',
            'email' => 'pengunjung@example.test',
            'email_to' => $this->ownerEmail(),
            'subject' => 'Halo',
            'message' => 'Isi pesan',
        ];

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/message-list', $payload)->assertOk();
        }

        $this->postJson('/api/message-list', $payload)->assertStatus(429);
    }
}
