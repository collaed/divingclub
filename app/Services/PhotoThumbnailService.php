<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

class PhotoThumbnailService
{
    private const MAX_DIMENSION = 480;

    private const JPEG_QUALITY = 75;

    /**
     * Generate a resized JPEG thumbnail for an image already stored on the
     * "public" disk, saved alongside it under a "thumbs/" subdirectory.
     * Returns the thumbnail's disk path, or null if the source can't be
     * decoded (e.g. HEIC on a GD-only install) — callers fall back to the
     * full-size original in that case.
     */
    public function generate(string $storagePath): ?string
    {
        try {
            $thumbPath = dirname($storagePath).'/thumbs/'.pathinfo($storagePath, PATHINFO_FILENAME).'.jpg';

            $thumb = Image::decode(Storage::disk('public')->get($storagePath))
                ->scaleDown(self::MAX_DIMENSION, self::MAX_DIMENSION)
                ->encodeUsingMediaType('image/jpeg', quality: self::JPEG_QUALITY);

            Storage::disk('public')->put($thumbPath, (string) $thumb);

            return $thumbPath;
        } catch (\Throwable) {
            return null;
        }
    }
}
