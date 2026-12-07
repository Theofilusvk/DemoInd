<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ValidationResultResource;
use App\Models\AppVersion;
use App\Services\EnvFileParser;
use App\Services\FolderValidator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ValidationController extends Controller
{
    public function __construct(
        private FolderValidator $validator,
        private EnvFileParser $envParser,
    ) {}

    public function show(Request $request, AppVersion $version): JsonResponse
    {
        if ($version->application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $items = $version->validationResults()->with('stackRule')->get();

        return $this->ok([
            'version_id' => $version->id,
            'status' => $version->status,
            'passed' => $version->status === 'validated',
            'summary' => [
                'passed' => $items->where('status', 'passed')->count(),
                'failed' => $items->where('status', 'failed')->count(),
                'warnings' => $items->where('status', 'warning')->count(),
            ],
            'detected_env' => $this->envParser->parseFromVersion($version),
            'items' => ValidationResultResource::collection($items),
        ], 'Hasil validasi versi');
    }

    public function run(Request $request, AppVersion $version): JsonResponse
    {
        if ($version->application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }

        $this->validator->validate($version);

        return $this->show($request, $version->refresh());
    }
}
