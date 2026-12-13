<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AppVersion;
use App\Models\Stack;
use App\Models\User;
use App\Services\DeploymentService;
use App\Services\DeployScriptGenerator;
use App\Services\FolderValidator;
use App\Services\VersionService;
use Database\Seeders\StackSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class StackEvaluationAndLaravelViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_stack_seeder_removes_standalone_vue_react_and_evaluates_stack_rules(): void
    {
        $this->seed(StackSeeder::class);

        $slugs = Stack::pluck('slug')->all();
        $this->assertEqualsCanonicalizing(['laravel', 'static-html', 'nodejs', 'php-native'], $slugs);
        $this->assertDatabaseMissing('stacks', ['slug' => 'vue']);
        $this->assertDatabaseMissing('stacks', ['slug' => 'react']);

        $staticStack = Stack::where('slug', 'static-html')->firstOrFail();
        $staticRules = $staticStack->rules()->pluck('value')->all();
        $this->assertContains('*.html', $staticRules);
        $this->assertNotContains('.env', $staticRules);
        $this->assertNotContains('node_modules/', $staticRules);
        $this->assertNotContains('vendor/', $staticRules);
        $this->assertNotContains('.git/', $staticRules);

        $phpNative = Stack::where('slug', 'php-native')->firstOrFail();
        $phpRules = $phpNative->rules()->pluck('value')->all();
        $this->assertContains('*.php', $phpRules);
        $this->assertNotContains('vendor/', $phpRules);
        $this->assertNotContains('.git/', $phpRules);

        $nodejs = Stack::where('slug', 'nodejs')->firstOrFail();
        $nodeRuleTypes = $nodejs->rules()->pluck('rule_type')->all();
        $this->assertNotContains('max_image_size_kb', $nodeRuleTypes);
    }

    public function test_laravel_blade_only_validates_without_js_rules_while_vue_react_requires_package_json_and_resources_js(): void
    {
        $this->seed(StackSeeder::class);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $laravelStack = Stack::where('slug', 'laravel')->firstOrFail();

        $bladeApp = Application::create([
            'user_id' => $user->id,
            'stack_id' => $laravelStack->id,
            'laravel_views' => ['blade'],
            'name' => 'Laravel Blade App',
            'slug' => 'laravel-blade-app',
            'status' => 'draft',
        ]);

        $bladeDir = 'test-extract-blade';
        Storage::disk('local')->deleteDirectory($bladeDir);
        foreach (['app', 'bootstrap', 'config', 'database', 'public', 'routes', 'storage'] as $dir) {
            Storage::disk('local')->makeDirectory("{$bladeDir}/{$dir}");
        }
        Storage::disk('local')->put("{$bladeDir}/artisan", '<?php');
        Storage::disk('local')->put("{$bladeDir}/composer.json", '{}');
        Storage::disk('local')->put("{$bladeDir}/.env.example", 'APP_NAME=Test');
        Storage::disk('local')->put("{$bladeDir}/public/index.php", '<?php');

        $bladeVersion = AppVersion::create([
            'application_id' => $bladeApp->id,
            'version' => 'v1.0.0',
            'original_name' => 'blade.zip',
            'stored_path' => 'uploads/blade.zip',
            'extracted_path' => $bladeDir,
            'size_kb' => 100,
            'status' => 'uploaded',
        ]);

        $validator = app(FolderValidator::class);
        $bladeResults = $validator->validate($bladeVersion);
        $this->assertSame('validated', $bladeVersion->refresh()->status);
        $this->assertFalse($bladeResults->contains(fn ($r) => $r->stackRule?->value === 'package.json'));

        $vueApp = Application::create([
            'user_id' => $user->id,
            'stack_id' => $laravelStack->id,
            'laravel_views' => ['blade', 'vue'],
            'name' => 'Laravel Vue App',
            'slug' => 'laravel-vue-app',
            'status' => 'draft',
        ]);

        $vueVersionMissingJs = AppVersion::create([
            'application_id' => $vueApp->id,
            'version' => 'v1.0.0',
            'original_name' => 'vue-missing.zip',
            'stored_path' => 'uploads/vue-missing.zip',
            'extracted_path' => $bladeDir,
            'size_kb' => 100,
            'status' => 'uploaded',
        ]);

        $validator->validate($vueVersionMissingJs);
        $this->assertSame('failed', $vueVersionMissingJs->refresh()->status);

        Storage::disk('local')->makeDirectory("{$bladeDir}/resources/js");
        Storage::disk('local')->put("{$bladeDir}/package.json", '{"name":"laravel-vue"}');

        $validator->validate($vueVersionMissingJs);
        $this->assertSame('validated', $vueVersionMissingJs->refresh()->status);

        Storage::disk('local')->deleteDirectory($bladeDir);
    }

    public function test_deploy_script_and_dockerfile_adapt_to_laravel_views(): void
    {
        $this->seed(StackSeeder::class);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $laravelStack = Stack::where('slug', 'laravel')->firstOrFail();

        $bladeApp = Application::create([
            'user_id' => $user->id,
            'stack_id' => $laravelStack->id,
            'laravel_views' => ['blade'],
            'name' => 'Blade Only',
            'slug' => 'blade-only',
            'status' => 'draft',
        ]);

        $reactApp = Application::create([
            'user_id' => $user->id,
            'stack_id' => $laravelStack->id,
            'laravel_views' => ['react'],
            'name' => 'Laravel React',
            'slug' => 'laravel-react',
            'status' => 'draft',
        ]);

        $generator = app(DeployScriptGenerator::class);

        $bladeVpsScript = $generator->generateScript($bladeApp, null, 'vps');
        $this->assertStringContainsString('Mode Blade murni', $bladeVpsScript);
        $this->assertStringNotContainsString('npm run build', $bladeVpsScript);

        $reactVpsScript = $generator->generateScript($reactApp, null, 'vps');
        $this->assertStringContainsString('npm run build', $reactVpsScript);

        $dockerScript = $generator->generateScript($bladeApp, null, 'docker');
        $this->assertStringContainsString('docker build', $dockerScript);
        $this->assertStringContainsString('docker run -d', $dockerScript);
        $this->assertStringContainsString('--cpus=0.5 --memory=512m', $dockerScript);

        $bladeDocker = $generator->generateDockerfile($bladeApp);
        $this->assertStringNotContainsString('AS frontend', $bladeDocker);

        $reactDocker = $generator->generateDockerfile($reactApp);
        $this->assertStringContainsString('FROM node:20-alpine AS frontend', $reactDocker);
        $this->assertStringContainsString('COPY --from=frontend /app/public/build ./public/build', $reactDocker);
    }

    public function test_version_upload_overwrites_single_archive_and_persists_dockerfile_on_deploy(): void
    {
        $this->seed(StackSeeder::class);
        $user = User::factory()->create(['email_verified_at' => now()]);
        $staticStack = Stack::where('slug', 'static-html')->firstOrFail();

        $app = Application::create([
            'user_id' => $user->id,
            'stack_id' => $staticStack->id,
            'name' => 'Static Overwrite Test',
            'slug' => 'static-overwrite-test',
            'status' => 'draft',
        ]);

        $makeUploadedZip = function (string $name, string $html): UploadedFile {
            $tmp = tempnam(sys_get_temp_dir(), 'demoind_zip_');
            $zip = new ZipArchive();
            $zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
            $zip->addFromString('index.html', $html);
            $zip->close();

            return new UploadedFile($tmp, $name, 'application/zip', null, true);
        };

        $versionService = app(VersionService::class);
        $first = $versionService->upload($app, $makeUploadedZip('first.zip', '<h1>First</h1>'));
        $firstDir = dirname($first->stored_path);
        $this->assertTrue(Storage::disk('local')->exists($first->stored_path));

        $second = $versionService->upload($app, $makeUploadedZip('second.zip', '<h1>Second</h1>'));
        $this->assertSame($first->id, $second->id);
        $this->assertSame('second.zip', $second->original_name);
        $this->assertSame(1, $app->versions()->count());
        $this->assertFalse(Storage::disk('local')->exists($firstDir));
        $this->assertTrue(Storage::disk('local')->exists($second->stored_path));

        $deployment = app(DeploymentService::class)->deploy($app, null, 'docker');
        $this->assertSame('docker', $deployment->target);
        $this->assertSame('success', $deployment->status);
        $this->assertTrue(Storage::disk('local')->exists("deployments/{$app->id}/Dockerfile"));

        Storage::disk('local')->deleteDirectory("uploads/{$app->id}");
        Storage::disk('local')->deleteDirectory("deployments/{$app->id}");
    }

    public function test_application_name_availability_check_catches_duplicates_and_quota_early(): void
    {
        $this->seed(StackSeeder::class);
        $laravelStack = Stack::where('slug', 'laravel')->firstOrFail();

        $user1 = User::factory()->create(['email_verified_at' => now()]);
        $user2 = User::factory()->create(['email_verified_at' => now()]);

        $existing = Application::create([
            'user_id' => $user1->id,
            'stack_id' => $laravelStack->id,
            'name' => 'Kasir Warung',
            'slug' => 'kasir-warung',
            'subdomain' => 'kasir-warung',
            'status' => 'draft',
        ]);

        // Available name
        $this->actingAs($user1)
            ->getJson('/api/applications/check-availability?name=Toko%20Sepatu')
            ->assertStatus(200)
            ->assertJsonPath('data.available', true)
            ->assertJsonPath('data.slug', 'toko-sepatu');

        // Duplicate slug/subdomain rejected
        $this->actingAs($user2)
            ->getJson('/api/applications/check-availability?name=Kasir%20Warung')
            ->assertStatus(200)
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'taken');

        // Same draft with ignore_id is allowed
        $this->actingAs($user1)
            ->getJson("/api/applications/check-availability?name=Kasir%20Warung&ignore_id={$existing->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.available', true);

        // User at 3-app quota is blocked early
        foreach ([2, 3] as $idx) {
            Application::create([
                'user_id' => $user1->id,
                'stack_id' => $laravelStack->id,
                'name' => "App {$idx}",
                'slug' => "app-{$idx}",
                'status' => 'draft',
            ]);
        }

        $this->actingAs($user1)
            ->getJson('/api/applications/check-availability?name=App%20Keempat')
            ->assertStatus(200)
            ->assertJsonPath('data.available', false)
            ->assertJsonPath('data.reason', 'quota');
    }
}
