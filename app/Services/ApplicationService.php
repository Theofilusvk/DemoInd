<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

class ApplicationService
{
    public const MAX_APPS_PER_USER = 3;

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

        return $user->applications()->create($data)->refresh()->load($this->relations());
    }

    public function update(Application $app, array $data): Application
    {
        $app->update($data);
        return $app->refresh()->load($this->relations());
    }

    public function delete(Application $app): void
    {
        $app->delete();
    }
}
