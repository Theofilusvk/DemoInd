<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AppVersion;
use App\Models\Stack;
use App\Models\User;
use App\Services\DatabaseProvisionerService;
use App\Services\DeploymentService;
use Database\Seeders\StackSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PDO;
use PDOStatement;
use Tests\TestCase;

class DatabaseProvisionerIsolationTest extends TestCase
{
    use RefreshDatabase;

    private function makeSpyService(array &$executedQueries, array $existingPgsqlRoles = [], array $existingPgsqlDbs = []): DatabaseProvisionerService
    {
        $factory = function (string $dsn, string $username, string $password, array $options = []) use (&$executedQueries, $existingPgsqlRoles, $existingPgsqlDbs): PDO {
            return new class($dsn, $executedQueries, $existingPgsqlRoles, $existingPgsqlDbs) extends PDO {
                private array $queries;
                private string $dsn;
                private array $pgRoles;
                private array $pgDbs;

                public function __construct(string $dsn, array &$queries, array $pgRoles, array $pgDbs)
                {
                    $this->dsn = $dsn;
                    $this->queries = &$queries;
                    $this->pgRoles = $pgRoles;
                    $this->pgDbs = $pgDbs;
                }

                public function quote(string $string, int $type = PDO::PARAM_STR): string|false
                {
                    return "'" . str_replace("'", "''", $string) . "'";
                }

                public function exec(string $statement): int|false
                {
                    $this->queries[] = [
                        'dsn' => $this->dsn,
                        'sql' => $statement,
                    ];

                    return 0;
                }

                public function prepare(string $query, array $options = []): PDOStatement|false
                {
                    $pgRoles = $this->pgRoles;
                    $pgDbs = $this->pgDbs;

                    return new class($query, $pgRoles, $pgDbs) extends PDOStatement {
                        private string $query;
                        private array $pgRoles;
                        private array $pgDbs;
                        private mixed $result = false;

                        public function __construct(string $query, array $pgRoles, array $pgDbs)
                        {
                            $this->query = $query;
                            $this->pgRoles = $pgRoles;
                            $this->pgDbs = $pgDbs;
                        }

                        public function execute(?array $params = null): bool
                        {
                            $param = $params[0] ?? '';
                            if (str_contains($this->query, 'pg_roles')) {
                                $this->result = in_array($param, $this->pgRoles, true) ? 1 : false;
                            } elseif (str_contains($this->query, 'pg_database')) {
                                $this->result = in_array($param, $this->pgDbs, true) ? 1 : false;
                            }

                            return true;
                        }

                        public function fetchColumn(int $column = 0): mixed
                        {
                            return $this->result;
                        }
                    };
                }
            };
        };

        return new DatabaseProvisionerService($factory);
    }

    public function test_mysql_provisioning_creates_per_user_workbench_credential_and_grants_only_app_db(): void
    {
        $this->seed(StackSeeder::class);
        $stack = Stack::where('slug', 'laravel')->firstOrFail();

        $userA = User::factory()->create(['name' => 'Andi Wijaya', 'email' => 'andi@test.id', 'email_verified_at' => now()]);
        $app1 = Application::create([
            'user_id' => $userA->id,
            'stack_id' => $stack->id,
            'name' => 'Kasir Warung',
            'slug' => 'kasir-warung',
            'status' => 'draft',
        ]);
        $app2 = Application::create([
            'user_id' => $userA->id,
            'stack_id' => $stack->id,
            'name' => 'Toko Buku',
            'slug' => 'toko-buku',
            'status' => 'draft',
        ]);

        $queries = [];
        $service = $this->makeSpyService($queries);

        $res1 = $service->provision($app1, 'mysql');
        $res2 = $service->provision($app2, 'mysql');

        $expectedUser = "u{$userA->id}_andi_wijaya";
        $expectedDb1 = "u{$userA->id}_a{$app1->id}_kasir_warung";
        $expectedDb2 = "u{$userA->id}_a{$app2->id}_toko_buku";
        $this->assertSame($expectedUser, $res1['username']);
        $this->assertSame($expectedDb1, $res1['database']);
        $this->assertSame($expectedUser, $res2['username']);
        $this->assertSame($res1['password'], $res2['password']);
        $this->assertSame($expectedDb2, $res2['database']);

        $allSql = implode("\n", array_column($queries, 'sql'));
        $this->assertStringContainsString("'{$expectedUser}'@'%'", $allSql);
        $this->assertStringContainsString("'{$expectedUser}'@'localhost'", $allSql);
        $this->assertStringContainsString("'{$expectedUser}'@'127.0.0.1'", $allSql);
        $this->assertStringContainsString("GRANT ALL PRIVILEGES ON `{$expectedDb1}`.* TO '{$expectedUser}'@'%'", $allSql);
        $this->assertStringNotContainsString('ON *.*', $allSql);
        $this->assertStringNotContainsString('WITH GRANT OPTION', $allSql);
    }

