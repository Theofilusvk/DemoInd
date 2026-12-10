<?php

namespace App\Services;

use App\Models\Stack;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

class StackTemplateService
{
    public function generateZip(Stack $stack, ?string $appName = null): array
    {
        $stack->loadMissing(['folderGuides', 'rules']);

        $rootSlug = Str::slug($appName ?: "proyek-{$stack->slug}") ?: "proyek-{$stack->slug}";
        $filename = "template-{$stack->slug}-{$rootSlug}.zip";
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'demoind_tpl_' . Str::uuid() . '.zip';

        $zip = new ZipArchive;
        if ($zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Gagal membuat arsip template ZIP.');
        }

        $dirs = [];
        $files = [];

        foreach ($stack->folderGuides as $guide) {
            $raw = trim((string) $guide->path);
            if ($raw === '') {
                continue;
            }
            if (str_ends_with($raw, '/')) {
                $dirs[trim($raw, '/')] = true;
            } else {
                $files[ltrim($raw, '/')] = true;
            }
        }

        foreach ($stack->rules as $rule) {
            $val = trim((string) $rule->value, '/');
            if ($val === '') {
                continue;
            }
            if ($rule->rule_type === 'required_dir') {
                $dirs[$val] = true;
            } elseif ($rule->rule_type === 'required_file') {
                $files[$val] = true;
            }
        }

        foreach (array_keys($dirs) as $dir) {
            $zip->addEmptyDir("{$rootSlug}/{$dir}");
            $zip->addFromString("{$rootSlug}/{$dir}/.gitkeep", '');
        }

        foreach (array_keys($files) as $filePath) {
            $parent = dirname($filePath);
            if ($parent !== '.' && $parent !== '') {
                $zip->addEmptyDir("{$rootSlug}/{$parent}");
            }
            $zip->addFromString(
                "{$rootSlug}/{$filePath}",
                $this->starterContent($filePath, $stack, $rootSlug),
            );
        }

        $zip->addFromString("{$rootSlug}/README-DEMOIN.txt", $this->buildReadme($stack, $rootSlug));
        $zip->close();

        return [
            'path' => $tmpPath,
            'filename' => $filename,
        ];
    }

    private function starterContent(string $filePath, Stack $stack, string $rootSlug): string
    {
        return match ($filePath) {
            'artisan' => "#!/usr/bin/env php\n<?php\n// CLI artisan Laravel.\n",
            'composer.json' => json_encode([
                'name' => "demoind/{$rootSlug}",
                'type' => 'project',
                'require' => ['php' => '^8.3', 'laravel/framework' => '^11.0'],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
            '.env.example' => $this->envExampleContent($stack->slug, $rootSlug),
            'public/index.php' => "<?php\n// Entry point publik aplikasi.\n",
            'index.html' => "<!doctype html>\n<html lang=\"id\">\n<head><meta charset=\"utf-8\"><title>{$rootSlug}</title></head>\n<body><div id=\"app\"><h1>{$rootSlug}</h1></div></body>\n</html>\n",
            'package.json' => json_encode([
                'name' => $rootSlug,
                'version' => '1.0.0',
                'private' => true,
                'scripts' => $stack->slug === 'nodejs'
                    ? ['start' => 'node src/index.js']
                    : ['dev' => 'vite', 'build' => 'vite build'],
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n",
            'vite.config.js' => "export default {};\n",
            'src/index.js' => "const port = process.env.PORT || 3000;\nconsole.log(`Server listening on \${port}`);\n",
            'src/main.js' => "console.log('App entry point');\n",
            'src/main.jsx' => "console.log('React entry point');\n",
            'css/style.css' => "body { font-family: system-ui, sans-serif; margin: 2rem; }\n",
            'js/app.js' => "console.log('Static site ready');\n",
            default => "// Placeholder {$filePath} untuk stack {$stack->name}\n",
        };
    }

    private function envExampleContent(string $slug, string $rootSlug): string
    {
        if ($slug === 'nodejs') {
            return "PORT=3000\nNODE_ENV=production\n";
        }

        return implode("\n", [
            "APP_NAME=\"{$rootSlug}\"",
            'APP_KEY=',
            "APP_URL=https://{$rootSlug}.domain.com",
            'DB_HOST=127.0.0.1',
            'DB_PORT=3306',
            'DB_DATABASE=' . str_replace('-', '_', $rootSlug),
            'DB_USERNAME=',
            'DB_PASSWORD=',
        ]) . "\n";
    }

    private function buildReadme(Stack $stack, string $rootSlug): string
    {
        $requiredFiles = $stack->rules->where('rule_type', 'required_file')->pluck('value')->all();
        $requiredDirs = $stack->rules->where('rule_type', 'required_dir')->pluck('value')->all();
        $forbidden = $stack->rules->where('rule_type', 'forbidden_path')->map(
            fn ($r) => "{$r->value} ({$r->severity})"
        )->all();
        $maxSize = $stack->rules->firstWhere('rule_type', 'max_size_mb')?->value ?: '50';

        $hasForbidden = count($forbidden) > 0;
        $stepTwoText = $hasForbidden
            ? '2. Perhatikan daftar path yang dikecualikan/disarankan di atas agar ukuran arsip ringan.'
            : '2. Pastikan seluruh file wajib sudah tersedia di root folder template.';

        $lines = [
            "Template Struktur Folder {$stack->name} — DemoInd",
            str_repeat('=', 48),
            "Proyek : {$rootSlug}",
            'Stack  : ' . ($stack->description ?: $stack->name),
            '',
            'File Wajib di Root:',
            count($requiredFiles) > 0 ? '- ' . implode("\n- ", $requiredFiles) : '- (tidak ada)',
            '',
            'Folder Wajib:',
            count($requiredDirs) > 0 ? '- ' . implode("/\n- ", $requiredDirs) . '/' : '- (tidak ada)',
            '',
            'Path Dilarang / Dikecualikan:',
            $hasForbidden ? '- ' . implode("\n- ", $forbidden) : '- (tidak ada)',
            '',
            "Batas Ukuran ZIP Maksimal: {$maxSize} MB",
            '',
            'Cara Pakai (3 Langkah):',
            '1. Salin kode proyek Anda ke dalam struktur folder template ini.',
            $stepTwoText,
            '3. Kompres folder proyek menjadi .zip lalu unggah pada Langkah 4 Submission DemoInd.',
        ];

        return implode("\n", $lines) . "\n";
    }
}
