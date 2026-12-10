<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'google_id')) {
                    $table->string('google_id', 191)->nullable()->unique()->after('role');
                }
                if (! Schema::hasColumn('users', 'avatar')) {
                    $table->string('avatar', 500)->nullable()->after('google_id');
                }
            });
        }

        if (Schema::hasTable('applications') && ! Schema::hasColumn('applications', 'laravel_views')) {
            Schema::table('applications', function (Blueprint $table) {
                $table->json('laravel_views')->nullable()->after('stack_id');
            });
        }

        if (Schema::hasTable('stack_rules') && ! Schema::hasColumn('stack_rules', 'view_scope')) {
            Schema::table('stack_rules', function (Blueprint $table) {
                $table->string('view_scope', 32)->nullable()->after('message');
            });
        }

        if (Schema::hasTable('stack_folder_guides') && ! Schema::hasColumn('stack_folder_guides', 'view_scope')) {
            Schema::table('stack_folder_guides', function (Blueprint $table) {
                $table->string('view_scope', 32)->nullable()->after('is_required');
            });
        }

        if (! Schema::hasTable('user_db_credentials')) {
            Schema::create('user_db_credentials', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('engine', 20);
                $table->string('db_username', 64);
                $table->text('db_password');
                $table->timestamps();

                $table->unique(['user_id', 'engine']);
            });
        }

        if (! Schema::hasTable('application_databases')) {
            Schema::create('application_databases', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('engine', 20);
                $table->string('db_name', 64);
                $table->string('db_username', 64);
                $table->string('host', 191);
                $table->string('port', 10);
                $table->timestamp('provisioned_at')->nullable();
                $table->timestamps();

                $table->unique(['application_id', 'engine']);
                $table->unique(['engine', 'db_name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('application_databases');
        Schema::dropIfExists('user_db_credentials');
    }
};
