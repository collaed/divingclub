<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Intervention\Image\Laravel\Facades\Image;

class PhotoCompressionService
{
    private const JPEG_QUALITY = 85;

    /**
     * Re-encode a stored image as JPEG at a reasonable quality, in place —
     * camera originals typically arrive near-lossless (quality 95-100,
     * several MB) and shrink considerably at quality 85 with no visible
     * loss. Leaves the file untouched if it can't be decoded (e.g. HEIC on
     * a GD-only install) or if re-encoding wouldn't actually be smaller.
     *
     * @return array{path: string, mime: string}
     */
    public function compress(string $storagePath, string $mime): array
    {
        try {
            $original = Storage::disk('public')->get($storagePath);
            $jpeg = (string) Image::decode($original)
                ->encodeUsingMediaType('image/jpeg', quality: self::JPEG_QUALITY);

            if (strlen($jpeg) >= strlen($original)) {
                return ['path' => $storagePath, 'mime' => $mime];
            }

            $newPath = preg_replace('/\.[^.\/]+$/', '', $storagePath).'.jpg';
            Storage::disk('public')->put($newPath, $jpeg);
            if ($newPath !== $storagePath) {
                Storage::disk('public')->delete($storagePath);
            }

            return ['path' => $newPath, 'mime' => 'image/jpeg'];
        } catch (\Throwable) {
            return ['path' => $storagePath, 'mime' => $mime];
        }
    }
}
