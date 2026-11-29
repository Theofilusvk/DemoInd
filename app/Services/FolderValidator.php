<?php

namespace App\Services;

use App\Models\AppVersion;
use App\Models\StackRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

class FolderValidator
{
    // Jalanin semua aturan stack ke folder hasil ekstrak ZIP
    public function validate(AppVersion $version): Collection
    {
        // Hapus hasil cek lama biar gak dobel klo divalidasi ulang
        $version->validationResults()->delete();

        $rules = $version->application->stack->rules;
        $root = $this->resolveRoot(Storage::disk('local')->path($version->extracted_path));
        $hasFailed = false;

        foreach ($rules as $rule) {
            $res = $this->checkRule($rule, $root, $version);

            // Klo lolos -> passed; klo gagal cek severity-nya (warning tetap boleh lanjut, error bikin gagal)
            $status = $res['passed']
                ? 'passed'
                : ($rule->severity === 'warning' ? 'warning' : 'failed');

            if ($status === 'failed') {
                $hasFailed = true;
            }

            $version->validationResults()->create([
                'stack_rule_id' => $rule->id,
                'status' => $status,
                'message' => $res['message'],
                'suggestion' => $res['suggestion'],
            ]);
        }

        // Update status versi: 'failed' klo ada min 1 error, 'validated' klo aman semua
        $version->update(['status' => $hasFailed ? 'failed' : 'validated']);

        return $version->validationResults()->with('stackRule')->get();
    }

    // Buat handle ZIP yg dibungkus 1 folder luar (misal my-laravel/artisan), biar validator tetap baca isi dalamnya
    private function resolveRoot(string $dir): string
    {
        $entries = array_values(array_diff(scandir($dir) ?: [], ['.', '..', '__MACOSX']));

        if (count($entries) === 1 && is_dir($dir . DIRECTORY_SEPARATOR . $entries[0])) {
            return $dir . DIRECTORY_SEPARATOR . $entries[0];
        }

        return $dir;
    }

    // Cek 1 aturan spesifik terhadap folder proyek atau ukuran ZIP
    private function checkRule(StackRule $rule, string $root, AppVersion $version): array
    {
        $target = trim($rule->value, '/');
        $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $target);

        $passed = match ($rule->rule_type) {
            'required_file' => is_file($full),
            'required_dir' => is_dir($full),
            'forbidden_path' => ! file_exists($full),
            'max_size_mb' => $version->size_kb <= ((int) $rule->value * 1024),
            default => true,
        };

        return [
            'passed' => $passed,
            'message' => $passed
                ? "Aturan {$rule->value} terpenuhi."
                : ($rule->message ?: "Melanggar aturan {$rule->value}."),
            'suggestion' => $passed
                ? null
                : ($rule->message ?: "Periksa kembali {$rule->value} di dalam ZIP."),
        ];
    }
}
