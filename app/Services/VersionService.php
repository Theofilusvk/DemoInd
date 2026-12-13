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

    public function upload(Application $app, UploadedFile $file, array $data = []): AppVersion
    {
        // Simpan & ekstrak arsip baru ke folder baru terlebih dahulu agar arsip lama aman jika ZIP rusak/ditolak.
        $timestamp = now()->format('Ymd_His') . '_' . Str::lower(Str::random(4));
        $storedPath = $this->archive->store($file, $app, $timestamp);
        $extractedPath = $this->archive->extract($storedPath);
        $newParentDir = dirname($storedPath);

        $resolvedRoot = $this->validator->resolveRoot(Storage::disk('local')->path($extractedPath));
        $this->imageOptimizer->optimize($resolvedRoot);

        $existingVersions = $app->versions()->orderBy('id')->get();
        $primary = $existingVersions->first();

        $oldDirs = [];
        foreach ($existingVersions as $old) {
            if ($old->stored_path) {
                $oldDirs[dirname($old->stored_path)] = true;
            }
            if ($old->extracted_path) {
                $oldDirs[dirname($old->extracted_path)] = true;
            }
        }

        $payload = [
            'version' => 'latest',
            'notes' => $data['notes'] ?? null,
            'original_name' => $file->getClientOriginalName(),
            'stored_path' => $storedPath,
            'extracted_path' => $extractedPath,
            'size_kb' => (int) ceil($file->getSize() / 1024),
            'status' => 'uploaded',
            'is_current' => false,
        ];

        if ($primary) {
            $primary->update($payload);
            $version = $primary->refresh();

            $extraIds = $existingVersions->slice(1)->pluck('id')->all();
            if ($extraIds !== []) {
                $app->versions()->whereIn('id', $extraIds)->delete();
            }
        } else {
            $version = $app->versions()->create($payload);
        }

        foreach (array_keys($oldDirs) as $oldDir) {
            if ($oldDir !== '' && $oldDir !== '.' && $oldDir !== $newParentDir) {
                Storage::disk('local')->deleteDirectory($oldDir);
            }
        }

        // Validasi struktur menggunakan stack & view Laravel yang sudah terkunci pada aplikasi.
        $this->validator->validate($version);

        if ($version->refresh()->status === 'validated') {
            $this->setCurrent($version);
        }

        return $version->refresh();
    }

    public function setCurrent(AppVersion $version): void
    {
        $version->application->versions()->where('id', '!=', $version->id)->update(['is_current' => false]);
        $version->update(['is_current' => true]);
    }
}
