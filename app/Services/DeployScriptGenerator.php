<?php

namespace App\Services;

use App\Models\Application;
use App\Models\AppVersion;

class DeployScriptGenerator
{
    public function __construct(private DockerRuntimeService $dockerRuntime) {}

    public function hasDatabaseConfig(Application $app): bool
    {
        return $app->databases()->exists()
            || $app->environmentVariables()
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
        return $this->dockerRuntime->resolveAppUrl($app);
    }

    public function buildEnvFileContent(
        Application $app,
        bool $forContainer = true,
        bool $maskSecrets = false,
    ): string {
        $envLines = $app->environmentVariables()
            ->orderBy('key')
            ->get()
            ->map(function ($env) use ($forContainer, $maskSecrets) {
                $raw = $maskSecrets && $env->is_secret && $env->value !== null
                    ? '********'
                    : (string) ($env->value ?? '');

                $clean = str_replace(["\r", "\n"], '', $raw);

                if ($forContainer && strtoupper((string) $env->key) === 'DB_HOST' && in_array(strtolower(trim($clean)), ['127.0.0.1', 'localhost'], true)) {
                    $clean = 'host.docker.internal';
                }

                return "{$env->key}={$clean}";
            });

        if ($envLines->isEmpty()) {
            return "APP_NAME={$app->name}\n";
        }

        return $envLines->implode("\n") . "\n";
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
        $envBlock = trim($this->buildEnvFileContent($app, true, $maskSecrets));
        $hasDb = $this->hasDatabaseConfig($app);

        return $this->generateDockerScript($app, $slug, $verTag, $envBlock, $hasDb);
    }

