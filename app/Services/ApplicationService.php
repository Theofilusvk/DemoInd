<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ApplicationService
{
    public function listByUser(User $user): Collection
    {
        return $user->applications()->with(['stack', 'currentVersion'])->latest()->get();
    }

    public function create(User $user, array $data): Application
    {
        return $user->applications()->create($data)->refresh()->load(['stack', 'currentVersion']);
    }

    public function update(Application $app, array $data): Application
    {
        $app->update($data);
        return $app->refresh()->load(['stack', 'currentVersion']);
    }

    public function delete(Application $app): void
    {
        $app->delete();
    }
}
