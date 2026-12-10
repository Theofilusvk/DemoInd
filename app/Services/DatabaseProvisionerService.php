<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ApplicationDatabase;
use App\Models\User;
use App\Models\UserDbCredential;
use Closure;
use Illuminate\Support\Str;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

class DatabaseProvisionerService
{
    public function __construct(private ?Closure $pdoFactory = null) {}

    protected function hasCustomPdoFactory(): bool
    {
        return $this->pdoFactory !== null || static::class !== self::class;
    }

    protected function createPdo(string $dsn, string $username, string $password, array $options = []): PDO
    {
        if ($this->pdoFactory !== null) {
            return ($this->pdoFactory)($dsn, $username, $password, $options);
        }

        return new PDO($dsn, $username, $password, $options);
    }

    public function buildUsernameForUser(User $user): string
    {
        $rawSource = trim((string) $user->name);
        if ($rawSource === '') {
            $rawSource = strstr((string) $user->email, '@', true) ?: 'user';
        }

        $sanitized = preg_replace('/[^a-z0-9]+/', '_', strtolower($rawSource)) ?? 'user';
        $sanitized = trim($sanitized, '_');
        if ($sanitized === '') {
            $sanitized = 'user';
        }

        $shortName = trim(substr($sanitized, 0, 16), '_') ?: 'user';
        $username = "u{$user->id}_{$shortName}";

        if (! preg_match('/^[a-z0-9_]+$/', $username)) {
            throw new RuntimeException('Username database hasil sanitasi tidak valid.');
        }

        return $username;
    }

    public function buildDatabaseName(User $user, Application $app, ?string $requestedName = null): string
    {
        $source = trim((string) $requestedName);
        if ($source === '') {
            $source = (string) ($app->slug ?: 'app');
        }

        $sanitized = preg_replace('/[^a-z0-9]+/', '_', strtolower($source)) ?? 'app';
        $sanitized = trim($sanitized, '_');

        $prefix = "u{$user->id}_";
        if (str_starts_with($sanitized, $prefix)) {
            $sanitized = substr($sanitized, strlen($prefix));
            $sanitized = trim((string) $sanitized, '_');
        }

        if ($sanitized === '') {
            $sanitized = 'app_' . $app->id;
        }

        $maxSuffixLen = 58 - strlen($prefix);
        $suffix = trim(substr($sanitized, 0, max(8, $maxSuffixLen)), '_') ?: "app_{$app->id}";
        $dbName = "{$prefix}{$suffix}";

        if (! preg_match('/^[a-z0-9_]+$/', $dbName)) {
            throw new RuntimeException('Nama database hasil sanitasi tidak valid.');
        }

        return $dbName;
    }

    public function provisionMysql(Application $app, ?string $requestedDbName = null): array
    {
        return $this->provision($app, 'mysql', $requestedDbName);
    }

    public function provision(Application $app, string $engine = 'mysql', ?string $requestedDbName = null): array
    {
        $engine = strtolower(trim($engine));
        if (! in_array($engine, ['mysql', 'pgsql'], true)) {
            throw new RuntimeException('Engine database tidak didukung. Pilih mysql atau pgsql.');
        }

        $app->loadMissing('user');
        $user = $app->user;
        if (! $user) {
            throw new RuntimeException('Pemilik aplikasi tidak ditemukan.');
        }

        $dbName = $this->buildDatabaseName($user, $app, $requestedDbName);

        $collision = ApplicationDatabase::where('engine', $engine)
            ->where('db_name', $dbName)
            ->where('application_id', '!=', $app->id)
            ->exists();

        if ($collision) {
            throw new RuntimeException("Database {$dbName} sudah dipakai oleh aplikasi lain. Gunakan nama database berbeda.");
        }

        $existingCred = UserDbCredential::where('user_id', $user->id)
            ->where('engine', $engine)
            ->first();

        $dbUser = $existingCred?->db_username ?: $this->buildUsernameForUser($user);
        $password = $existingCred?->db_password ?: Str::password(20, true, true, false, false);

        if ($engine === 'mysql') {
            $host = (string) config('database.provisioner.mysql.host', '127.0.0.1');
            $port = (string) config('database.provisioner.mysql.port', '3306');
            $this->provisionOnMysql($host, $port, $dbName, $dbUser, $password);
        } else {
            $host = (string) config('database.provisioner.pgsql.host', '127.0.0.1');
            $port = (string) config('database.provisioner.pgsql.port', '5432');
            $this->provisionOnPgsql($host, $port, $dbName, $dbUser, $password);
        }

        UserDbCredential::updateOrCreate(
            ['user_id' => $user->id, 'engine' => $engine],
            ['db_username' => $dbUser, 'db_password' => $password],
        );

        ApplicationDatabase::updateOrCreate(
            ['application_id' => $app->id, 'engine' => $engine],
            [
                'user_id' => $user->id,
                'db_name' => $dbName,
                'db_username' => $dbUser,
                'host' => $host,
                'port' => $port,
                'provisioned_at' => now(),
            ],
        );

        $envPairs = [
            ['key' => 'DB_CONNECTION', 'value' => $engine, 'is_secret' => false],
            ['key' => 'DB_HOST', 'value' => $host, 'is_secret' => false],
            ['key' => 'DB_PORT', 'value' => $port, 'is_secret' => false],
            ['key' => 'DB_DATABASE', 'value' => $dbName, 'is_secret' => false],
            ['key' => 'DB_USERNAME', 'value' => $dbUser, 'is_secret' => false],
            ['key' => 'DB_PASSWORD', 'value' => $password, 'is_secret' => true],
        ];

        foreach ($envPairs as $pair) {
            $app->environmentVariables()->updateOrCreate(
                ['key' => $pair['key']],
                ['value' => $pair['value'], 'is_secret' => $pair['is_secret']],
            );
        }

        return [
            'engine' => $engine,
            'host' => $host,
            'port' => $port,
            'database' => $dbName,
            'username' => $dbUser,
            'password' => $password,
            'workbench_ready' => true,
            'isolation_note' => "User {$dbUser} hanya memiliki akses ke database milik akun Anda ({$dbName}) dan tidak dapat mengakses database user lain.",
        ];
    }

