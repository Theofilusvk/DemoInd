<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Stack;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    public const MAX_APPS_PER_USER = 3;

    public function __construct(
        private DatabaseProvisionerService $dbProvisioner,
        private DockerRuntimeService $dockerRuntime,
    ) {}

    private function relations(): array
    {
        return [
            'stack',
            'currentVersion',
            'versions' => fn ($q) => $q->where('status', 'validated')->latest(),
        ];
    }

    public function listByUser(User $user): Collection
    {
        return $user->applications()->with($this->relations())->latest()->get();
    }

    public function create(User $user, array $data): Application
    {
        if ($user->applications()->count() >= self::MAX_APPS_PER_USER) {
            throw ValidationException::withMessages([
                'quota' => ['Batas kuota akun tercapai: maksimal 3 aplikasi per akun. Hapus aplikasi draft atau lama terlebih dahulu.'],
            ]);
        }

        $data = $this->normalizeLaravelViews($data);

        return $user->applications()->create($data)->refresh()->load($this->relations());
    }

    public function update(Application $app, array $data): Application
    {
        $data = $this->normalizeLaravelViews($data, $app);
        $app->update($data);

        return $app->refresh()->load($this->relations());
    }

    public function delete(Application $app): void
    {
        $this->dockerRuntime->stopContainer($app);
        $this->dbProvisioner->revokeForApplication($app);
        $app->delete();
    }

    private function normalizeLaravelViews(array $data, ?Application $existing = null): array
    {
        $stackId = $data['stack_id'] ?? $existing?->stack_id;
        $stack = $stackId ? Stack::find($stackId) : null;

        if ($stack?->slug === 'laravel') {
            $views = $data['laravel_views'] ?? $existing?->laravel_views ?? ['blade'];
            $allowed = ['blade', 'vue', 'react'];
            $clean = array_values(array_unique(array_intersect(
                array_map('strtolower', is_array($views) ? $views : []),
                $allowed,
            )));
            $data['laravel_views'] = $clean !== [] ? $clean : ['blade'];
        } else {
            $data['laravel_views'] = null;
        }

        return $data;
    }
}
