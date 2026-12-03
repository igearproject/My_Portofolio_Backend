<?php

namespace Tests\Feature;

use App\Mail\MailToMe;
use App\Models\EmailList;
use App\Models\MessageList;
use Illuminate\Contracts\Encryption\DecryptException;
use App\Support\VerificationToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\ApiHelpers;
use Tests\TestCase;

class EmailListTest extends TestCase
{
    use RefreshDatabase, ApiHelpers;

    public function test_admin_can_list_email_list(): void
    {
        $admin = $this->createAdmin();
        EmailList::create(['name' => 'A', 'email' => 'a@example.test', 'token' => 'x', 'verified' => false]);
        EmailList::create(['name' => 'B', 'email' => 'b@example.test', 'token' => 'y', 'verified' => true]);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/email-list')
            ->assertOk()
            ->assertJsonPath('data.total', 2);
    }

    public function test_non_admin_cannot_access_email_list(): void
    {
        $user = $this->createUser();

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/email-list')
            ->assertStatus(403);
    }

    public function test_admin_can_show_one_email(): void
    {
        $admin = $this->createAdmin();
        $email = EmailList::create(['name' => 'A', 'email' => 'a@example.test', 'token' => 'x', 'verified' => false]);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/email-list/'.$email->id)
            ->assertOk()
            ->assertJsonPath('data.id', $email->id);

        $this->withHeaders($this->apiHeaders($admin))
            ->getJson('/api/email-list/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404);
    }

    public function test_admin_can_add_email_to_list(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->postJson('/api/email-list', [
                'name' => 'Gede',
                'email' => 'gede@example.test',
            ])
            ->assertOk()
            ->assertJson(['message' => 'Email baru berhasil ditambahkan']);

        $email = EmailList::where('email', 'gede@example.test')->firstOrFail();
        $this->assertFalse((bool) $email->verified);
        $this->assertSame(40, strlen($email->token));
    }

    public function test_add_email_validates_input_and_uniqueness(): void
    {
        $admin = $this->createAdmin();
        $headers = $this->apiHeaders($admin);

        $this->withHeaders($headers)->postJson('/api/email-list', [])
            ->assertStatus(400);

        $this->withHeaders($headers)->postJson('/api/email-list', [
            'name' => 'X',
            'email' => 'bukan-email',
        ])->assertStatus(400);

        EmailList::create(['name' => 'A', 'email' => 'a@example.test', 'token' => 'x']);

        $this->withHeaders($headers)->postJson('/api/email-list', [
            'name' => 'A2',
            'email' => 'a@example.test',
        ])->assertStatus(400);
    }

    public function test_admin_can_edit_email(): void
    {
        $admin = $this->createAdmin();
        $email = EmailList::create(['name' => 'Lama', 'email' => 'lama@example.test', 'token' => 'x']);

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/email-list/'.$email->id, [
                'name' => 'Baru',
                'email' => 'baru@example.test',
                'verified' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Baru');

        $email->refresh();
        $this->assertSame('Baru', $email->name);
        $this->assertSame('baru@example.test', $email->email);
        $this->assertTrue((bool) $email->verified);
    }

    public function test_edit_email_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->putJson('/api/email-list/00000000-0000-0000-0000-000000000000', [
                'name' => 'X',
                'email' => 'x@example.test',
            ])
            ->assertStatus(404);
    }

    public function test_admin_can_delete_email_and_its_messages(): void
    {
        $admin = $this->createAdmin();
        $email = EmailList::create(['name' => 'A', 'email' => 'a@example.test', 'token' => 'x']);
        $message = MessageList::create([
            'email_from_id' => $email->id,
            'email_to' => 'me@example.test',
            'subject' => 'Halo',
            'message' => 'Isi',
        ]);

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/email-list/'.$email->id)
            ->assertOk();

        $this->assertDatabaseMissing('email_list', ['id' => $email->id]);
        $this->assertDatabaseMissing('message_list', ['id' => $message->id]);
    }

    public function test_delete_email_returns_404_when_missing(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders($this->apiHeaders($admin))
            ->deleteJson('/api/email-list/00000000-0000-0000-0000-000000000000')
            ->assertStatus(404);
    }

