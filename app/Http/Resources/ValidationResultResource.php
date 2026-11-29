<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ValidationResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            // Ambil tipe rule, target path, & severity dari relasi stackRule biar langsung cocok sm checklist FE
            'rule_type' => $this->stackRule?->rule_type,
            'target' => $this->stackRule?->value,
            'severity' => $this->stackRule?->severity,
            'status' => $this->status,
            'message' => $this->message,
            'suggestion' => $this->suggestion,
            'created_at' => $this->created_at,
        ];
    }
}
