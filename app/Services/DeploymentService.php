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
        private DatabaseProvisionerService $dbProvisioner,
        private DockerRuntimeService $dockerRuntime,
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
        string $target = 'docker',
        ?string $actionNote = null,
        ?bool $useDatabase = null,
        ?string $dbEngine = null,
    ): Deployment {
        if (! $version) {
            $version = $this->resolveVersionForDeploy($app);
        }

        if (! $version || $version->application_id !== $app->id || $version->status !== 'validated') {
            throw ValidationException::withMessages([
                'app_version_id' => ['Belum ada arsip tervalidasi untuk di-deploy. Upload dan validasi arsip .zip terlebih dahulu.'],
            ]);
        }

        $target = 'docker';
        $app->loadMissing('stack');
        $startedAt = now();
        $ts = $startedAt->format('Ymd_His');
        $baseDir = "deployments/{$app->id}";
        $scriptPath = "{$baseDir}/deploy-{$app->slug}-{$ts}.sh";
        $dockerfilePath = "{$baseDir}/Dockerfile";
        $logPath = "{$baseDir}/deploy-{$app->slug}-{$ts}.log";

        $logLines = [
            '[' . $startedAt->format('Y-m-d H:i:s') . "] Mulai deploy {$app->name} ({$version->original_name})",
        ];
        if ($actionNote) {
            $logLines[] = '[' . $startedAt->format('Y-m-d H:i:s') . "] Catatan: {$actionNote}";
        }

        // Auto-provision 1 user & 1 DB terisolasi di backend (idempoten, anti-spam)
        $latestDb = $app->databases()->latest('id')->first();
        $shouldProvisionDb = $useDatabase === true || ($useDatabase === null && $latestDb !== null);

        if ($shouldProvisionDb) {
            $engine = in_array($dbEngine, ['mysql', 'pgsql'], true)
                ? $dbEngine
                : ($latestDb?->engine ?: 'mysql');

            $provisioned = $this->dbProvisioner->provision($app, $engine);
            $logLines[] = '[' . now()->format('Y-m-d H:i:s') . "] DB {$engine} siap: {$provisioned['database']} (user: {$provisioned['username']})";
        }

        $script = $this->generator->generateScript($app, $version, 'docker', false);
        $dockerfile = $this->generator->generateDockerfile($app, $version);
        $envFileContent = $this->generator->buildEnvFileContent($app, true, false);
        Storage::disk('local')->put($scriptPath, $script);
        Storage::disk('local')->put($dockerfilePath, $dockerfile);

        $envCount = $app->environmentVariables()->count();
        $dbMode = $this->generator->hasDatabaseConfig($app) ? 'aktif' : 'nonaktif';
        $logLines[] = '[' . now()->format('Y-m-d H:i:s') . '] Stack: ' . ($app->stack?->name ?: '-') . " | DB: {$dbMode}";
        $logLines[] = '[' . now()->format('Y-m-d H:i:s') . "] Env ({$envCount}) & Dockerfile siap";

        $runtimeResult = $this->dockerRuntime->deployContainer($app, $version, $dockerfile, $envFileContent);
        foreach ($runtimeResult['logs'] as $rtLine) {
            $logLines[] = '[' . now()->format('Y-m-d H:i:s') . "] {$rtLine}";
        }

        $status = $runtimeResult['status'] === 'success' ? 'success' : 'failed';
        if ($status === 'success') {
            $logLines[] = '[' . now()->format('Y-m-d H:i:s') . "] Deploy berhasil (200 OK): {$runtimeResult['url']}";
            $this->versions->setCurrent($version);
        } else {
            $logLines[] = '[' . now()->format('Y-m-d H:i:s') . '] Gagal: ' . ($runtimeResult['error'] ?? 'Container gagal jalan.');
        }

        Storage::disk('local')->put($logPath, implode("\n", $logLines) . "\n");

        $finishedAt = now();

        $deployment = $version->deployments()->create([
            'target' => $target,
            'container_name' => $runtimeResult['container_name'],
            'url' => $runtimeResult['url'],
            'script_path' => $scriptPath,
            'log_path' => $logPath,
            'status' => $status,
            'started_at' => $startedAt,
            'finished_at' => $finishedAt,
        ]);

        $app->update(['status' => $status]);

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

        $this->dockerRuntime->stopContainer($app, $deployment->container_name);

        if ($deployment->log_path && Storage::disk('local')->exists($deployment->log_path)) {
            $line = '[' . now()->format('Y-m-d H:i:s') . '] Container dihentikan.';
            Storage::disk('local')->append($deployment->log_path, $line);
        }

        $deployment->update(['status' => 'stopped']);
        $app->update(['status' => 'stopped']);

        return $deployment->refresh()->load('appVersion');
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
