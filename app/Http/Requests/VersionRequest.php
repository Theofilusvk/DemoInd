<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VersionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'version' => ['nullable', 'string', 'max:20'],
            'notes' => ['nullable', 'string'],
            // File wajib zip maks 50 MB
            'file' => ['required', 'file', 'mimes:zip', 'max:51200'],
        ];
    }
}
