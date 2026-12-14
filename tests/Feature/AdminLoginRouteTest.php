<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_login_via_admin_endpoint_and_receives_token(): void
    {
        User::factory()->create([
            'email' => 'admin@demoind.test',
            'password' => 'admin123',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $response = $this->postJson('/api/auth/admin/login', [
            'email' => 'admin@demoind.test',
            'password' => 'admin123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.user.email', 'admin@demoind.test')
            ->assertJsonPath('data.user.role', 'admin');

        $this->assertNotEmpty($response->json('data.token'));
    }

    public function test_regular_user_is_rejected_on_admin_login_endpoint(): void
    {
        User::factory()->create([
            'email' => 'user@demoind.test',
            'password' => 'password123',
            'role' => 'user',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/auth/admin/login', [
            'email' => 'user@demoind.test',
            'password' => 'password123',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'ADMIN_REQUIRED');
    }

    public function test_admin_login_rejects_invalid_credentials(): void
    {
        User::factory()->create([
            'email' => 'admin@demoind.test',
            'password' => 'admin123',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/auth/admin/login', [
            'email' => 'admin@demoind.test',
            'password' => 'wrong-password',
        ])->assertStatus(401);
    }

    public function test_admin_is_rejected_on_regular_user_login_endpoint(): void
    {
        User::factory()->create([
            'email' => 'admin@demoind.test',
            'password' => 'admin123',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'admin@demoind.test',
            'password' => 'admin123',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'ADMIN_LOGIN_REQUIRED');
    }

    public function test_admin_login_web_route_serves_spa(): void
    {
        $this->get('/admin/login')->assertStatus(200);
    }
}