    private function generateDockerScript(
        Application $app,
        string $slug,
        string $verTag,
        string $envBlock,
        bool $hasDb,
    ): string {
        $containerPort = $slug === 'nodejs' ? 3000 : 80;
        $hostPort = $this->dockerRuntime->resolveHostPort($app);
        $containerName = $this->dockerRuntime->resolveContainerName($app);
        $imageTag = $this->dockerRuntime->resolveImageTag($app);
        $appUrl = $this->dockerRuntime->resolveAppUrl($app);

        $migrateStep = match (true) {
            ! $hasDb => "echo '==> Melewati migrasi database (mode tanpa database)'",
            $slug === 'laravel' => "echo '==> Menjalankan migrasi Laravel di dalam container...'\ndocker exec \"{$containerName}\" php artisan migrate --force || true",
            $slug === 'nodejs' => "echo '==> Pastikan skema database ORM sudah dimigrasi bila diperlukan'",
            default => "echo '==> Database terkonfigurasi lewat .env container'",
        };

        $generatedAt = now()->format('Y-m-d H:i:s T');
        $stackName = $app->stack?->name ?: 'Custom';

        $lines = [
            '#!/usr/bin/env bash',
            'set -euo pipefail',
            '',
            "# DemoInd Docker Engine Server Runtime Script ({$stackName})",
            "# Aplikasi  : {$app->name} ({$app->slug})",
            "# Arsip     : {$verTag}",
            '# Target    : Docker Engine (Server Runtime)',
            "# Container : {$containerName}",
            "# Dibuat    : {$generatedAt}",
            '',
            'echo "==> [1/4] Menulis file .env container..."',
            "cat <<'DEMOIN_ENV' > .env",
            $envBlock,
            'DEMOIN_ENV',
            '',
            'echo "==> [2/4] Membangun image Docker dari Dockerfile..."',
            "docker build -t \"{$imageTag}\" .",
            '',
            'echo "==> [3/4] Menjalankan container dengan isolasi resource (0.5 CPU / 512 MB RAM)..."',
            "docker rm -f \"{$containerName}\" >/dev/null 2>&1 || true",
            "docker run -d --name \"{$containerName}\" --restart unless-stopped --cpus=0.5 --memory=512m --add-host=host.docker.internal:host-gateway -p {$hostPort}:{$containerPort} --env-file .env \"{$imageTag}\"",
            '',
            'echo "==> [4/4] Langkah pasca-rilis..."',
            $migrateStep,
            '',
            "echo \"==> Selesai! Container {$containerName} aktif di {$appUrl}\"",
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

        $docker = $this->buildDockerGuide($app, $slug, $hasDb);

        return [
            'docker' => $docker,
            'markdown' => $this->formatMarkdown($app, $verTag, $docker),
        ];
    }

    public function generateDockerfile(Application $app, ?AppVersion $version = null): string
    {
        $app->loadMissing(['stack', 'currentVersion']);
        $slug = $app->stack?->slug ?: 'default';
        $verTag = $version?->version ?: ($app->currentVersion?->version ?: 'latest');
        $containerPort = $slug === 'nodejs' ? 3000 : 80;
        $hostPort = $this->dockerRuntime->resolveHostPort($app);
        $containerName = $this->dockerRuntime->resolveContainerName($app);
        $imageTag = $this->dockerRuntime->resolveImageTag($app);

        $header = implode("\n", [
            '# syntax=docker/dockerfile:1',
            "# DemoInd Auto-Generated Dockerfile ({$app->name} / {$verTag})",
            "# Dijalankan otomatis di Docker Engine Server: {$containerName} (port {$hostPort}:{$containerPort})",
            "# Image: {$imageTag}",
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

FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libzip-dev libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd zip pdo_mysql pdo_pgsql opcache \
    && a2enmod rewrite \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
COPY --from=frontend /app/public/build ./public/build
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --no-dev --optimize-autoloader --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 80
DOCKER,
            $slug === 'laravel' => <<<'DOCKER'
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends \
    git unzip libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libzip-dev libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd zip pdo_mysql pdo_pgsql opcache \
    && a2enmod rewrite \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache composer install --no-dev --optimize-autoloader --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 80
DOCKER,
            $slug === 'php-native' => <<<'DOCKER'
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) gd pdo_mysql pdo_pgsql opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html
COPY . .
RUN chown -R www-data:www-data /var/www/html
EXPOSE 80
DOCKER,
            $slug === 'nodejs' => <<<'DOCKER'
FROM node:20-alpine
WORKDIR /app
COPY package*.json ./
RUN --mount=type=cache,target=/root/.npm \
    if [ -f package-lock.json ]; then npm ci --omit=dev; else npm install --omit=dev; fi
COPY . .
ENV PORT=3000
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
    ): array {
        $usesJsFrontend = $slug === 'laravel' && $app->usesJsFrontend();
        $appUrl = $this->dockerRuntime->resolveAppUrl($app);

        $prerequisites = [
            'Container dibangun & dijalankan langsung oleh Docker Engine Server DemoInd (0.5 CPU · 512 MB RAM)',
            $usesJsFrontend
                ? 'Multi-stage build otomatis (Node 20 Vite build + PHP 8.3 Apache)'
                : ($slug === 'nodejs' ? 'Container Node 20 Alpine (port internal 3000)' : 'Base image runtime terisolasi sesuai stack'),
            $hasDb
                ? 'Database MySQL / PostgreSQL terisolasi dibuat otomatis di server & disuntikkan ke .env container'
                : 'Tanpa database (mode non-DB aktif)',
            "Aplikasi aktif dapat langsung dibuka melalui {$appUrl}",
        ];

        return [
            'title' => 'Docker Engine Runtime (Server)',
            'prerequisites' => $prerequisites,
            'steps' => [],
        ];
    }

    private function formatMarkdown(Application $app, string $verTag, array $guide): string
    {
        $lines = [
            "# {$guide['title']} — {$app->name} ({$verTag})",
            '',
            '- **Stack:** ' . ($app->stack?->name ?: '-'),
            '- **Target:** Docker Engine (Server Runtime)',
            '- **Container:** ' . $this->dockerRuntime->resolveContainerName($app),
            '- **URL Aplikasi:** ' . $this->dockerRuntime->resolveAppUrl($app),
            '- **Mode Database:** ' . ($this->hasDatabaseConfig($app) ? 'Pakai database (otomatis)' : 'Tanpa database'),
            '',
            '## Spesifikasi Runtime',
        ];

        foreach ($guide['prerequisites'] as $req) {
            $lines[] = "- {$req}";
        }

        return implode("\n", $lines) . "\n";
    }
}
