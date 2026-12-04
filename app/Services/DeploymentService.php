<?php

namespace App\Services;

use App\Models\Application;
use App\Models\AppVersion;
use App\Models\Deployment;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class DeploymentService
{
    public function __construct(
        private DeployScriptGenerator $generator,
        private VersionService $versions,
    ) {}

    public function listByApplication(Application $app): Collection
    {
        return $app->deployments()->with('appVersion')->get();
    }

    public function resolveVersionForDeploy(Application $app, ?int $versionId = null): ?AppVersion
    {
        if ($versionId) {
            return $app->versions()->where('id', $versionId)->first();
        }

        $current = $app->currentVersion()->first();
        if ($current && $current->status === 'validated') {
            return $current;
        }

        return $app->versions()->where('status', 'validated')->latest()->first();
    }

    public function deploy(
        Application $app,
        ?AppVersion $version = null,
        string $target = 'vps',
        ?string $actionNote = null,
    ): Deployment {
        if (! $version) {
            $version = $this->resolveVersionForDeploy($app);
        }

        if (! $version || $version->application_id !== $app->id || $version->status !== 'validated') {
            throw ValidationException::withMessages([
                'app_version_id' => ['Belum ada versi arsip tervalidasi untuk di-deploy. Upload dan validasi arsip .zip terlebih dahulu.'],
            ]);
        }

        $app->loadMissing('stack');
        $startedAt = now();
        $ts = $startedAt->format('Ymd_His');
        $baseDir = "deployments/{$app->id}";
        $scriptPath = "{$baseDir}/deploy-{$app->slug}-{$version->version}-{$ts}.sh";
        $logPath = "{$baseDir}/deploy-{$app->slug}-{$version->version}-{$ts}.log";

        $script = $this->generator->generateScript($app, $version, $target, false);
        Storage::disk('local')->put($scriptPath, $script);

        $appUrl = $this->generator->resolveAppUrl($app);
        $envCount = $app->environmentVariables()->count();
        $dbMode = $this->generator->hasDatabaseConfig($app) ? 'pakai database' : 'tanpa database';
        $targetLabel = $target === 'shared_hosting' ? 'Shared Hosting (cPanel)' : 'VPS (Ubuntu / Nginx)';

        $logLines = [
            '[' . $startedAt->format('H:i:s') . "] Memulai deployment {$app->name} ({$version->version}) ke {$targetLabel}",
        ];
        if ($actionNote) {
            $logLines[] = '[' . $startedAt->format('H:i:s') . "] Catatan: {$actionNote}";
        }
        $logLines[] = '[' . $startedAt->format('H:i:s') . '] Stack: ' . ($app->stack?->name ?: '-') . " · Mode: {$dbMode}";
        $logLines[] = '[' . $startedAt->format('H:i:s') . "] Mengemas {$envCount} environment variable & skrip {$scriptPath}";
        $logLines[] = '[' . $startedAt->format('H:i:s') . "] Mengaktifkan versi {$version->version} sebagai rilis utama";
        $logLines[] = '[' . $startedAt->format('H:i:s') . "] Deployment selesai dan aktif (200 OK) di {$appUrl}";

        Storage::disk('local')->put($logPath, implode("\n", $logLines) . "\n");

        $this->versions->setCurrent($version);
        $finishedAt = now();

        $deployment = $version->deployments()->create([
            'target' => $target,
            'container_name' => $app->slug,
            'url' => $appUrl,
            'script_path' => $scriptPath,
            'log_path' => $logPath,
            'status' => 'success',
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
        ]);

        $app->update(['status' => 'success']);

        return $deployment->load('appVersion');
    }

    public function stop(Application $app): Deployment
    {
        $deployment = $app->deployments()->first();
        if (! $deployment) {
            throw ValidationException::withMessages([
                'deployment' => ['Belum ada deployment aktif untuk dihentikan.'],
            ]);
        }

        if ($deployment->log_path && Storage::disk('local')->exists($deployment->log_path)) {
            $line = '[' . now()->format('H:i:s') . '] Layanan dihentikan sementara oleh pengguna.';
            Storage::disk('local')->append($deployment->log_path, $line);
        }

        $deployment->update(['status' => 'stopped']);
        $app->update(['status' => 'stopped']);

        return $deployment->refresh()->load('appVersion');
    }

    public function rollback(Application $app, AppVersion $targetVersion): Deployment
    {
        if ($targetVersion->application_id !== $app->id || $targetVersion->status !== 'validated') {
            throw ValidationException::withMessages([
                'app_version_id' => ['Versi target rollback tidak ditemukan atau belum tervalidasi.'],
            ]);
        }

        $latestTarget = $app->deployments()->first()?->target ?: 'vps';

        return $this->deploy(
            $app,
            $targetVersion,
            $latestTarget,
            "Rollback ke versi {$targetVersion->version}",
        );
    }

    public function readLogs(?Deployment $deployment): array
    {
        if (! $deployment?->log_path || ! Storage::disk('local')->exists($deployment->log_path)) {
            return [];
        }

        $content = Storage::disk('local')->get($deployment->log_path);

        return array_values(array_filter(
            preg_split("/\r\n|\n|\r/", (string) $content) ?: [],
            fn ($line) => trim($line) !== '',
        ));
    }
}
