<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DeploymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target' => ['sometimes', 'string', 'in:docker'],
            'app_version_id' => ['sometimes', 'nullable', 'integer', 'exists:app_versions,id'],
            'use_database' => ['sometimes', 'boolean'],
            'db_engine' => ['sometimes', 'nullable', 'string', 'in:mysql,pgsql'],
        ];
    }
}
