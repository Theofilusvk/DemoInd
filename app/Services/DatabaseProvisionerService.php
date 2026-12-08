<?php

namespace App\Services;

use App\Models\Application;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;

class DatabaseProvisionerService
{
    public function provisionMysql(Application $app): array
    {
        $rawSlug = preg_replace('/[^a-z0-9_]/', '_', strtolower($app->slug ?: 'app')) ?? 'app';
        $safeSlug = trim(substr($rawSlug, 0, 20), '_') ?: 'app';

        $dbName = "demoind_{$safeSlug}_a{$app->id}";
        $dbUser = 'u_' . substr($safeSlug, 0, 14) . "_{$app->id}";

        if (! preg_match('/^[a-z0-9_]+$/', $dbName) || ! preg_match('/^[a-z0-9_]+$/', $dbUser)) {
            throw new RuntimeException('Nama database atau user hasil sanitasi tidak valid.');
        }

        $password = Str::password(18, true, true, false, false);
        $host = (string) config('database.connections.mysql.host', '127.0.0.1');
        $port = (string) config('database.connections.mysql.port', '3306');
        $adminUser = (string) config('database.connections.mysql.username', 'root');
        $adminPass = (string) (config('database.connections.mysql.password') ?? '');

        $pdo = new PDO(
            "mysql:host={$host};port={$port};charset=utf8mb4",
            $adminUser,
            $adminPass,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $quotedPass = $pdo->quote($password);

        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("CREATE USER IF NOT EXISTS '{$dbUser}'@'127.0.0.1' IDENTIFIED BY {$quotedPass}");
        $pdo->exec("ALTER USER '{$dbUser}'@'127.0.0.1' IDENTIFIED BY {$quotedPass}");
        $pdo->exec("CREATE USER IF NOT EXISTS '{$dbUser}'@'localhost' IDENTIFIED BY {$quotedPass}");
        $pdo->exec("ALTER USER '{$dbUser}'@'localhost' IDENTIFIED BY {$quotedPass}");
        $pdo->exec("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'127.0.0.1'");
        $pdo->exec("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'localhost'");
        $pdo->exec('FLUSH PRIVILEGES');

        $envPairs = [
            ['key' => 'DB_CONNECTION', 'value' => 'mysql', 'is_secret' => false],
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
            'engine' => 'mysql',
            'host' => $host,
            'port' => $port,
            'database' => $dbName,
            'username' => $dbUser,
            'password' => $password,
        ];
    }
}
