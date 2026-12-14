<?php

namespace Tests\Feature;

use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthEmailVerificationAndGoogleOAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_register_sends_verification_email_blocks_unverified_login_and_verifies_signed_link(): void
    {
        Mail::fake();
        config(['auth.require_email_verification' => true]);

        $registerRes = $this->postJson('/api/auth/register', [
            'name' => 'Rina Putri',
            'email' => 'rina@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ]);

        $registerRes->assertStatus(201)
            ->assertJsonPath('data.requires_verification', true)
            ->assertJsonPath('data.mail_sent', true);

        $verificationUrl = null;
        Mail::assertSent(VerifyEmailMail::class, function (VerifyEmailMail $mail) use (&$verificationUrl) {
            $verificationUrl = $mail->verificationUrl;

            return $mail->hasTo('rina@example.com');
        });
        $this->assertNotNull($verificationUrl);

        $this->postJson('/api/auth/login', [
            'email' => 'rina@example.com',
            'password' => 'secret123',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'EMAIL_NOT_VERIFIED');

        $this->postJson('/api/auth/email/resend', [
            'email' => 'rina@example.com',
        ])->assertStatus(200)
            ->assertJsonPath('data.mail_sent', true);

        Mail::assertSent(VerifyEmailMail::class, 2);

        $parts = parse_url($verificationUrl);
        parse_str($parts['query'] ?? '', $query);
        $id = $query['id'] ?? '';
        $hash = $query['hash'] ?? '';
        $expires = $query['expires'] ?? '';
        $signature = $query['signature'] ?? '';

        $this->getJson("/api/auth/email/verify/{$id}/{$hash}?expires={$expires}&signature=tampered")
            ->assertStatus(403);

        $verifyRes = $this->getJson("/api/auth/email/verify/{$id}/{$hash}?expires={$expires}&signature={$signature}");
        $verifyRes->assertStatus(200)
            ->assertJsonPath('data.user.email', 'rina@example.com')
            ->assertJsonPath('data.user.is_verified', true);
        $this->assertNotEmpty($verifyRes->json('data.token'));

        $this->postJson('/api/auth/login', [
            'email' => 'rina@example.com',
            'password' => 'secret123',
        ])->assertStatus(200)
            ->assertJsonPath('data.user.email', 'rina@example.com');
    }

    public function test_google_oauth_flow_creates_verified_user_and_exchanges_one_time_code(): void
    {
        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://localhost:8000/api/auth/google/callback',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
                'token_type' => 'Bearer',
            ], 200),
            'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
                'sub' => 'google-sub-12345',
                'email' => 'google.user@example.com',
                'name' => 'Google User',
                'picture' => 'https://example.com/avatar.png',
                'email_verified' => true,
            ], 200),
        ]);

        $redirectRes = $this->get('/api/auth/google/redirect');
        $redirectRes->assertStatus(302);
        $location = (string) $redirectRes->headers->get('Location');
        $this->assertStringContainsString('accounts.google.com/o/oauth2/v2/auth', $location);

        parse_str((string) parse_url($location, PHP_URL_QUERY), $authQuery);
        $state = $authQuery['state'] ?? '';
        $this->assertNotEmpty($state);
        $this->assertTrue(Cache::has("google_oauth_state:{$state}"));

        $callbackRes = $this->get("/api/auth/google/callback?code=google-auth-code&state={$state}");
        $callbackRes->assertStatus(302);
        $callbackLocation = (string) $callbackRes->headers->get('Location');
        $this->assertStringContainsString('/auth/google/callback?code=', $callbackLocation);

        parse_str((string) parse_url($callbackLocation, PHP_URL_QUERY), $cbQuery);
        $exchangeCode = $cbQuery['code'] ?? '';
        $this->assertNotEmpty($exchangeCode);

        $exchangeRes = $this->postJson('/api/auth/google/exchange', ['code' => $exchangeCode]);
        $exchangeRes->assertStatus(200)
            ->assertJsonPath('data.user.email', 'google.user@example.com')
            ->assertJsonPath('data.user.is_verified', true)
            ->assertJsonPath('data.user.has_google', true);
        $this->assertNotEmpty($exchangeRes->json('data.token'));

        // One-time exchange code cannot be replayed.
        $this->postJson('/api/auth/google/exchange', ['code' => $exchangeCode])
            ->assertStatus(401);

        $user = User::where('email', 'google.user@example.com')->firstOrFail();
        $this->assertSame('google-sub-12345', $user->google_id);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_duplicate_email_registration_and_admin_creation_are_blocked_case_insensitively(): void
    {
        Mail::fake();

        $this->postJson('/api/auth/register', [
            'name' => 'Rina Pertama',
            'email' => 'rina@example.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(201);

        $this->postJson('/api/auth/register', [
            'name' => 'Rina Duplikat',
            'email' => '  RINA@Example.COM  ',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 1);

        $admin = User::create([
            'name' => 'Admin Test',
            'email' => 'admin@example.com',
            'password' => 'admin123',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->postJson('/api/admin/users', [
                'name' => 'Duplikat Via Admin',
                'email' => 'Rina@Example.com',
                'password' => 'secret123',
                'role' => 'user',
            ])->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('users', 2);
    }

    public function test_google_oauth_links_existing_account_without_creating_duplicate_user(): void
    {
        $existing = User::create([
            'name' => 'Akun Awal',
            'email' => 'sama@example.com',
            'password' => 'secret123',
            'role' => 'user',
            'email_verified_at' => now(),
        ]);

        config([
            'services.google.client_id' => 'test-client-id',
            'services.google.client_secret' => 'test-client-secret',
            'services.google.redirect' => 'http://localhost:8000/api/auth/google/callback',
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-access-token',
                'token_type' => 'Bearer',
            ], 200),
            'https://www.googleapis.com/oauth2/v3/userinfo' => Http::response([
                'sub' => 'google-sub-same-email',
                'email' => 'SAMA@Example.com',
                'name' => 'Nama Dari Google',
                'picture' => 'https://example.com/avatar.png',
                'email_verified' => true,
            ], 200),
        ]);

        $redirectRes = $this->get('/api/auth/google/redirect');
        parse_str((string) parse_url((string) $redirectRes->headers->get('Location'), PHP_URL_QUERY), $authQuery);
        $state = $authQuery['state'] ?? '';

        $callbackRes = $this->get("/api/auth/google/callback?code=google-code&state={$state}");
        parse_str((string) parse_url((string) $callbackRes->headers->get('Location'), PHP_URL_QUERY), $cbQuery);
        $exchangeCode = $cbQuery['code'] ?? '';

        $exchangeRes = $this->postJson('/api/auth/google/exchange', ['code' => $exchangeCode]);
        $exchangeRes->assertStatus(200)
            ->assertJsonPath('data.user.id', $existing->id)
            ->assertJsonPath('data.user.email', 'sama@example.com');

        $this->assertDatabaseCount('users', 1);
        $this->assertSame('google-sub-same-email', $existing->fresh()->google_id);
    }
}
