<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AppVersion;
use App\Models\Stack;
use App\Models\User;
use App\Services\DeployScriptGenerator;
use App\Services\FolderValidator;
use Database\Seeders\StackSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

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

        $bladeScript = $generator->generateScript($bladeApp);
        $this->assertStringContainsString('Mode Blade murni', $bladeScript);
        $this->assertStringNotContainsString('npm run build', $bladeScript);

        $reactScript = $generator->generateScript($reactApp);
        $this->assertStringContainsString('npm run build', $reactScript);

        $bladeDocker = $generator->generateDockerfile($bladeApp);
        $this->assertStringNotContainsString('AS frontend', $bladeDocker);

        $reactDocker = $generator->generateDockerfile($reactApp);
        $this->assertStringContainsString('FROM node:20-alpine AS frontend', $reactDocker);
        $this->assertStringContainsString('COPY --from=frontend /app/public/build ./public/build', $reactDocker);
    }
}
