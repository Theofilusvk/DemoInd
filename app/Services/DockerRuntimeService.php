<?php

namespace App\Services;

use App\Models\Application;
use App\Models\AppVersion;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DockerRuntimeService
{
    public function isEnabled(): bool
    {
        return (bool) config('services.docker.enabled', true);
    }

    public function resolveHostPort(Application $app): int
    {
        $basePort = (int) config('services.docker.base_port', 9000);

        return $basePort + (int) $app->id;
    }

    public function resolveContainerName(Application $app): string
    {
        $slugPart = preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) ($app->slug ?: 'app'))) ?? 'app';
        $slugPart = trim(Str::limit(trim($slugPart, '-'), 28, ''), '-') ?: 'app';

        return "demoind-app-{$app->id}-{$slugPart}";
    }

    public function resolveImageTag(Application $app): string
    {
        return "demoind-app-{$app->id}:latest";
    }

    public function resolveAppUrl(Application $app): string
    {
        $publicHost = trim((string) config('services.docker.public_host', 'localhost')) ?: 'localhost';

        return "http://{$publicHost}:{$this->resolveHostPort($app)}";
    }

    public function deployContainer(
        Application $app,
        AppVersion $version,
        string $dockerfileContent,
        string $envFileContent,
    ): array {
        $app->loadMissing('stack');
        $containerName = $this->resolveContainerName($app);
        $imageTag = $this->resolveImageTag($app);
        $hostPort = $this->resolveHostPort($app);
        $url = $this->resolveAppUrl($app);
        $containerPort = $app->stack?->slug === 'nodejs' ? 3000 : 80;
        $logs = [];

        $extractedRel = trim((string) $version->extracted_path);
        $workDir = $extractedRel !== '' ? Storage::disk('local')->path($extractedRel) : '';

        if ($workDir !== '' && is_dir($workDir)) {
            file_put_contents($workDir . DIRECTORY_SEPARATOR . 'Dockerfile', $dockerfileContent);
            file_put_contents($workDir . DIRECTORY_SEPARATOR . '.env', $envFileContent);
        }

        if (! $this->isEnabled()) {
            $logs[] = '[Docker] Mode uji aktif. Dockerfile & .env siap.';

            return [
                'executed' => false,
                'status' => 'success',
                'container_name' => $containerName,
                'image_tag' => $imageTag,
                'host_port' => $hostPort,
                'url' => $url,
                'logs' => $logs,
                'error' => null,
            ];
        }

        if ($workDir === '' || ! is_dir($workDir)) {
            return [
                'executed' => true,
                'status' => 'failed',
                'container_name' => $containerName,
                'image_tag' => $imageTag,
                'host_port' => $hostPort,
                'url' => $url,
                'logs' => ['[Docker] Gagal: folder ekstrak tidak ditemukan.'],
                'error' => 'Folder ekstrak arsip tidak ditemukan.',
            ];
        }

        $binary = (string) config('services.docker.binary', 'docker');
        $buildTimeout = max(60, (int) config('services.docker.build_timeout', 300));

        $daemonCheck = Process::timeout(10)->run([$binary, 'info', '--format', '{{.ServerVersion}}']);
        if ($daemonCheck->failed()) {
            $err = trim($daemonCheck->errorOutput() ?: $daemonCheck->output()) ?: 'Docker Engine tidak merespons.';
            $logs[] = "[Docker] Gagal: Docker Engine belum aktif ({$err})";

            return [
                'executed' => true,
                'status' => 'failed',
                'container_name' => $containerName,
                'image_tag' => $imageTag,
                'host_port' => $hostPort,
                'url' => $url,
                'logs' => $logs,
                'error' => 'Docker Engine di server belum aktif.',
            ];
        }

        $logs[] = "[Docker] Build image {$imageTag}...";
        $buildRes = Process::path($workDir)->timeout($buildTimeout)->run([$binary, 'build', '-t', $imageTag, '.']);
        $buildLines = $this->tailLines($buildRes->output() . "\n" . $buildRes->errorOutput(), 15);
        foreach ($buildLines as $line) {
            $logs[] = "[Build] {$line}";
        }

        if ($buildRes->failed()) {
            return [
                'executed' => true,
                'status' => 'failed',
                'container_name' => $containerName,
                'image_tag' => $imageTag,
                'host_port' => $hostPort,
                'url' => $url,
                'logs' => $logs,
                'error' => 'Build image Docker gagal. Cek log build.',
            ];
        }

        Process::timeout(15)->run([$binary, 'rm', '-f', $containerName]);

        $logs[] = "[Docker] Jalankan container {$containerName} (port {$hostPort}:{$containerPort})";
        $runRes = Process::path($workDir)->timeout(30)->run([
            $binary, 'run', '-d',
            '--name', $containerName,
            '--restart', 'unless-stopped',
            '--cpus=0.5',
            '--memory=512m',
            '--add-host=host.docker.internal:host-gateway',
            '-p', "{$hostPort}:{$containerPort}",
            '--env-file', '.env',
            $imageTag,
        ]);

        if ($runRes->failed()) {
            $err = trim($runRes->errorOutput() ?: $runRes->output()) ?: 'Container gagal dijalankan.';
            $logs[] = "[Docker] Gagal: {$err}";

            return [
                'executed' => true,
                'status' => 'failed',
                'container_name' => $containerName,
                'image_tag' => $imageTag,
                'host_port' => $hostPort,
                'url' => $url,
                'logs' => $logs,
                'error' => "Gagal menjalankan container: {$err}",
            ];
        }

        if ($app->stack?->slug === 'laravel' && $app->databases()->exists()) {
            $migrateRes = Process::timeout(30)->run([
                $binary, 'exec', $containerName, 'php', 'artisan', 'migrate', '--force',
            ]);
            if ($migrateRes->successful()) {
                $logs[] = '[Laravel] Migrasi DB selesai.';
            } else {
                $logs[] = '[Laravel] Peringatan: migrasi DB gagal/dilewati.';
            }
        }

        $logs[] = "[Docker] Container aktif: {$url}";

        return [
            'executed' => true,
            'status' => 'success',
            'container_name' => $containerName,
            'image_tag' => $imageTag,
            'host_port' => $hostPort,
            'url' => $url,
            'logs' => $logs,
            'error' => null,
        ];
    }

    public function stopContainer(Application $app, ?string $containerName = null): array
    {
        $name = $containerName ?: $this->resolveContainerName($app);

        if (! $this->isEnabled()) {
            return ['stopped' => true, 'container_name' => $name];
        }

        $binary = (string) config('services.docker.binary', 'docker');
        Process::timeout(15)->run([$binary, 'stop', $name]);
        Process::timeout(15)->run([$binary, 'rm', '-f', $name]);

        return ['stopped' => true, 'container_name' => $name];
    }

    public function inspectContainer(Application $app, ?string $containerName = null): array
    {
        $name = $containerName ?: $this->resolveContainerName($app);
        $url = $this->resolveAppUrl($app);
        $hostPort = $this->resolveHostPort($app);

        if (! $this->isEnabled()) {
            return [
                'docker_enabled' => false,
                'docker_online' => false,
                'running' => $app->status === 'success',
                'state' => $app->status === 'success' ? 'running' : ($app->status ?: 'stopped'),
                'container_name' => $name,
                'url' => $url,
                'host_port' => $hostPort,
                'container_logs' => [],
            ];
        }

        $binary = (string) config('services.docker.binary', 'docker');
        $daemonCheck = Process::timeout(5)->run([$binary, 'info', '--format', '{{.ServerVersion}}']);
        if ($daemonCheck->failed()) {
            return [
                'docker_enabled' => true,
                'docker_online' => false,
                'running' => false,
                'state' => 'daemon_offline',
                'container_name' => $name,
                'url' => $url,
                'host_port' => $hostPort,
                'container_logs' => [],
            ];
        }

        $inspectRes = Process::timeout(8)->run([$binary, 'inspect', '--format', '{{.State.Status}}', $name]);
        if ($inspectRes->failed()) {
            return [
                'docker_enabled' => true,
                'docker_online' => true,
                'running' => false,
                'state' => 'not_created',
                'container_name' => $name,
                'url' => $url,
                'host_port' => $hostPort,
                'container_logs' => [],
            ];
        }

        $state = trim($inspectRes->output()) ?: 'unknown';
        $running = $state === 'running';

        $logsRes = Process::timeout(8)->run([$binary, 'logs', '--tail', '40', $name]);
        $containerLogs = $this->tailLines($logsRes->output() . "\n" . $logsRes->errorOutput(), 40);

        return [
            'docker_enabled' => true,
            'docker_online' => true,
            'running' => $running,
            'state' => $state,
            'container_name' => $name,
            'url' => $url,
            'host_port' => $hostPort,
            'container_logs' => $containerLogs,
        ];
    }

    private function tailLines(string $raw, int $limit): array
    {
        $lines = array_values(array_filter(
            preg_split("/\r\n|\n|\r/", $raw) ?: [],
            fn ($line) => trim($line) !== '',
        ));

        return count($lines) > $limit ? array_slice($lines, -$limit) : $lines;
    }
}