    public function test_pgsql_provisioning_creates_restricted_role_and_revokes_public_access(): void
    {
        $this->seed(StackSeeder::class);
        $stack = Stack::where('slug', 'laravel')->firstOrFail();

        $user = User::factory()->create(['name' => 'Budi Santoso', 'email' => 'budi@test.id', 'email_verified_at' => now()]);
        $app = Application::create([
            'user_id' => $user->id,
            'stack_id' => $stack->id,
            'name' => 'Portal Kampus',
            'slug' => 'portal-kampus',
            'status' => 'draft',
        ]);

        $queries = [];
        $service = $this->makeSpyService($queries);

        $res = $service->provision($app, 'pgsql');
        $expectedUser = "u{$user->id}_budi_santoso";
        $expectedDb = "u{$user->id}_a{$app->id}_portal_kampus";

        $this->assertSame('pgsql', $res['engine']);
        $this->assertSame($expectedUser, $res['username']);
        $this->assertSame($expectedDb, $res['database']);

        $allSql = implode("\n", array_column($queries, 'sql'));
        $this->assertStringContainsString("CREATE ROLE \"{$expectedUser}\" WITH LOGIN PASSWORD", $allSql);
        $this->assertStringContainsString('NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT', $allSql);
        $this->assertStringContainsString("CREATE DATABASE \"{$expectedDb}\" OWNER \"{$expectedUser}\" ENCODING 'UTF8'", $allSql);
        $this->assertStringContainsString("REVOKE ALL ON DATABASE \"{$expectedDb}\" FROM PUBLIC", $allSql);
        $this->assertStringContainsString("GRANT ALL PRIVILEGES ON DATABASE \"{$expectedDb}\" TO \"{$expectedUser}\"", $allSql);
        $this->assertStringContainsString('REVOKE ALL ON SCHEMA public FROM PUBLIC', $allSql);
        $this->assertStringContainsString("GRANT ALL ON SCHEMA public TO \"{$expectedUser}\"", $allSql);
    }

    public function test_other_user_cannot_inspect_another_users_database_and_public_provision_endpoint_is_removed(): void
    {
        $this->seed(StackSeeder::class);
        $stack = Stack::where('slug', 'laravel')->firstOrFail();

        $owner = User::factory()->create(['email_verified_at' => now()]);
        $intruder = User::factory()->create(['email_verified_at' => now()]);

        $app = Application::create([
            'user_id' => $owner->id,
            'stack_id' => $stack->id,
            'name' => 'Owner App',
            'slug' => 'owner-app',
            'status' => 'draft',
        ]);

        // Endpoint manual provision-database dihapus agar user tidak bisa spam buat user/DB
        $this->actingAs($owner)
            ->postJson("/api/applications/{$app->id}/provision-database", ['engine' => 'mysql'])
            ->assertStatus(404);

        $this->actingAs($intruder)
            ->getJson("/api/applications/{$app->id}/database-status")
            ->assertStatus(403);
    }

    public function test_backend_deploy_auto_provisions_database_idempotently(): void
    {
        $this->seed(StackSeeder::class);
        $stack = Stack::where('slug', 'laravel')->firstOrFail();

        $owner = User::factory()->create(['name' => 'Citra Dewi', 'email' => 'citra@test.id', 'email_verified_at' => now()]);
        $app = Application::create([
            'user_id' => $owner->id,
            'stack_id' => $stack->id,
            'name' => 'Auto DB App',
            'slug' => 'auto-db-app',
            'status' => 'draft',
        ]);

        $version = AppVersion::create([
            'application_id' => $app->id,
            'version' => 'v1.0.0',
            'original_name' => 'auto-db.zip',
            'stored_path' => 'uploads/auto-db.zip',
            'extracted_path' => '',
            'size_kb' => 50,
            'status' => 'validated',
        ]);

        $queries = [];
        $spy = $this->makeSpyService($queries);
        $this->app->instance(DatabaseProvisionerService::class, $spy);

        $deployService = app(DeploymentService::class);
        $dep1 = $deployService->deploy($app, $version, 'docker', null, true, 'mysql');
        $dep2 = $deployService->deploy($app, $version, 'docker', null, true, 'mysql');

        $this->assertSame('success', $dep1->status);
        $this->assertSame('success', $dep2->status);
        $this->assertSame(1, $app->databases()->count());
        $this->assertSame("u{$owner->id}_a{$app->id}_auto_db_app", $app->databases()->first()->db_name);
    }
}
