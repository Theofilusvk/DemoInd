<?php

namespace App\Services;

use App\Models\Application;
use App\Models\AppVersion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class VersionService
{
    public function __construct(
        private ArchiveService $archive,
        private FolderValidator $validator,
        private ImageOptimizerService $imageOptimizer,
    ) {}

    public function listByApplication(Application $app): Collection
    {
        return $app->versions()->get();
    }

    public function upload(Application $app, UploadedFile $file, array $data): AppVersion
    {
        // Tambah 4 karakter acak di belakang timestamp biar 2 upload di detik yg sama gak nabrak folder
        $timestamp = now()->format('Ymd_His') . '_' . Str::lower(Str::random(4));
        $storedPath = $this->archive->store($file, $app, $timestamp);
        $extractedPath = $this->archive->extract($storedPath);

        $resolvedRoot = $this->validator->resolveRoot(Storage::disk('local')->path($extractedPath));
        $this->imageOptimizer->optimize($resolvedRoot);

        $version = $app->versions()->create([
            'version' => $data['version'],
            'notes' => $data['notes'] ?? null,
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'extracted_path' => $extractedPath,
            'size_kb' => (int) ceil($file->getSize() / 1024),
            'status' => 'uploaded',
            'is_current' => false,
        ]);

        // Jalanin validator otomatis abis ekstrak ZIP; cuma set jadi versi aktif klo lolos (validated)
        $this->validator->validate($version);

        if ($version->refresh()->status === 'validated') {
            $this->setCurrent($version);
        }

        return $version->refresh();
    }

    public function setCurrent(AppVersion $version): void
    {
        $version->application->versions()->update(['is_current' => false]);
        $version->update(['is_current' => true]);
    }
}
