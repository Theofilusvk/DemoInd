<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DeploymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'app_version_id' => $this->app_version_id,
            'version' => $this->whenLoaded('appVersion', fn () => $this->appVersion?->version),
            'target' => $this->target,
            'url' => $this->url,
            'status' => $this->status,
            'has_script' => (bool) $this->script_path,
            'started_at' => $this->started_at,
            'finished_at' => $this->finished_at,
            'created_at' => $this->created_at,
        ];
    }
}
