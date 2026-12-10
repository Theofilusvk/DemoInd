<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && ! Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('role', 30)->default('user')->after('email');
            });
        }

        if (! Schema::hasTable('stacks')) {
            Schema::create('stacks', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('stack_folder_guides')) {
            Schema::create('stack_folder_guides', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stack_id')->constrained('stacks')->cascadeOnDelete();
                $table->integer('step_order');
                $table->string('path');
                $table->text('description')->nullable();
                $table->boolean('is_required')->default(true);
                $table->string('view_scope', 32)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('stack_rules')) {
            Schema::create('stack_rules', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stack_id')->constrained('stacks')->cascadeOnDelete();
                $table->string('rule_type', 50);
                $table->string('value', 255);
                $table->string('severity', 20)->default('error');
                $table->text('message')->nullable();
                $table->string('view_scope', 32)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('applications')) {
            Schema::create('applications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('stack_id')->constrained('stacks');
                $table->json('laravel_views')->nullable();
                $table->string('name', 150);
                $table->string('slug', 150)->unique();
                $table->text('description')->nullable();
                $table->string('subdomain', 63)->nullable()->unique();
                $table->string('status', 30)->default('draft');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('app_versions')) {
            Schema::create('app_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
                $table->string('version', 50);
                $table->text('notes')->nullable();
                $table->string('original_name', 255);
                $table->string('stored_path', 255);
                $table->string('extracted_path', 255)->nullable();
                $table->integer('size_kb')->default(0);
                $table->string('status', 30)->default('uploaded');
                $table->boolean('is_current')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('validation_results')) {
            Schema::create('validation_results', function (Blueprint $table) {
                $table->id();
                $table->foreignId('app_version_id')->constrained('app_versions')->cascadeOnDelete();
                $table->foreignId('stack_rule_id')->nullable()->constrained('stack_rules')->nullOnDelete();
                $table->string('status', 20);
                $table->text('message');
                $table->text('suggestion')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('environment_variables')) {
            Schema::create('environment_variables', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
                $table->string('key', 120);
                $table->text('value')->nullable();
                $table->boolean('is_secret')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('deployments')) {
            Schema::create('deployments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('app_version_id')->constrained('app_versions')->cascadeOnDelete();
                $table->string('target', 30)->default('vps');
                $table->string('container_name', 150)->nullable();
                $table->string('url', 255)->nullable();
                $table->string('script_path', 255)->nullable();
                $table->string('log_path', 255)->nullable();
                $table->string('status', 30)->default('queued');
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        // Keep core tables intact on rollback unless dropped explicitly.
    }
};
