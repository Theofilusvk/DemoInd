<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ApplicationRequest;
use App\Http\Resources\ApplicationResource;
use App\Models\Application;
use App\Services\ApplicationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ApplicationController extends Controller
{
    public function __construct(private ApplicationService $service) {}

    public function index(Request $request): JsonResponse
    {
        return $this->ok(ApplicationResource::collection($this->service->listByUser($request->user())), 'Daftar aplikasi');
    }

    public function checkAvailability(Request $request): JsonResponse
    {
        $name = (string) $request->query('name', '');
        $ignoreId = $request->query('ignore_id') ? (int) $request->query('ignore_id') : null;
        $slug = Str::slug($name);

        if (strlen($slug) < 3) {
            return $this->ok([
                'available' => false,
                'slug' => $slug,
                'reason' => 'invalid',
                'message' => 'Nama aplikasi minimal 3 karakter huruf atau angka.',
            ], 'Validasi nama aplikasi');
        }

        if (! $ignoreId && $request->user()->applications()->count() >= ApplicationService::MAX_APPS_PER_USER) {
            return $this->ok([
                'available' => false,
                'slug' => $slug,
                'reason' => 'quota',
                'message' => 'Batas kuota akun tercapai (maksimal 3 aplikasi). Hapus aplikasi lama terlebih dahulu.',
            ], 'Validasi nama aplikasi');
        }

        $taken = Application::where(function ($query) use ($slug) {
            $query->where('slug', $slug)->orWhere('subdomain', $slug);
        })
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists();

        if ($taken) {
            return $this->ok([
                'available' => false,
                'slug' => $slug,
                'reason' => 'taken',
                'message' => "Nama atau subdomain '{$slug}' sudah digunakan. Silakan pakai nama lain.",
            ], 'Validasi nama aplikasi');
        }

        return $this->ok([
            'available' => true,
            'slug' => $slug,
            'reason' => null,
            'message' => "Subdomain {$slug}.domain.com tersedia.",
        ], 'Validasi nama aplikasi');
    }

    public function store(ApplicationRequest $request): JsonResponse
    {
        return $this->ok(new ApplicationResource($this->service->create($request->user(), $request->validated())), 'Aplikasi berhasil dibuat', 201);
    }

    public function show(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }
        return $this->ok(new ApplicationResource($application->load([
            'stack',
            'currentVersion',
            'versions' => fn ($q) => $q->where('status', 'validated')->latest(),
        ])), 'Detail aplikasi');
    }

    public function update(ApplicationRequest $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }
        return $this->ok(new ApplicationResource($this->service->update($application, $request->validated())), 'Aplikasi berhasil diperbarui');
    }

    public function destroy(Request $request, Application $application): JsonResponse
    {
        if ($application->user_id !== $request->user()->id) {
            return $this->fail('Akses ditolak', 403);
        }
        $this->service->delete($application);
        return $this->ok(null, 'Aplikasi berhasil dihapus');
    }
}
