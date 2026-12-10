<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DeploymentRequest;
use App\Http\Resources\DeploymentResource;
use App\Models\Application;
use App\Models\AppVersion;
use App\Services\DatabaseProvisionerService;
use App\Services\DeploymentService;
use App\Services\DeployScriptGenerator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PDOException;
use RuntimeException;

class DeploymentController extends Controller
{
    public function __construct(
        private DeploymentService $deployments,
        private DeployScriptGenerator $generator,
        private DatabaseProvisionerService $dbProvisioner,
    ) {}

    public function index(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $list = $this->deployments->listByApplication($application);

        return $this->ok([
            'items' => DeploymentResource::collection($list),
            'latest_logs' => $this->deployments->readLogs($list->first()),
        ], 'Daftar riwayat deployment');
    }

    public function store(DeploymentRequest $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $data = $request->validated();
        $target = $data['target'] ?? 'vps';
        $version = ! empty($data['app_version_id'])
            ? AppVersion::find($data['app_version_id'])
            : null;

        $deployment = $this->deployments->deploy($application, $version, $target);

        return $this->ok([
            'deployment' => new DeploymentResource($deployment),
            'logs' => $this->deployments->readLogs($deployment),
        ], 'Deployment berhasil dijalankan', 201);
    }

    public function stop(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $deployment = $this->deployments->stop($application);

        return $this->ok([
            'deployment' => new DeploymentResource($deployment),
            'logs' => $this->deployments->readLogs($deployment),
        ], 'Aplikasi berhasil dihentikan');
    }

    public function rollback(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $validated = $request->validate([
            'app_version_id' => ['required', 'integer', 'exists:app_versions,id'],
        ]);

        $targetVersion = AppVersion::findOrFail($validated['app_version_id']);
        $deployment = $this->deployments->rollback($application, $targetVersion);

        return $this->ok([
            'deployment' => new DeploymentResource($deployment),
            'logs' => $this->deployments->readLogs($deployment),
        ], "Rollback ke {$targetVersion->version} berhasil");
    }

    public function guide(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $target = $this->normalizeTarget($request->query('target'));
        $versionId = $request->query('version_id') ? (int) $request->query('version_id') : null;
        $version = $this->deployments->resolveVersionForDeploy($application, $versionId);

        $application->loadMissing('stack');
        $guideData = $this->generator->generateGuide($application, $version, $target);
        $scriptPreview = $this->generator->generateScript($application, $version, $target, true);
        $dockerfilePreview = $this->generator->generateDockerfile($application, $version);

        return $this->ok([
            'application_id' => $application->id,
            'version' => $version?->version ?: 'v1.0.0',
            'stack_slug' => $application->stack?->slug ?: 'default',
            'stack_name' => $application->stack?->name ?: 'Custom',
            'has_database' => $this->generator->hasDatabaseConfig($application),
            'target' => $target,
            'script_filename' => $this->generator->scriptFilename($application, $version),
            'script_preview' => $scriptPreview,
            'dockerfile_preview' => $dockerfilePreview,
            'guides' => [
                'vps' => $guideData['vps'],
                'shared_hosting' => $guideData['shared_hosting'],
            ],
        ], 'Panduan dan skrip deploy aplikasi');
    }

    public function downloadScript(Request $request, Application $application): Response|JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $target = $this->normalizeTarget($request->query('target'));
        $versionId = $request->query('version_id') ? (int) $request->query('version_id') : null;
        $version = $this->deployments->resolveVersionForDeploy($application, $versionId);

        $content = $this->generator->generateScript($application, $version, $target, false);
        $filename = $this->generator->scriptFilename($application, $version);

        return response($content, 200, [
            'Content-Type' => 'text/x-shellscript; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function downloadGuide(Request $request, Application $application): Response|JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $target = $this->normalizeTarget($request->query('target'));
        $versionId = $request->query('version_id') ? (int) $request->query('version_id') : null;
        $version = $this->deployments->resolveVersionForDeploy($application, $versionId);

        $guideData = $this->generator->generateGuide($application, $version, $target);
        $filename = "deploy-guide-{$application->slug}-{$target}.md";

        return response($guideData['markdown'], 200, [
            'Content-Type' => 'text/markdown; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function downloadDockerfile(Request $request, Application $application): Response|JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $versionId = $request->query('version_id') ? (int) $request->query('version_id') : null;
        $version = $this->deployments->resolveVersionForDeploy($application, $versionId);
        $content = $this->generator->generateDockerfile($application, $version);

        return response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="Dockerfile"',
        ]);
    }

    public function provisionDatabase(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $validated = $request->validate([
            'engine' => ['sometimes', 'in:mysql,pgsql'],
            'database_name' => ['nullable', 'string', 'max:48', 'regex:/^[a-zA-Z0-9_-]+$/'],
        ]);
        $engine = $validated['engine'] ?? 'mysql';
        $requestedDbName = $validated['database_name'] ?? null;

        try {
            $result = $this->dbProvisioner->provision($application, $engine, $requestedDbName);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 422);
        } catch (PDOException $e) {
            return $this->fail('Gagal terhubung ke server database: ' . $e->getMessage(), 503);
        }

        $engineLabel = $engine === 'pgsql' ? 'PostgreSQL' : 'MySQL';

        return $this->ok(
            $result,
            "User database {$result['username']} dan database {$result['database']} ({$engineLabel}) berhasil dibuat secara terisolasi.",
            201,
        );
    }

    public function databaseStatus(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        return $this->ok($this->dbProvisioner->status($application), 'Status penyediaan database aplikasi');
    }

    private function normalizeTarget(?string $target): string
    {
        return $target === 'shared_hosting' ? 'shared_hosting' : 'vps';
    }
}
