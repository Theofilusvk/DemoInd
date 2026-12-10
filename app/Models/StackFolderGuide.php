<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Override;

class StackFolderGuide extends Model
{
    protected $fillable = [
        'stack_id',
        'step_order',
        'path',
        'description',
        'is_required',
        'view_scope',
    ];

    public function appliesToViews(?array $views): bool
    {
        if (! $this->view_scope) {
            return true;
        }

        $selected = ! empty($views) ? array_map('strtolower', $views) : ['blade'];
        $scope = strtolower($this->view_scope);

        if ($scope === 'js') {
            return in_array('vue', $selected, true) || in_array('react', $selected, true);
        }

        return in_array($scope, $selected, true);
    }

    #[Override]
    protected function casts(): array
    {
        return
            [
                'step_order' => 'integer',
                'is_required' => 'boolean',
            ];
    }
    public function stack(): BelongsTo
    {
        return $this->belongsTo(Stack::class);
    }
}
