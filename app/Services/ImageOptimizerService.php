<?php

namespace App\Services;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ImageOptimizerService
{
    public const MAX_DIMENSION = 1920;
    public const OPTIMIZE_THRESHOLD_BYTES = 512000; // 500 KB
    public const SKIP_DIRS = ['storage', 'vendor', 'node_modules', '.git', '__macosx'];

    public function optimize(string $rootDir): array
    {
        if (! is_dir($rootDir) || ! extension_loaded('gd')) {
            return ['optimized' => 0, 'saved_kb' => 0, 'files' => []];
        }

        $dirIterator = new RecursiveDirectoryIterator($rootDir, FilesystemIterator::SKIP_DOTS);
        $filterIterator = new RecursiveCallbackFilterIterator(
            $dirIterator,
            function ($current) {
                if ($current->isDir()) {
                    return ! in_array(strtolower($current->getFilename()), self::SKIP_DIRS, true);
                }

                return true;
            },
        );
        $iterator = new RecursiveIteratorIterator($filterIterator);

        $optimized = 0;
        $savedBytes = 0;
        $files = [];

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile()) {
                continue;
            }

            $ext = strtolower($fileInfo->getExtension());
            if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                continue;
            }

            $path = $fileInfo->getPathname();
            $origSize = (int) $fileInfo->getSize();
            $info = @getimagesize($path);
            if (! $info || empty($info[0]) || empty($info[1])) {
                continue;
            }

            $width = (int) $info[0];
            $height = (int) $info[1];
            $needsResize = max($width, $height) > self::MAX_DIMENSION;
            $needsCompress = $origSize > self::OPTIMIZE_THRESHOLD_BYTES;

            if (! $needsResize && ! $needsCompress) {
                continue;
            }

            $src = match ($ext) {
                'jpg', 'jpeg' => @imagecreatefromjpeg($path),
                'png' => @imagecreatefrompng($path),
                'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
                default => false,
            };

            if (! $src) {
                continue;
            }

            if ($needsResize) {
                $scale = self::MAX_DIMENSION / max($width, $height);
                $newW = max(1, (int) round($width * $scale));
                $newH = max(1, (int) round($height * $scale));
            } else {
                $newW = $width;
                $newH = $height;
            }

            $dst = imagecreatetruecolor($newW, $newH);
            if (! $dst) {
                imagedestroy($src);
                continue;
            }

            if (in_array($ext, ['png', 'webp'], true)) {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
            }

            imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $width, $height);
            imagedestroy($src);

            $tmpPath = $path . '.opt_tmp';
            $savedOk = match ($ext) {
                'jpg', 'jpeg' => @imagejpeg($dst, $tmpPath, 82),
                'png' => @imagepng($dst, $tmpPath, 7),
                'webp' => function_exists('imagewebp') ? @imagewebp($dst, $tmpPath, 82) : false,
                default => false,
            };
            imagedestroy($dst);

            if (! $savedOk || ! is_file($tmpPath)) {
                @unlink($tmpPath);
                continue;
            }

            clearstatcache(true, $tmpPath);
            $newSize = (int) filesize($tmpPath);
            if ($newSize > 0 && ($newSize < $origSize || $needsResize)) {
                $replaced = @rename($tmpPath, $path);
                if (! $replaced && @copy($tmpPath, $path)) {
                    @unlink($tmpPath);
                    $replaced = true;
                }

                if ($replaced) {
                    $optimized++;
                    $savedBytes += max(0, $origSize - $newSize);
                    $files[] = ltrim(str_replace([$rootDir . DIRECTORY_SEPARATOR, '\\'], ['', '/'], $path), '/');
                } else {
                    @unlink($tmpPath);
                }
            } else {
                @unlink($tmpPath);
            }
        }

        return [
            'optimized' => $optimized,
            'saved_kb' => (int) round($savedBytes / 1024),
            'files' => $files,
        ];
    }
}
