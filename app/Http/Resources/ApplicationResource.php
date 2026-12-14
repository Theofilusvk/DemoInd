<?php

namespace App\Http\Resources;

use App\Services\DockerRuntimeService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'stack_id' => $this->stack_id,
            'laravel_views' => $this->laravel_views,
            'stack' => new StackResource($this->whenLoaded('stack')),
            'current_version' => new AppVersionResource($this->whenLoaded('currentVersion')),
            'versions' => AppVersionResource::collection($this->whenLoaded('versions')),
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'subdomain' => $this->subdomain,
            'url' => app(DockerRuntimeService::class)->resolveAppUrl($this->resource),
            'status' => $this->status,
            'created_at' => $this->created_at,
        ];
    }
}
