<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Application extends Model
{
    protected $fillable = [
        'user_id',
        'stack_id',
        'laravel_views',
        'name',
        'slug',
        'description',
        'subdomain',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'laravel_views' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stack(): BelongsTo
    {
        return $this->belongsTo(Stack::class);
    }

    public function environmentVariables(): HasMany
    {
        return $this->hasMany(EnvironmentVariable::class);
    }

    public function databases(): HasMany
    {
        return $this->hasMany(ApplicationDatabase::class);
    }

    public function resolvedLaravelViews(): array
    {
        $this->loadMissing('stack');
        if ($this->stack?->slug !== 'laravel') {
            return [];
        }

        $allowed = ['blade', 'vue', 'react'];
        $views = array_values(array_unique(array_intersect(
            array_map('strtolower', is_array($this->laravel_views) ? $this->laravel_views : []),
            $allowed,
        )));

        return $views !== [] ? $views : ['blade'];
    }

    public function usesJsFrontend(): bool
    {
        $views = $this->resolvedLaravelViews();

        return in_array('vue', $views, true) || in_array('react', $views, true);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AppVersion::class)->latest();
    }

    public function currentVersion(): HasOne
    {
        return $this->hasOne(AppVersion::class)->where('is_current', true);
    }

    public function deployments(): HasManyThrough
    {
        return $this->hasManyThrough(Deployment::class, AppVersion::class)->latest('deployments.id');
    }
}