    public function test_verification_success_verifies_email_and_sends_message(): void
    {
        Mail::fake();
        Crypt::shouldReceive('decryptString')->once()->andReturn('token-asli');

        $email = EmailList::create([
            'name' => 'Pengirim',
            'email' => 'pengirim@example.test',
            'token' => 'token-asli',
            'verified' => false,
        ]);
        $message = MessageList::create([
            'email_from_id' => $email->id,
            'email_to' => 'tujuan@example.test',
            'subject' => 'Halo',
            'message' => 'Isi pesan',
        ]);

        $this->postJson('/api/email-list/'.$email->id.'/token-terenkripsi/'.$message->id, [
            'name' => 'Pengirim Baru',
        ])->assertOk()->assertJson(['message' => 'Verifikasi email berhasil']);

        $email->refresh();
        $this->assertTrue((bool) $email->verified);
        $this->assertNotSame('token-asli', $email->token);
        $this->assertSame('Pengirim Baru', $email->name);

        Mail::assertQueued(MailToMe::class, function (MailToMe $mail) {
            return $mail->mailData['email'] === 'pengirim@example.test';
        });
    }

    public function test_verification_accepts_url_safe_token(): void
    {
        Mail::fake();

        $email = EmailList::create([
            'name' => 'Pengirim',
            'email' => 'pengirim@example.test',
            'token' => 'token-asli',
            'verified' => false,
        ]);
        $message = MessageList::create([
            'email_from_id' => $email->id,
            'email_to' => 'tujuan@example.test',
            'subject' => 'Halo',
            'message' => 'Isi pesan',
        ]);

        $encoded = VerificationToken::encode('token-asli');

        $this->assertStringStartsWith(VerificationToken::PREFIX, $encoded);
        $this->assertStringNotContainsString('/', $encoded);

        $this->postJson('/api/email-list/'.$email->id.'/'.$encoded.'/'.$message->id)
            ->assertOk()
            ->assertJson(['message' => 'Verifikasi email berhasil']);

        $email->refresh();
        $this->assertTrue((bool) $email->verified);
    }

    public function test_verification_rejects_malformed_url_safe_token(): void
    {
        $email = EmailList::create([
            'name' => 'Pengirim',
            'email' => 'pengirim@example.test',
            'token' => 'token-asli',
            'verified' => false,
        ]);

        $this->postJson('/api/email-list/'.$email->id.'/v2.bukan-base64/1')
            ->assertStatus(400)
            ->assertJson(['message' => 'Token verifikasi tidak valid']);

        $email->refresh();
        $this->assertFalse((bool) $email->verified);
    }

    public function test_verification_with_wrong_token_keeps_email_state(): void
    {
        Crypt::shouldReceive('decryptString')->once()->andReturn('token-salah');

        $email = EmailList::create([
            'name' => 'Pengirim',
            'email' => 'pengirim@example.test',
            'token' => 'token-asli',
            'verified' => true,
        ]);

        $this->postJson('/api/email-list/'.$email->id.'/token-salah/1')
            ->assertStatus(400)
            ->assertJson(['message' => 'Link verifikasi salah']);

        $email->refresh();
        $this->assertTrue((bool) $email->verified);
    }

    public function test_verification_with_invalid_encrypted_token_fails_gracefully(): void
    {
        Crypt::shouldReceive('decryptString')->once()->andThrow(new DecryptException('invalid payload'));

        $email = EmailList::create([
            'name' => 'Pengirim',
            'email' => 'pengirim@example.test',
            'token' => 'token-asli',
        ]);

        $response = $this->postJson('/api/email-list/'.$email->id.'/rusak/1')->assertStatus(400);

        $this->assertStringNotContainsString('invalid payload', $response->json('message'));
    }

    public function test_verification_returns_404_when_email_missing(): void
    {
        Crypt::shouldReceive('decryptString')->andReturn('apa-saja');

        $this->postJson('/api/email-list/00000000-0000-0000-0000-000000000000/token/1')
            ->assertStatus(404);
    }
}
