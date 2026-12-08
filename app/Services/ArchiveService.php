<?php

namespace App\Services;

use App\Models\Application;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class ArchiveService
{
    private const MAX_UNCOMPRESSED_BYTES = 157286400; // 150 MB
    private const MAX_ENTRIES = 20000;

    // Buat path folder,terus simpan ke storage/private
    public function store(UploadedFile $file, Application $app, string $timestamp): string
    {
        $dir = "uploads/{$app->id}/{$timestamp}";
        $filename = "{$app->slug}-{$timestamp}.zip";

        return $file->storeAs($dir, $filename, 'local');
    }
    // AIMOD - Ubah path relatif jadi absolut windows, lalu extract smua ZIP ke folder tujuan agar file tidak terkunci di windows lalu return ke kolom extracted_path di db
    public function extract(string $storedPath): string
    {
        $extractRel = dirname($storedPath) . '/extracted';
        $extractFull = Storage::disk('local')->path($extractRel);
        if (! is_dir($extractFull)) {
            mkdir($extractFull, 0755, true);
        }

        $zip = new ZipArchive;
        if ($zip->open(Storage::disk('local')->path($storedPath)) !== true) {
            throw new RuntimeException('File ZIP tidak valid atau rusak.');
        }

        if ($zip->numFiles > self::MAX_ENTRIES) {
            $zip->close();
            throw new RuntimeException('Jumlah file di dalam arsip ZIP melebihi batas maksimal 20.000 file.');
        }

        $totalBytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if (
                str_starts_with($name, '/')
                || preg_match('/^[A-Za-z]:/', $name)
                || preg_match('#(^|/)\.\.(/|$)#', $name)
            ) {
                $zip->close();
                throw new RuntimeException('Arsip ZIP ditolak karena mengandung path tidak aman (Zip Slip).');
            }

            $stat = $zip->statIndex($i);
            $totalBytes += (int) ($stat['size'] ?? 0);
            if ($totalBytes > self::MAX_UNCOMPRESSED_BYTES) {
                $zip->close();
                throw new RuntimeException('Total ukuran file hasil ekstrak melebihi batas keamanan 150 MB (proteksi Zip Bomb).');
            }
        }

        $zip->extractTo($extractFull);
        $zip->close();

        return $extractRel;
    }
}
