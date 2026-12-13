<?php

namespace App\Services;

use App\Models\Application;
use App\Models\AppVersion;

class DeployScriptGenerator
{
    public function hasDatabaseConfig(Application $app): bool
    {
        return $app->environmentVariables()
            ->where('key', 'DB_DATABASE')
            ->get()
            ->contains(fn ($env) => trim((string) $env->value) !== '');
    }

    public function scriptFilename(Application $app, ?AppVersion $version = null): string
    {
        return "deploy-{$app->slug}.sh";
    }

    public function resolveAppUrl(Application $app): string
    {
        $host = $app->subdomain ?: $app->slug;

        return "https://{$host}.domain.com";
    }

    public function generateScript(
        Application $app,
        ?AppVersion $version = null,
        string $target = 'docker',
        bool $maskSecrets = false,
    ): string {
        $app->loadMissing(['stack', 'currentVersion']);
        $slug = $app->stack?->slug ?: 'default';
        $verTag = $version?->version ?: ($app->currentVersion?->version ?: 'latest');

        $envLines = $app->environmentVariables()
            ->orderBy('key')
            ->get()
            ->map(function ($env) use ($maskSecrets) {
                $raw = $maskSecrets && $env->is_secret && $env->value !== null
                    ? '********'
                    : (string) ($env->value ?? '');
                $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $raw);

                return "{$env->key}=\"{$escaped}\"";
            });

        $envBlock = $envLines->isNotEmpty()
            ? $envLines->implode("\n")
            : "APP_NAME=\"{$app->name}\"";

        $hasDb = $this->hasDatabaseConfig($app);

        if ($target === 'docker') {
            return $this->generateDockerScript($app, $slug, $verTag, $envBlock, $hasDb);
        }

        $stubPath = resource_path("deploy-templates/{$slug}.stub");
        if (! is_file($stubPath)) {
            $stubPath = resource_path('deploy-templates/default.stub');
        }

        $template = file_get_contents($stubPath) ?: '';
        $deployDir = "/var/www/{$app->slug}";

        $dbMigrateBlock = match (true) {
            ! $hasDb => "echo '==> Melewati migrasi (aplikasi tanpa database)'",
            $slug === 'nodejs' => "echo '==> Database terkonfigurasi: jalankan migrasi ORM bila ada (misal npx prisma migrate deploy)'",
            $slug === 'php-native' => "echo '==> Database terkonfigurasi: impor file .sql ke MySQL/PostgreSQL jika dibutuhkan'",
            default => "echo '==> Menjalankan migrasi database...'\nphp artisan migrate --force",
        };

        $frontendBuildBlock = $slug === 'laravel' && $app->usesJsFrontend()
            ? implode("\n", [
                'if [ -f package.json ]; then',
                '  if [ -f package-lock.json ]; then npm ci; else npm install; fi',
                '  npm run build',
                'fi',
            ])
            : "echo '==> Mode Blade murni (tanpa build Node/Vite)'";

        $replacements = [
            '{{APP_NAME}}' => $app->name,
            '{{APP_SLUG}}' => $app->slug,
            '{{APP_URL}}' => $this->resolveAppUrl($app),
            '{{STACK_NAME}}' => $app->stack?->name ?: 'Custom',
            '{{VERSION}}' => $verTag,
            '{{TARGET}}' => 'VPS Server (Docker Engine + Nginx Reverse Proxy)',
            '{{DEPLOY_DIR}}' => $deployDir,
            '{{GENERATED_AT}}' => now()->format('Y-m-d H:i:s T'),
            '{{ENV_BLOCK}}' => $envBlock,
            '{{DB_MIGRATE_BLOCK}}' => $dbMigrateBlock,
            '{{FRONTEND_BUILD_BLOCK}}' => $frontendBuildBlock,
        ];

        $rendered = str_replace(array_keys($replacements), array_values($replacements), $template);

