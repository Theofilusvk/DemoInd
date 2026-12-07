<?php

namespace App\Services;

use App\Models\AppVersion;
use Illuminate\Support\Facades\Storage;

class EnvFileParser
{
    public function __construct(private FolderValidator $validator) {}

    public function parseFromVersion(AppVersion $version): array
    {
        if (! $version->extracted_path) {
            return ['source' => null, 'vars' => []];
        }

        $baseDir = Storage::disk('local')->path($version->extracted_path);
        if (! is_dir($baseDir)) {
            return ['source' => null, 'vars' => []];
        }

        $root = $this->validator->resolveRoot($baseDir);

        foreach (['.env', '.env.example'] as $candidate) {
            $path = $root . DIRECTORY_SEPARATOR . $candidate;
            if (is_file($path)) {
                return [
                    'source' => $candidate,
                    'vars' => $this->parseFile($path),
                ];
            }
        }

        return ['source' => null, 'vars' => []];
    }

    private function parseFile(string $path): array
    {
        $lines = preg_split("/\r\n|\n|\r/", (string) file_get_contents($path)) ?: [];
        $vars = [];
        $seen = [];

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '=')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            [$rawKey, $rawVal] = explode('=', $line, 2);
            $key = strtoupper(trim($rawKey));
            if (! preg_match('/^[A-Z][A-Z0-9_]*$/', $key) || isset($seen[$key])) {
                continue;
            }

            $value = trim($rawVal);
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"') && strlen($value) >= 2)
                || (str_starts_with($value, "'") && str_ends_with($value, "'") && strlen($value) >= 2)
            ) {
                $value = substr($value, 1, -1);
            }

            $seen[$key] = true;
            $vars[] = [
                'key' => $key,
                'value' => $value,
                'is_secret' => (bool) preg_match('/(PASSWORD|SECRET|KEY|TOKEN)/i', $key),
            ];
        }

        return $vars;
    }
}
