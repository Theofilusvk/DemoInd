<?php
// REST disini (Index, store, show, update, destroy)
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StackRequest;
use App\Http\Resources\StackResource;
use App\Models\Stack;
use App\Services\StackService;
use App\Services\StackTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StackController extends Controller
{
    public function __construct(
        private StackService $service,
        private StackTemplateService $templates,
    ) {}

    public function index(): JsonResponse
    {
        return $this->ok(StackResource::collection($this->service->list()), 'Daftar stack');
    }

    public function store(StackRequest $request): JsonResponse
    {
        return $this->ok(
            new StackResource($this->service->create($request->validated())),
            'Stack berhasil dibuat',
            201,
        );
    }

    public function show(Stack $stack): JsonResponse
    {
        return $this->ok(
            new StackResource($stack->loadCount(['folderGuides', 'rules'])),
            'Detail stack',
        );
    }

    public function update(StackRequest $request, Stack $stack): JsonResponse
    {
        return $this->ok(
            new StackResource($this->service->update($stack, $request->validated())),
            'Stack berhasil diperbarui',
        );
    }

    public function destroy(Stack $stack): JsonResponse
    {
        $this->service->delete($stack);

        return $this->ok(null, 'Stack berhasil dihapus');
    }

    public function template(Request $request, Stack $stack): BinaryFileResponse
    {
        $zip = $this->templates->generateZip($stack, $request->query('app_name'));

        return response()
            ->download($zip['path'], $zip['filename'], [
                'Content-Type' => 'application/zip',
            ])
            ->deleteFileAfterSend(true);
    }
}
