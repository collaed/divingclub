<?php

declare(strict_types=1);

namespace App\Helpers;

class SafeZipExtractor
{
    private const MAX_UNCOMPRESSED_BYTES = 500 * 1024 * 1024;

    /**
     * Validate every entry (no traversal/absolute paths, total uncompressed
     * size capped) before extracting to a fresh temp directory. PHP's own
     * ZipArchive::extractTo() has been traversal-safe since 7.2.26, but this
     * is belt-and-suspenders against a future downgrade or alternate zip
     * library, plus the zip-bomb cap ZipArchive doesn't enforce on its own.
     *
     * @return string|null the temp directory extracted into, or null if the
     *                     archive couldn't be opened or failed validation (nothing extracted,
     *                     no directory created)
     */
    public static function extract(string $zipPath, string $tempDirPrefix): ?string
    {
        $zip = new \ZipArchive;
        if ($zip->open($zipPath) !== true) {
            return null;
        }

        $totalUncompressed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false || str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
                $zip->close();

                return null;
            }

            $stat = $zip->statIndex($i);
            $totalUncompressed += $stat['size'] ?? 0;
            if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                $zip->close();

                return null;
            }
        }

        $tempDir = sys_get_temp_dir().'/'.$tempDirPrefix.'_'.uniqid();
        mkdir($tempDir, 0755, true);
        $zip->extractTo($tempDir);
        $zip->close();

        return $tempDir;
    }
}