        return str_replace(["\r\n", "\r"], "\n", $rendered);
    }

    private function generateDockerScript(
        Application $app,
        string $slug,
        string $verTag,
        string $envBlock,
        bool $hasDb,
    ): string {
        $containerPort = $slug === 'nodejs' ? 3000 : 80;
        $migrateStep = match (true) {
            ! $hasDb => "echo '==> Melewati migrasi database (mode tanpa database)'",
            $slug === 'laravel' => "echo '==> Menjalankan migrasi Laravel di dalam container...'\ndocker exec \"{$app->slug}\" php artisan migrate --force || true",
            $slug === 'nodejs' => "echo '==> Pastikan skema database ORM sudah dimigrasi bila diperlukan'",
            default => "echo '==> Database terkonfigurasi lewat .env container'",
        };

        $generatedAt = now()->format('Y-m-d H:i:s T');
        $stackName = $app->stack?->name ?: 'Custom';

        $lines = [
            '#!/usr/bin/env bash',
            'set -euo pipefail',
            '',
            "# DemoInd Auto-Generated Docker Deploy Script ({$stackName})",
            "# Aplikasi : {$app->name} ({$app->slug})",
            "# Arsip    : {$verTag}",
            '# Target   : Docker Engine (Lokal)',
            "# Dibuat   : {$generatedAt}",
            '',
            'echo "==> [1/4] Menulis file .env container..."',
            "cat <<'DEMOIN_ENV' > .env",
            $envBlock,
            'DEMOIN_ENV',
            '',
            'echo "==> [2/4] Membangun image Docker dari Dockerfile..."',
            "docker build -t \"{$app->slug}:latest\" .",
            '',
            'echo "==> [3/4] Menjalankan container dengan isolasi resource (0.5 CPU / 512 MB RAM)..."',
            "docker rm -f \"{$app->slug}\" >/dev/null 2>&1 || true",
            "docker run -d --name \"{$app->slug}\" --restart unless-stopped --cpus=0.5 --memory=512m --add-host=host.docker.internal:host-gateway -p 8080:{$containerPort} --env-file .env \"{$app->slug}:latest\"",
            '',
            'echo "==> [4/4] Langkah pasca-rilis..."',
            $migrateStep,
            '',
            "echo \"==> Selesai! Container {$app->slug} aktif di http://localhost:8080\"",
        ];

        return implode("\n", $lines) . "\n";
    }

    public function generateGuide(
        Application $app,
        ?AppVersion $version = null,
        string $target = 'docker',
    ): array {
        $app->loadMissing(['stack', 'currentVersion']);
        $slug = $app->stack?->slug ?: 'default';
        $hasDb = $this->hasDatabaseConfig($app);
        $verTag = $version?->version ?: ($app->currentVersion?->version ?: 'latest');
        $scriptName = $this->scriptFilename($app, $version);
        $appUrl = $this->resolveAppUrl($app);

        $docker = $this->buildDockerGuide($app, $slug, $hasDb, $scriptName);
        $vps = $this->buildVpsGuide($app, $slug, $hasDb, $scriptName, $appUrl);
        $activeGuide = $target === 'vps' ? $vps : $docker;

        return [
            'docker' => $docker,
            'vps' => $vps,
            'markdown' => $this->formatMarkdown($app, $verTag, $target, $activeGuide),
        ];
    }

    public function generateDockerfile(Application $app, ?AppVersion $version = null): string
    {
        $app->loadMissing(['stack', 'currentVersion']);
        $slug = $app->stack?->slug ?: 'default';
        $verTag = $version?->version ?: ($app->currentVersion?->version ?: 'latest');
        $containerPort = $slug === 'nodejs' ? 3000 : 80;

        $header = implode("\n", [
            '# syntax=docker/dockerfile:1',
            "# DemoInd Auto-Generated Dockerfile ({$app->name} / {$verTag})",
            '# Jalankan container dengan batas sumber daya aman:',
            "# docker run -d --name {$app->slug} --cpus=0.5 --memory=512m -p 8080:{$containerPort} --env-file .env {$app->slug}:latest",
            '',
        ]);

        $usesJsFrontend = $slug === 'laravel' && $app->usesJsFrontend();

        $body = match (true) {
            $slug === 'laravel' && $usesJsFrontend => <<<'DOCKER'
FROM node:20-alpine AS frontend
WORKDIR /app
COPY package*.json ./
RUN --mount=type=cache,target=/root/.npm \
    if [ -f package-lock.json ]; then npm ci; else npm install; fi
COPY . .
RUN npm run build

FROM php:8.3-fpm-alpine
RUN apk add --no-cache nginx libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev libzip-dev postgresql-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd zip pdo_mysql pdo_pgsql opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
COPY --from=frontend /app/public/build ./public/build
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --no-dev --optimize-autoloader --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 80
CMD ["php-fpm", "-F"]
DOCKER,
            $slug === 'laravel' => <<<'DOCKER'
FROM php:8.3-fpm-alpine
RUN apk add --no-cache nginx libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev libzip-dev postgresql-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd zip pdo_mysql pdo_pgsql opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --no-dev --optimize-autoloader --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 80
CMD ["php-fpm", "-F"]
DOCKER,
            $slug === 'php-native' => <<<'DOCKER'
FROM php:8.3-fpm-alpine
RUN apk add --no-cache nginx libpng-dev libjpeg-turbo-dev libwebp-dev freetype-dev postgresql-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql pdo_pgsql opcache
WORKDIR /var/www/html
COPY . .
RUN chown -R www-data:www-data /var/www/html
EXPOSE 80
CMD ["php-fpm", "-F"]
DOCKER,
            $slug === 'nodejs' => <<<'DOCKER'
FROM node:20-alpine
WORKDIR /app
COPY package*.json ./
RUN --mount=type=cache,target=/root/.npm \
    if [ -f package-lock.json ]; then npm ci --omit=dev; else npm install --omit=dev; fi
COPY . .
USER node
EXPOSE 3000
CMD ["npm", "start"]
DOCKER,
            default => <<<'DOCKER'
FROM nginx:1.27-alpine
COPY . /usr/share/nginx/html
EXPOSE 80
DOCKER,
        };

        return str_replace(["\r\n", "\r"], "\n", $header . $body . "\n");
    }

    private function buildDockerGuide(
        Application $app,
        string $slug,
        bool $hasDb,
        string $scriptName,
    ): array {
        $containerPort = $slug === 'nodejs' ? 3000 : 80;
        $usesJsFrontend = $slug === 'laravel' && $app->usesJsFrontend();

        $prerequisites = [
            'Docker Engine / Docker Desktop aktif di mesin lokal',
            'Dockerfile otomatis dari DemoInd (dibuat sesuai stack & pilihan view Anda)',
            $usesJsFrontend
                ? 'Multi-stage Docker otomatis (Node 20 build Vite + PHP 8.3 FPM)'
                : ($slug === 'nodejs' ? 'Base image Node 20 Alpine (port internal 3000)' : 'Base image runtime terisolasi sesuai stack'),
            $hasDb
                ? 'Database MySQL / PostgreSQL terisolasi aktif (gunakan host.docker.internal dari dalam container jika DB berjalan di host)'
                : 'Tanpa database (mode non-DB aktif)',
        ];

        $steps = [
            [
                'title' => 'Simpan Dockerfile & skrip deploy di root proyek',
                'command' => "chmod +x {$scriptName}",
                'note' => "Unduh Dockerfile dan {$scriptName} dari panel di atas, lalu letakkan di folder proyek hasil ekstrak.",
            ],
            [
                'title' => 'Build image Docker aplikasi',
                'command' => "docker build -t {$app->slug}:latest .",
                'note' => 'Docker otomatis memasang dependensi sesuai Dockerfile stack Anda (Composer / npm / aset statis).',
            ],
            [
                'title' => 'Jalankan container dengan batas resource aman',
                'command' => "docker run -d --name {$app->slug} --restart unless-stopped --cpus=0.5 --memory=512m --add-host=host.docker.internal:host-gateway -p 8080:{$containerPort} --env-file .env {$app->slug}:latest",
                'note' => "Atau cukup jalankan ./{$scriptName} untuk menulis .env, membangun image, dan menyalakan container otomatis.",
            ],
            [
                'title' => 'Pantau status & log container',
                'command' => "docker ps --filter name={$app->slug} && docker logs --tail 50 {$app->slug}",
                'note' => 'Pastikan container berstatus Up dan aplikasi merespons pada http://localhost:8080.',
            ],
        ];

        return [
            'title' => 'Panduan Deploy Docker Engine (Lokal)',
            'prerequisites' => $prerequisites,
            'steps' => $steps,
        ];
    }

    private function buildVpsGuide(
        Application $app,
        string $slug,
        bool $hasDb,
        string $scriptName,
        string $appUrl,
    ): array {
        $isStatic = $slug === 'static-html';
        $isNode = $slug === 'nodejs';
        $usesJsFrontend = $slug === 'laravel' && $app->usesJsFrontend();

        $prerequisites = [
            'Ubuntu 22.04+ VPS dengan akses sudo',
            'Docker Engine & Docker Compose terpasang di server',
            'Nginx sebagai reverse proxy + Certbot SSL untuk domain publik',
            $usesJsFrontend
                ? 'Dockerfile multi-stage (Node 20 Vite build + PHP 8.3 FPM) siap jalan di server'
                : ($isNode ? 'Container Node.js 20 Alpine (port internal 3000)' : ($isStatic ? 'Container Nginx 1.27 Alpine (port 80)' : 'Container PHP 8.3 FPM + Nginx')),
            $hasDb ? 'MySQL / PostgreSQL server aktif & kredensial terisolasi siap di .env' : 'Tanpa database (mode non-DB aktif)',
        ];

        $domain = parse_url($appUrl, PHP_URL_HOST) ?: "{$app->slug}.domain.com";

        $steps = [
            [
                'title' => 'Siapkan folder rilis di VPS',
                'command' => "sudo mkdir -p /var/www/{$app->slug} && sudo chown -R \$USER:\$USER /var/www/{$app->slug}",
                'note' => 'Memastikan user SSH Anda memiliki hak tulis ke direktori aplikasi.',
            ],
            [
                'title' => "Unggah arsip ZIP, Dockerfile, & skrip {$scriptName}",
                'command' => "scp {$app->slug}.zip Dockerfile {$scriptName} user@SERVER_IP:/var/www/{$app->slug}/",
                'note' => 'Ekstrak arsip ZIP di server dengan perintah unzip lalu masuk ke direktori hasil ekstrak.',
            ],
            [
                'title' => 'Jalankan container Docker di VPS',
                'command' => "cd /var/www/{$app->slug} && chmod +x {$scriptName} && ./{$scriptName}",
                'note' => 'Skrip menulis file .env, membangun Docker image dari Dockerfile, dan menyalakan container di port 8080.',
            ],
            [
                'title' => 'Konfigurasi Nginx Reverse Proxy & HTTPS',
                'command' => "sudo certbot --nginx -d {$domain} # proxy_pass http://127.0.0.1:8080;",
                'note' => "Arahkan server block Nginx untuk {$domain} ke http://127.0.0.1:8080 agar trafik publik diteruskan ke container Docker.",
            ],
        ];

        return [
            'title' => 'Panduan Deploy VPS (Docker Engine + Nginx Reverse Proxy)',
            'prerequisites' => $prerequisites,
            'steps' => $steps,
        ];
    }

    private function formatMarkdown(Application $app, string $verTag, string $target, array $guide): string
    {
        $lines = [
            "# {$guide['title']} — {$app->name} ({$verTag})",
            '',
            '- **Stack:** ' . ($app->stack?->name ?: '-'),
            '- **Target:** ' . ($target === 'vps' ? 'VPS (Docker Engine + Nginx)' : 'Docker Engine (Lokal)'),
            '- **URL Target:** ' . $this->resolveAppUrl($app),
            '- **Mode Database:** ' . ($this->hasDatabaseConfig($app) ? 'Pakai database' : 'Tanpa database'),
            '',
            '## Prasyarat',
        ];

        foreach ($guide['prerequisites'] as $req) {
            $lines[] = "- {$req}";
        }

        $lines[] = '';
        $lines[] = '## Langkah Deploy';

        foreach ($guide['steps'] as $idx => $step) {
            $num = $idx + 1;
            $lines[] = '';
            $lines[] = "### {$num}. {$step['title']}";
            $lines[] = '```bash';
            $lines[] = $step['command'];
            $lines[] = '```';
            $lines[] = $step['note'];
        }

        return implode("\n", $lines) . "\n";
    }
}