    public function revokeForApplication(Application $app): void
    {
        $records = $app->databases()->get();
        if ($records->isEmpty()) {
            return;
        }

        foreach ($records as $record) {
            try {
                if ($record->engine === 'mysql') {
                    $adminUser = (string) config('database.provisioner.mysql.username', 'root');
                    $adminPass = (string) (config('database.provisioner.mysql.password') ?? '');
                    $pdo = $this->createPdo(
                        "mysql:host={$record->host};port={$record->port};charset=utf8mb4",
                        $adminUser,
                        $adminPass,
                        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3],
                    );
                    foreach (['%', 'localhost', '127.0.0.1'] as $h) {
                        $pdo->exec("REVOKE ALL PRIVILEGES ON `{$record->db_name}`.* FROM '{$record->db_username}'@'{$h}'");
                    }
                    $pdo->exec('FLUSH PRIVILEGES');
                } elseif ($record->engine === 'pgsql' && (extension_loaded('pdo_pgsql') || $this->hasCustomPdoFactory())) {
                    $adminDb = (string) config('database.provisioner.pgsql.database', 'postgres');
                    $adminUser = (string) config('database.provisioner.pgsql.username', 'postgres');
                    $adminPass = (string) (config('database.provisioner.pgsql.password') ?? '');
                    $pdo = $this->createPdo(
                        "pgsql:host={$record->host};port={$record->port};dbname={$adminDb}",
                        $adminUser,
                        $adminPass,
                        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3],
                    );
                    $pdo->exec("REVOKE ALL ON DATABASE \"{$record->db_name}\" FROM \"{$record->db_username}\"");
                }
            } catch (Throwable) {
                // Best-effort revoke when DB daemon is offline during draft/app deletion.
            }
        }
    }

    public function status(Application $app): array
    {
        $envMap = $app->environmentVariables()
            ->whereIn('key', ['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME'])
            ->get()
            ->pluck('value', 'key');

        $latestRecord = $app->databases()->latest('id')->first();

        $engine = strtolower((string) ($envMap->get('DB_CONNECTION') ?: ($latestRecord?->engine ?: 'mysql')));
        if (! in_array($engine, ['mysql', 'pgsql'], true)) {
            $engine = 'mysql';
        }

        $defaultHost = (string) config("database.provisioner.{$engine}.host", '127.0.0.1');
        $defaultPort = (string) config("database.provisioner.{$engine}.port", $engine === 'pgsql' ? '5432' : '3306');

        $host = (string) ($envMap->get('DB_HOST') ?: ($latestRecord?->host ?: $defaultHost));
        $port = (string) ($envMap->get('DB_PORT') ?: ($latestRecord?->port ?: $defaultPort));
        $database = (string) ($envMap->get('DB_DATABASE') ?: ($latestRecord?->db_name ?: ''));
        $username = (string) ($envMap->get('DB_USERNAME') ?: ($latestRecord?->db_username ?: ''));
        $configured = $database !== '' && $username !== '';

        $serverOnline = false;
        $databaseExists = false;

        try {
            if ($engine === 'mysql') {
                $adminUser = (string) config('database.provisioner.mysql.username', 'root');
                $adminPass = (string) (config('database.provisioner.mysql.password') ?? '');
                $pdo = $this->createPdo(
                    "mysql:host={$host};port={$port};charset=utf8mb4",
                    $adminUser,
                    $adminPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3],
                );
                $serverOnline = true;

                if ($database !== '') {
                    $stmt = $pdo->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ? LIMIT 1');
                    $stmt->execute([$database]);
                    $databaseExists = (bool) $stmt->fetchColumn();
                }
            } elseif (extension_loaded('pdo_pgsql') || $this->hasCustomPdoFactory()) {
                $adminDb = (string) config('database.provisioner.pgsql.database', 'postgres');
                $adminUser = (string) config('database.provisioner.pgsql.username', 'postgres');
                $adminPass = (string) (config('database.provisioner.pgsql.password') ?? '');
                $pdo = $this->createPdo(
                    "pgsql:host={$host};port={$port};dbname={$adminDb}",
                    $adminUser,
                    $adminPass,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3],
                );
                $serverOnline = true;

                if ($database !== '') {
                    $stmt = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ? LIMIT 1');
                    $stmt->execute([$database]);
                    $databaseExists = (bool) $stmt->fetchColumn();
                }
            }
        } catch (PDOException) {
            $serverOnline = false;
        }

        return [
            'configured' => $configured,
            'engine' => $engine,
            'host' => $host,
            'port' => $port,
            'database' => $database,
            'username' => $username,
            'database_exists' => $databaseExists,
            'server_online' => $serverOnline,
            'provisioned_record' => $latestRecord ? [
                'engine' => $latestRecord->engine,
                'db_name' => $latestRecord->db_name,
                'db_username' => $latestRecord->db_username,
                'provisioned_at' => $latestRecord->provisioned_at,
            ] : null,
        ];
    }

    private function provisionOnMysql(string $host, string $port, string $dbName, string $dbUser, string $password): void
    {
        $adminUser = (string) config('database.provisioner.mysql.username', 'root');
        $adminPass = (string) (config('database.provisioner.mysql.password') ?? '');

        $pdo = $this->createPdo(
            "mysql:host={$host};port={$port};charset=utf8mb4",
            $adminUser,
            $adminPass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );

        $quotedPass = $pdo->quote($password);

        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        foreach (['%', 'localhost', '127.0.0.1'] as $allowedHost) {
            $pdo->exec("CREATE USER IF NOT EXISTS '{$dbUser}'@'{$allowedHost}' IDENTIFIED BY {$quotedPass}");
            $pdo->exec("ALTER USER '{$dbUser}'@'{$allowedHost}' IDENTIFIED BY {$quotedPass}");
            $pdo->exec("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'{$allowedHost}'");
        }
        $pdo->exec('FLUSH PRIVILEGES');
    }

    private function provisionOnPgsql(string $host, string $port, string $dbName, string $dbUser, string $password): void
    {
        if (! extension_loaded('pdo_pgsql') && ! $this->hasCustomPdoFactory()) {
            throw new RuntimeException(
                'Ekstensi PHP pdo_pgsql belum aktif. Aktifkan extension=pdo_pgsql di php.ini (atau gunakan Docker) untuk membuat database PostgreSQL otomatis.'
            );
        }

        $adminDb = (string) config('database.provisioner.pgsql.database', 'postgres');
        $adminUser = (string) config('database.provisioner.pgsql.username', 'postgres');
        $adminPass = (string) (config('database.provisioner.pgsql.password') ?? '');

        $pdo = $this->createPdo(
            "pgsql:host={$host};port={$port};dbname={$adminDb}",
            $adminUser,
            $adminPass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );

        $quotedPass = $pdo->quote($password);

        $roleStmt = $pdo->prepare('SELECT 1 FROM pg_roles WHERE rolname = ? LIMIT 1');
        $roleStmt->execute([$dbUser]);
        if ($roleStmt->fetchColumn()) {
            $pdo->exec("ALTER ROLE \"{$dbUser}\" WITH LOGIN PASSWORD {$quotedPass} NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT");
        } else {
            $pdo->exec("CREATE ROLE \"{$dbUser}\" WITH LOGIN PASSWORD {$quotedPass} NOSUPERUSER NOCREATEDB NOCREATEROLE NOINHERIT");
        }

        $dbStmt = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ? LIMIT 1');
        $dbStmt->execute([$dbName]);
        if (! $dbStmt->fetchColumn()) {
            $pdo->exec("CREATE DATABASE \"{$dbName}\" OWNER \"{$dbUser}\" ENCODING 'UTF8'");
        }

        $pdo->exec("REVOKE ALL ON DATABASE \"{$dbName}\" FROM PUBLIC");
        $pdo->exec("GRANT ALL PRIVILEGES ON DATABASE \"{$dbName}\" TO \"{$dbUser}\"");

        $targetPdo = $this->createPdo(
            "pgsql:host={$host};port={$port};dbname={$dbName}",
            $adminUser,
            $adminPass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );
        $targetPdo->exec('REVOKE ALL ON SCHEMA public FROM PUBLIC');
        $targetPdo->exec("GRANT ALL ON SCHEMA public TO \"{$dbUser}\"");
        $targetPdo->exec("ALTER SCHEMA public OWNER TO \"{$dbUser}\"");
    }
}
