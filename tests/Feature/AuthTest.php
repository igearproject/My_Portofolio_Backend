<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ApiHelpers;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase, ApiHelpers;

    public function test_user_can_register(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Gede Arya',
            'email' => 'gede@example.test',
            'password' => 'secret123',
            'confirm_password' => 'secret123',
        ]);

        $response->assertOk()->assertJson(['message' => 'Register success']);

        $user = User::where('email', 'gede@example.test')->firstOrFail();
        $this->assertSame('Gede Arya', $user->name);
        $this->assertTrue(Hash::check('secret123', $user->password));
    }

    public function test_register_requires_all_fields(): void
    {
        $this->postJson('/api/auth/register', [])
            ->assertStatus(400)
            ->assertJsonStructure(['message']);
    }

    public function test_register_rejects_password_mismatch(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Gede',
            'email' => 'gede@example.test',
            'password' => 'secret123',
            'confirm_password' => 'different',
        ])->assertStatus(400);
    }

    public function test_register_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'gede@example.test']);

        $this->postJson('/api/auth/register', [
            'name' => 'Gede',
            'email' => 'gede@example.test',
            'password' => 'secret123',
            'confirm_password' => 'secret123',
        ])->assertStatus(400);
    }

    public function test_user_can_login_and_receive_token(): void
    {
        User::factory()->create([
            'email' => 'gede@example.test',
            'password' => Hash::make('secret123'),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'gede@example.test',
            'password' => 'secret123',
        ]);

        $response->assertOk()
            ->assertJson(['message' => 'Login success'])
            ->assertJsonStructure(['token'])
            ->assertCookie('token-jwt');

        $this->assertNotEmpty($response->json('token'));
    }

    public function test_login_fails_with_wrong_password(): void
    {
        User::factory()->create([
            'email' => 'gede@example.test',
            'password' => Hash::make('secret123'),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'gede@example.test',
            'password' => 'password-salah',
        ])->assertStatus(401)->assertJson(['message' => 'Email atau password salah']);
    }

    public function test_login_requires_valid_input(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'bukan-email', 'password' => '123'])
            ->assertStatus(400);
    }

    public function test_authenticated_user_can_get_their_profile(): void
    {
        $user = $this->createUser();

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('id', $user->id)
            ->assertJsonPath('email', $user->email);
    }

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_authenticated_user_can_update_profile(): void
    {
        $user = $this->createUser([
            'name' => 'Nama Lama',
            'email' => 'lama@example.test',
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/auth/profile', [
                'name' => 'Nama Baru',
                'email' => 'baru@example.test',
            ])
            ->assertOk()
            ->assertJson(['message' => 'Profile berhasil diupdate'])
            ->assertJsonPath('data.name', 'Nama Baru')
            ->assertJsonPath('data.email', 'baru@example.test')
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Nama Baru',
            'email' => 'baru@example.test',
        ]);
    }

    public function test_profile_update_can_keep_the_same_email(): void
    {
        $user = $this->createUser(['email' => 'tetap@example.test']);

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/auth/profile', [
                'name' => 'Nama Tetap',
                'email' => 'tetap@example.test',
            ])
            ->assertOk();
    }

    public function test_profile_update_rejects_duplicate_email(): void
    {
        $this->createUser(['email' => 'sudah-dipakai@example.test']);
        $user = $this->createUser(['email' => 'punya-saya@example.test']);

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/auth/profile', [
                'name' => 'Nama',
                'email' => 'sudah-dipakai@example.test',
            ])
            ->assertStatus(400)
            ->assertJson(['message' => 'email sudah-dipakai@example.test sudah digunakan']);
    }

    public function test_profile_update_validates_input(): void
    {
        $user = $this->createUser();
        $headers = $this->apiHeaders($user);

        $this->withHeaders($headers)
            ->putJson('/api/auth/profile', [])
            ->assertStatus(400);

        $this->withHeaders($headers)
            ->putJson('/api/auth/profile', [
                'name' => 'Nama',
                'email' => 'bukan-email',
            ])
            ->assertStatus(400);
    }

    public function test_profile_update_requires_authentication(): void
    {
        $this->putJson('/api/auth/profile', [
            'name' => 'Nama',
            'email' => 'email@example.test',
        ])->assertStatus(401);
    }

    public function test_authenticated_user_can_change_password(): void
    {
        $user = $this->createUser(['password' => Hash::make('password-lama')]);
        $token = $user->createToken('current')->plainTextToken;

        $this->withHeaders($this->apiHeadersFromToken($token))
            ->putJson('/api/auth/password', [
                'current_password' => 'password-lama',
                'password' => 'password-baru',
                'confirm_password' => 'password-baru',
            ])
            ->assertOk()
            ->assertJson(['message' => 'Password berhasil diubah']);

        $user->refresh();
        $this->assertTrue(Hash::check('password-baru', $user->password));

        // The token used for the request must stay valid.
        $this->withHeaders($this->apiHeadersFromToken($token))
            ->getJson('/api/auth/me')
            ->assertOk();
    }

    public function test_password_change_rejects_wrong_current_password(): void
    {
        $user = $this->createUser(['password' => Hash::make('password-lama')]);

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/auth/password', [
                'current_password' => 'password-salah',
                'password' => 'password-baru',
                'confirm_password' => 'password-baru',
            ])
            ->assertStatus(400)
            ->assertJson(['message' => 'Password saat ini salah']);

        $user->refresh();
        $this->assertTrue(Hash::check('password-lama', $user->password));
    }

    public function test_password_change_validates_input(): void
    {
        $user = $this->createUser(['password' => Hash::make('password-lama')]);
        $headers = $this->apiHeaders($user);

        $this->withHeaders($headers)
            ->putJson('/api/auth/password', [])
            ->assertStatus(400);

        $this->withHeaders($headers)
            ->putJson('/api/auth/password', [
                'current_password' => 'password-lama',
                'password' => 'password-baru',
                'confirm_password' => 'beda-password',
            ])
            ->assertStatus(400);

        $this->withHeaders($headers)
            ->putJson('/api/auth/password', [
                'current_password' => 'password-lama',
                'password' => 'password-lama',
                'confirm_password' => 'password-lama',
            ])
            ->assertStatus(400);
    }

    public function test_password_change_revokes_other_tokens_but_keeps_current(): void
    {
        $user = $this->createUser(['password' => Hash::make('password-lama')]);
        $current = $user->createToken('current')->plainTextToken;
        $other = $user->createToken('other')->plainTextToken;

        $this->withHeaders($this->apiHeadersFromToken($current))
            ->putJson('/api/auth/password', [
                'current_password' => 'password-lama',
                'password' => 'password-baru',
                'confirm_password' => 'password-baru',
            ])
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withHeaders($this->apiHeadersFromToken($current))
            ->getJson('/api/auth/me')
            ->assertOk();

        $this->app['auth']->forgetGuards();

        $this->withHeaders($this->apiHeadersFromToken($other))
            ->getJson('/api/auth/me')
            ->assertStatus(401);
    }

    public function test_password_change_requires_authentication(): void
    {
        $this->putJson('/api/auth/password', [
            'current_password' => 'password-lama',
            'password' => 'password-baru',
            'confirm_password' => 'password-baru',
        ])->assertStatus(401);
    }

    public function test_logout_revokes_all_tokens(): void
    {
        $user = $this->createUser();
        $headers = $this->apiHeaders($user);

        $this->withHeaders($headers)->postJson('/api/auth/logout')
            ->assertOk()
            ->assertJson(['message' => 'Logout success'])
            ->assertCookie('token-jwt');

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();

        $this->withHeaders($headers)->getJson('/api/auth/me')->assertStatus(401);
    }

    public function test_logout_requires_authentication(): void
    {
        $this->postJson('/api/auth/logout')->assertStatus(401);
    }

    public function test_login_is_rate_limited(): void
    {
        User::factory()->create([
            'email' => 'gede@example.test',
            'password' => Hash::make('secret123'),
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'gede@example.test',
                'password' => 'password-salah',
            ])->assertStatus(401);
        }

        $this->postJson('/api/auth/login', [
            'email' => 'gede@example.test',
            'password' => 'password-salah',
        ])->assertStatus(429);
    }

    public function test_register_is_rate_limited(): void
    {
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
    }

    public function test_login_rate_limit_does_not_block_registration(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'email' => 'gede@example.test',
                'password' => 'password-salah',
            ])->assertStatus(401);
        }

        $this->postJson('/api/auth/login', [
            'email' => 'gede@example.test',
            'password' => 'password-salah',
        ])->assertStatus(429);

        $this->postJson('/api/auth/register', [
            'name' => 'Gede Arya',
            'email' => 'gede@example.test',
            'password' => 'secret123',
            'confirm_password' => 'secret123',
        ])->assertOk();
    }

    public function test_expired_token_is_rejected(): void
    {
        User::factory()->create([
            'email' => 'gede@example.test',
            'password' => Hash::make('secret123'),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'gede@example.test',
            'password' => 'secret123',
        ])->assertOk();

        $token = $response->json('token');

        $this->withHeaders($this->apiHeadersFromToken($token))
            ->getJson('/api/auth/me')
            ->assertOk();

        // Move the token past the configured expiration window.
        DB::table('personal_access_tokens')->update([
            'created_at' => now()->subMinutes(config('sanctum.expiration') + 1),
        ]);

        // Login also authenticates the web session; clear it so the request
        // can only rely on the (now expired) bearer token.
        $this->app['auth']->guard('web')->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();

        $this->withHeaders($this->apiHeadersFromToken($token))
            ->getJson('/api/auth/me')
            ->assertStatus(401);
    }
}
