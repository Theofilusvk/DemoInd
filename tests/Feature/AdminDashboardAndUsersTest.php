<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AppVersion;
use App\Models\Stack;
use App\Models\User;
use App\Services\DeploymentService;
use Database\Seeders\StackSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardAndUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_user_is_blocked_from_admin_analytics_and_user_management(): void
    {
        $user = User::factory()->create(['role' => 'user', 'email_verified_at' => now()]);

        $this->actingAs($user)->getJson('/api/admin/analytics')->assertStatus(403);
        $this->actingAs($user)->getJson('/api/admin/users')->assertStatus(403);
        $this->actingAs($user)->postJson('/api/admin/users', [
            'name' => 'Hacker',
            'email' => 'hacker@test.id',
            'password' => 'secret123',
            'role' => 'admin',
        ])->assertStatus(403);
    }

    public function test_admin_can_fetch_analytics_summary_breakdowns_and_recent_deployments(): void
    {
        $this->seed(StackSeeder::class);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $owner = User::factory()->create(['name' => 'Rafi', 'role' => 'user', 'email_verified_at' => now()]);
        $staticStack = Stack::where('slug', 'static-html')->firstOrFail();

        $app = Application::create([
            'user_id' => $owner->id,
            'stack_id' => $staticStack->id,
            'name' => 'Profil Statis',
            'slug' => 'profil-statis',
            'status' => 'draft',
        ]);

        $version = AppVersion::create([
            'application_id' => $app->id,
            'version' => 'v1.0.0',
            'original_name' => 'profil.zip',
            'stored_path' => 'uploads/profil.zip',
            'extracted_path' => '',
            'size_kb' => 20,
            'status' => 'validated',
        ]);

        app(DeploymentService::class)->deploy($app, $version, 'docker', null, false);

        $res = $this->actingAs($admin)->getJson('/api/admin/analytics');
        $res->assertStatus(200)
            ->assertJsonPath('data.summary.total_users', 2)
            ->assertJsonPath('data.summary.total_applications', 1)
            ->assertJsonPath('data.summary.total_deployments', 1)
            ->assertJsonPath('data.summary.successful_deployments', 1)
            ->assertJsonPath('data.database_breakdown.none', 1)
            ->assertJsonPath('data.recent_deployments.0.application_name', 'Profil Statis');
    }

    public function test_admin_can_crud_users_and_cannot_demote_or_delete_self(): void
    {
        $admin = User::factory()->create([
            'name' => 'Main Admin',
            'email' => 'admin@demoind.test',
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);

        $created = $this->actingAs($admin)->postJson('/api/admin/users', [
            'name' => 'Siti Nur',
            'email' => 'siti@demoind.test',
            'password' => 'password123',
            'role' => 'user',
            'is_verified' => true,
        ]);
        $created->assertStatus(201)->assertJsonPath('data.email', 'siti@demoind.test');
        $targetId = $created->json('data.id');

        $this->actingAs($admin)
            ->getJson('/api/admin/users?search=Siti&role=user&verified=1')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'siti@demoind.test');

        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$targetId}", [
                'name' => 'Siti Updated',
                'email' => 'siti@demoind.test',
                'role' => 'admin',
                'is_verified' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('data.name', 'Siti Updated')
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.is_verified', false);

        // Self-demote & self-delete blocked
        $this->actingAs($admin)
            ->putJson("/api/admin/users/{$admin->id}", [
                'name' => 'Main Admin',
                'email' => 'admin@demoind.test',
                'role' => 'user',
                'is_verified' => true,
            ])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$admin->id}")
            ->assertStatus(422);

        // Delete other user succeeds
        $this->actingAs($admin)
            ->deleteJson("/api/admin/users/{$targetId}")
            ->assertStatus(200);

        $this->assertDatabaseMissing('users', ['id' => $targetId]);
    }
}
