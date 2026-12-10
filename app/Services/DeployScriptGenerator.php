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
        $verTag = $version?->version ?: ($app->currentVersion?->version ?: 'v1.0.0');

        return "deploy-{$app->slug}-{$verTag}.sh";
    }

    public function resolveAppUrl(Application $app): string
    {
        $host = $app->subdomain ?: $app->slug;

        return "https://{$host}.domain.com";
    }

    public function generateScript(
        Application $app,
        ?AppVersion $version = null,
        string $target = 'vps',
        bool $maskSecrets = false,
    ): string {
        $app->loadMissing(['stack', 'currentVersion']);
        $slug = $app->stack?->slug ?: 'default';

        $stubPath = resource_path("deploy-templates/{$slug}.stub");
        if (! is_file($stubPath)) {
            $stubPath = resource_path('deploy-templates/default.stub');
        }

        $template = file_get_contents($stubPath) ?: '';
        $verTag = $version?->version ?: ($app->currentVersion?->version ?: 'v1.0.0');
        $deployDir = $target === 'shared_hosting'
            ? "~/apps/{$app->slug}"
            : "/var/www/{$app->slug}";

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
        $dbMigrateBlock = match (true) {
            ! $hasDb => "echo '==> Melewati migrasi (aplikasi tanpa database)'",
            $slug === 'nodejs' => "echo '==> Database terkonfigurasi: jalankan migrasi ORM bila ada (misal npx prisma migrate deploy)'",
            $slug === 'php-native' => "echo '==> Database terkonfigurasi: impor file .sql ke MySQL atau phpMyAdmin jika dibutuhkan'",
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
            '{{TARGET}}' => $target === 'shared_hosting' ? 'Shared Hosting (cPanel)' : 'VPS (Ubuntu / Nginx)',
            '{{DEPLOY_DIR}}' => $deployDir,
            '{{GENERATED_AT}}' => now()->format('Y-m-d H:i:s T'),
            '{{ENV_BLOCK}}' => $envBlock,
            '{{DB_MIGRATE_BLOCK}}' => $dbMigrateBlock,
            '{{FRONTEND_BUILD_BLOCK}}' => $frontendBuildBlock,
        ];

        $rendered = str_replace(array_keys($replacements), array_values($replacements), $template);

        return str_replace(["\r\n", "\r"], "\n", $rendered);
    }

    public function generateGuide(
        Application $app,
        ?AppVersion $version = null,
        string $target = 'vps',
    ): array {
        $app->loadMissing(['stack', 'currentVersion']);
        $slug = $app->stack?->slug ?: 'default';
        $hasDb = $this->hasDatabaseConfig($app);
        $verTag = $version?->version ?: ($app->currentVersion?->version ?: 'v1.0.0');
        $scriptName = $this->scriptFilename($app, $version);
        $appUrl = $this->resolveAppUrl($app);

        $vps = $this->buildVpsGuide($app, $slug, $hasDb, $verTag, $scriptName, $appUrl);
        $shared = $this->buildSharedHostingGuide($app, $slug, $hasDb, $verTag, $scriptName, $appUrl);
        $activeGuide = $target === 'shared_hosting' ? $shared : $vps;

        return [
            'vps' => $vps,
            'shared_hosting' => $shared,
            'markdown' => $this->formatMarkdown($app, $verTag, $target, $activeGuide),
        ];
    }

    public function generateDockerfile(Application $app, ?AppVersion $version = null): string
    {
        $app->loadMissing(['stack', 'currentVersion']);
        $slug = $app->stack?->slug ?: 'default';
        $verTag = $version?->version ?: ($app->currentVersion?->version ?: 'v1.0.0');

        $header = implode("\n", [
            "# syntax=docker/dockerfile:1",
            "# DemoInd Auto-Generated Dockerfile ({$app->name} / {$verTag})",
            "# Jalankan container dengan batas sumber daya aman:",
            "# docker run -d --name {$app->slug} --cpus=0.5 --memory=512m -p 8080:80 --env-file .env {$app->slug}:{$verTag}",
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
            in_array($slug, ['vue', 'react'], true) => <<<'DOCKER'
FROM node:20-alpine AS build
WORKDIR /app
COPY package*.json ./
RUN --mount=type=cache,target=/root/.npm \
    if [ -f package-lock.json ]; then npm ci; else npm install; fi
COPY . .
RUN npm run build

FROM nginx:1.27-alpine
COPY --from=build /app/dist /usr/share/nginx/html
EXPOSE 80
DOCKER,
            default => <<<'DOCKER'
FROM nginx:1.27-alpine
COPY . /usr/share/nginx/html
EXPOSE 80
DOCKER,
        };

        return str_replace(["\r\n", "\r"], "\n", $header . $body . "\n");
    }

    private function buildVpsGuide(
        Application $app,
        string $slug,
        bool $hasDb,
        string $verTag,
        string $scriptName,
        string $appUrl,
    ): array {
        $isStatic = in_array($slug, ['react', 'vue', 'static-html', 'static-vite'], true);
        $isNode = $slug === 'nodejs';
        $isPhpNative = $slug === 'php-native';
        $usesJsFrontend = $slug === 'laravel' && $app->usesJsFrontend();

        if ($isNode) {
            $prerequisites = [
                'Ubuntu 22.04+ VPS dengan akses sudo',
                'Node.js 20 LTS, npm, dan PM2 terpasang (npm i -g pm2)',
                'Nginx reverse proxy menuju port Node.js (default 3000)',
                $hasDb ? 'MySQL / PostgreSQL server berjalan & database sudah dibuat' : 'Tanpa database (mode non-DB aktif)',
            ];
        } elseif ($isStatic) {
            $prerequisites = [
                'Ubuntu 22.04+ / Debian VPS dengan akses sudo',
                'Nginx web server terpasang',
                $slug === 'static-html' ? 'Tanpa build step (HTML/CSS/JS murni)' : 'Node.js 20+ untuk menjalankan npm run build',
            ];
        } elseif ($isPhpNative) {
            $prerequisites = [
                'Ubuntu 22.04+ VPS dengan akses sudo',
                'Nginx + PHP 8.3 FPM terpasang (Composer opsional)',
                $hasDb ? 'MySQL / PostgreSQL server berjalan & database sudah dibuat' : 'Tanpa database (mode non-DB aktif)',
            ];
        } else {
            $prerequisites = [
                'Ubuntu 22.04+ VPS dengan akses sudo',
                $usesJsFrontend ? 'Nginx + PHP 8.3 FPM + Composer 2 + Node.js 20 LTS (Vite build)' : 'Nginx + PHP 8.3 FPM + Composer 2',
                $hasDb ? 'MySQL / PostgreSQL server berjalan & database sudah dibuat' : 'Tanpa database (mode non-DB aktif)',
            ];
        }

        $steps = [
            [
                'title' => 'Siapkan folder rilis di server',
                'command' => "sudo mkdir -p /var/www/{$app->slug} && sudo chown -R \$USER:\$USER /var/www/{$app->slug}",
                'note' => 'Memastikan user SSH Anda memiliki hak tulis ke direktori aplikasi.',
            ],
            [
                'title' => "Unggah arsip ZIP ({$verTag}) & skrip {$scriptName}",
                'command' => "scp {$app->slug}.zip {$scriptName} user@SERVER_IP:/var/www/{$app->slug}/",
                'note' => 'Ekstrak arsip ZIP di server dengan perintah unzip lalu masuk ke direktori hasil ekstrak.',
            ],
        ];

        if ($hasDb && ! $isStatic) {
            $steps[] = [
                'title' => 'Pastikan skema database tersedia',
                'command' => 'mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS ' . $this->dbName($app) . ';"',
                'note' => 'Lewati jika database sudah dibuat di server.',
            ];
        }

        $steps[] = [
            'title' => 'Jalankan skrip deploy otomatis',
            'command' => "cd /var/www/{$app->slug} && chmod +x {$scriptName} && ./{$scriptName}",
            'note' => $isNode
                ? 'Skrip menulis file .env, memasang paket npm production, dan menjalankan proses Node via PM2.'
                : 'Skrip menyiapkan file .env / build dan mengoptimalkan aplikasi siap saji.',
        ];

        $domain = parse_url($appUrl, PHP_URL_HOST) ?: "{$app->slug}.domain.com";
        if ($isNode) {
            $steps[] = [
                'title' => 'Konfigurasi Nginx reverse proxy & HTTPS',
                'command' => "sudo certbot --nginx -d {$domain} # proxy_pass http://127.0.0.1:3000;",
                'note' => 'Arahkan location / pada VirtualHost Nginx ke http://127.0.0.1:3000 (atau sesuai nilai PORT di .env).',
            ];
        } else {
            $webRoot = $slug === 'laravel' ? "/var/www/{$app->slug}/public" : "/var/www/{$app->slug}";
            $steps[] = [
                'title' => 'Arahkan Nginx & aktifkan HTTPS',
                'command' => "sudo certbot --nginx -d {$domain} # root nginx: {$webRoot}",
                'note' => "Pastikan root VirtualHost Nginx mengarah ke {$webRoot}.",
            ];
        }

        return [
            'title' => 'Panduan Deploy VPS (Ubuntu + Nginx)',
            'prerequisites' => $prerequisites,
            'steps' => $steps,
        ];
    }

    private function buildSharedHostingGuide(
        Application $app,
        string $slug,
        bool $hasDb,
        string $verTag,
        string $scriptName,
        string $appUrl,
    ): array {
        $isStatic = in_array($slug, ['react', 'vue', 'static-html', 'static-vite'], true);
        $isNode = $slug === 'nodejs';
        $isPhpNative = $slug === 'php-native';
        $usesJsFrontend = $slug === 'laravel' && $app->usesJsFrontend();

        $prerequisites = [
            'Akun cPanel / DirectAdmin dengan akses File Manager',
            $isNode
                ? 'Fitur Setup Node.js App aktif pada cPanel'
                : ($isStatic
                    ? 'Aset statis siap saji di root domain'
                    : ($usesJsFrontend
                        ? 'PHP 8.2/8.3 aktif + jalankan npm run build di lokal bila cPanel tidak menyediakan Node.js'
                        : 'PHP 8.2/8.3 aktif di Select PHP Version cPanel')),
        ];
        if ($hasDb) {
            $prerequisites[] = 'Database MySQL & user dibuat lewat menu MySQL Database Wizard';
        }

        $steps = [
            [
                'title' => "Upload & ekstrak arsip ({$verTag}) di File Manager",
                'command' => ($isStatic || $isPhpNative) ? 'public_html/' : "apps/{$app->slug}/",
                'note' => 'Buka File Manager cPanel, upload file .zip, lalu klik Extract.',
            ],
        ];

        if ($isNode) {
            $steps[] = [
                'title' => 'Buat aplikasi di menu Setup Node.js App',
                'command' => "Application root: apps/{$app->slug} · Startup file: src/index.js",
                'note' => 'Pilih Node.js 20, isi environment variables dari .env, lalu klik Run NPM Install & Start App.',
            ];
        } elseif ($isPhpNative) {
            $steps[] = [
                'title' => 'Sesuaikan file .env / koneksi database PHP',
                'command' => "Document Root -> /home/USER/public_html ({$appUrl})",
                'note' => 'Pastikan file PHP utama Anda dapat mengakses kredensial DB dari .env atau file config/koneksi.php.',
            ];
        } elseif (! $isStatic) {
            $steps[] = [
                'title' => 'Jalankan composer install / skrip deploy',
                'command' => "chmod +x {$scriptName} && ./{$scriptName}",
                'note' => "Jika cPanel memiliki menu Terminal, jalankan {$scriptName} (atau jalankan composer install --no-dev di lokal sebelum zip bila shared hosting tidak mendukung composer).",
            ];
            $steps[] = [
                'title' => 'Salin isi public/ atau atur Document Root',
                'command' => "Document Root -> /home/USER/apps/{$app->slug}/public",
                'note' => 'Arahkan subdomain di menu Domains / Subdomains ke folder public/.',
            ];
        } else {
            $steps[] = [
                'title' => 'Pastikan index.html berada di root domain',
                'command' => "Document Root -> /home/USER/public_html ({$appUrl})",
                'note' => 'Untuk SPA (React/Vue), upload isi folder dist/ setelah npm run build dan tambahkan fallback rewrite ke index.html di .htaccess.',
            ];
        }

        if ($hasDb && ! $isStatic) {
            $steps[] = [
                'title' => 'Sinkronkan kredensial database',
                'command' => $isNode
                    ? 'Sesuaikan DB_* di Setup Node.js App'
                    : ($isPhpNative ? 'Impor berkas .sql melalui phpMyAdmin' : 'php artisan migrate --force'),
                'note' => 'Cocokkan nilai DB_DATABASE, DB_USERNAME, DB_PASSWORD dengan user dari MySQL Database Wizard.',
            ];
        }

        return [
            'title' => 'Panduan Deploy Shared Hosting (cPanel / DirectAdmin)',
            'prerequisites' => $prerequisites,
            'steps' => $steps,
        ];
    }

    private function dbName(Application $app): string
    {
        $dbVar = $app->environmentVariables()->where('key', 'DB_DATABASE')->first();

        return trim((string) ($dbVar?->value ?: $app->slug));
    }

    private function formatMarkdown(Application $app, string $verTag, string $target, array $guide): string
    {
        $lines = [
            "# {$guide['title']} — {$app->name} ({$verTag})",
            '',
            "- **Stack:** " . ($app->stack?->name ?: '-'),
            "- **Target:** " . ($target === 'shared_hosting' ? 'Shared Hosting' : 'VPS'),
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
