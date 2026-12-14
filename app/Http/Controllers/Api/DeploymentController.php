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
use App\Services\DockerRuntimeService;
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
        private DockerRuntimeService $dockerRuntime,
    ) {}

    public function index(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $list = $this->deployments->listByApplication($application);
        $list->each(function ($dep) {
            $dep->setAttribute('log_lines', $this->deployments->readLogs($dep));
        });

        return $this->ok([
            'items' => DeploymentResource::collection($list),
            'latest_logs' => $list->first()?->getAttribute('log_lines') ?? [],
        ], 'Daftar riwayat deployment');
    }

    public function store(DeploymentRequest $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $data = $request->validated();
        $version = ! empty($data['app_version_id'])
            ? AppVersion::find($data['app_version_id'])
            : null;
        $useDatabase = array_key_exists('use_database', $data) ? (bool) $data['use_database'] : null;
        $dbEngine = $data['db_engine'] ?? null;

        try {
            $deployment = $this->deployments->deploy(
                $application,
                $version,
                'docker',
                null,
                $useDatabase,
                $dbEngine,
            );
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage(), 422);
        } catch (PDOException $e) {
            return $this->fail('Gagal terhubung ke server database saat provisioning otomatis: ' . $e->getMessage(), 503);
        }

        $logs = $this->deployments->readLogs($deployment);

        if ($deployment->status !== 'success') {
            return response()->json([
                'success' => false,
                'message' => 'Build atau start container Docker gagal. Periksa log deployment untuk detail.',
                'data' => [
                    'deployment' => new DeploymentResource($deployment),
                    'logs' => $logs,
                ],
            ], 422);
        }

        return $this->ok([
            'deployment' => new DeploymentResource($deployment),
            'logs' => $logs,
        ], 'Deployment berhasil dijalankan di Docker Engine Server', 201);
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
        ], 'Container aplikasi berhasil dihentikan');
    }

    public function guide(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $versionId = $request->query('version_id') ? (int) $request->query('version_id') : null;
        $version = $this->deployments->resolveVersionForDeploy($application, $versionId);

        $application->loadMissing('stack');
        $guideData = $this->generator->generateGuide($application, $version, 'docker');
        $dockerfilePreview = $this->generator->generateDockerfile($application, $version);

        return $this->ok([
            'application_id' => $application->id,
            'version' => $version?->version ?: 'latest',
            'stack_slug' => $application->stack?->slug ?: 'default',
            'stack_name' => $application->stack?->name ?: 'Custom',
            'has_database' => $this->generator->hasDatabaseConfig($application),
            'target' => 'docker',
            'app_url' => $this->dockerRuntime->resolveAppUrl($application),
            'container_name' => $this->dockerRuntime->resolveContainerName($application),
            'dockerfile_preview' => $dockerfilePreview,
            'guides' => [
                'docker' => $guideData['docker'],
            ],
        ], 'Informasi runtime Docker Engine aplikasi');
    }

    public function downloadScript(Request $request, Application $application): Response|JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $versionId = $request->query('version_id') ? (int) $request->query('version_id') : null;
        $version = $this->deployments->resolveVersionForDeploy($application, $versionId);

        $content = $this->generator->generateScript($application, $version, 'docker', false);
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

        $versionId = $request->query('version_id') ? (int) $request->query('version_id') : null;
        $version = $this->deployments->resolveVersionForDeploy($application, $versionId);

        $guideData = $this->generator->generateGuide($application, $version, 'docker');
        $filename = "deploy-guide-{$application->slug}-docker.md";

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

    public function databaseStatus(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        return $this->ok($this->dbProvisioner->status($application), 'Status penyediaan database aplikasi');
    }

    public function runtimeStatus(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $latest = $application->deployments()->first();

        return $this->ok(
            $this->dockerRuntime->inspectContainer($application, $latest?->container_name),
            'Status runtime Docker container aplikasi',
        );
    }
}
