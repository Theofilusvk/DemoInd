<?php

namespace App\Services;

use App\Models\AppVersion;
use App\Models\StackRule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;

class FolderValidator
{
    public function validate(AppVersion $version): Collection
    {
        $version->validationResults()->delete();

        $rules = $version->application->stack->rules;
        $root = $this->resolveRoot(Storage::disk('local')->path($version->extracted_path));
        $hasFailed = false;

        foreach ($rules as $rule) {
            $res = $this->checkRule($rule, $root, $version);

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

        $version->update(['status' => $hasFailed ? 'failed' : 'validated']);

        return $version->validationResults()->with('stackRule')->get();
    }

    public function resolveRoot(string $dir): string
    {
        $entries = array_values(array_diff(scandir($dir) ?: [], ['.', '..', '__MACOSX']));

        if (count($entries) === 1 && is_dir($dir . DIRECTORY_SEPARATOR . $entries[0])) {
            return $dir . DIRECTORY_SEPARATOR . $entries[0];
        }

        return $dir;
    }

    private function checkRule(StackRule $rule, string $root, AppVersion $version): array
    {
        if ($rule->rule_type === 'max_size_mb') {
            $passed = $version->size_kb <= ((int) $rule->value * 1024);

            return [
                'passed' => $passed,
                'message' => $passed
                    ? "Ukuran arsip sesuai batas maksimal {$rule->value} MB."
                    : ($rule->message ?: "Ukuran zip melebihi batas {$rule->value} MB."),
                'suggestion' => $passed
                    ? null
                    : ($rule->message ?: "Kurangi ukuran file aset/dependensi hingga <= {$rule->value} MB."),
            ];
        }

        $candidates = array_values(array_filter(array_map(
            fn ($item) => trim($item, '/ '),
            explode('|', (string) $rule->value),
        )));

        if ($rule->rule_type === 'forbidden_path') {
            $matched = $this->findMatchedPath($root, $candidates, 'any');
            $passed = $matched === null;

            return [
                'passed' => $passed,
                'message' => $passed
                    ? "Aturan pengecualian {$rule->value} terpenuhi."
                    : ($rule->message ?: "Path {$matched} terdeteksi di dalam arsip."),
                'suggestion' => $passed
                    ? null
                    : ($rule->message ?: "Hapus {$matched} sebelum mengompres arsip .zip."),
            ];
        }

        $mode = $rule->rule_type === 'required_dir' ? 'dir_or_entry' : 'file';
        $matched = $this->findMatchedPath($root, $candidates, $mode);
        $passed = $matched !== null;

        return [
            'passed' => $passed,
            'message' => $passed
                ? (str_contains((string) $rule->value, '*') || count($candidates) > 1
                    ? "Entry terdeteksi: {$matched}."
                    : "Aturan {$rule->value} terpenuhi.")
                : ($rule->message ?: "Syarat {$rule->value} belum ditemukan."),
            'suggestion' => $passed
                ? null
                : ($rule->message ?: "Pastikan {$rule->value} tersedia di dalam arsip .zip."),
        ];
    }

    private function findMatchedPath(string $root, array $candidates, string $mode): ?string
    {
        foreach ($candidates as $pattern) {
            $fsPattern = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $pattern);
            $hits = str_contains($pattern, '*') ? (glob($fsPattern) ?: []) : [$fsPattern];

            foreach ($hits as $hit) {
                $exists = match ($mode) {
                    'file' => is_file($hit),
                    'dir_or_entry' => is_dir($hit) || (count($candidates) > 1 && is_file($hit)),
                    default => file_exists($hit),
                };

                if ($exists) {
                    return ltrim(str_replace([$root . DIRECTORY_SEPARATOR, '\\'], ['', '/'], $hit), '/');
                }
            }
        }

        return null;
    }
}
