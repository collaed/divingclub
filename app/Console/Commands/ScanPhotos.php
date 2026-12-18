<?php

declare(strict_types=1);

/**
 * Scan existing event photos for faces, rescore quality, backfill missing
 * thumbnails, and/or recompress originals.
 *
 * @author ClubCEP.eu
 */

namespace App\Console\Commands;

use App\Models\EventPhoto;
use App\Services\FaceDetectionService;
use App\Services\ImageQualityService;
use App\Services\PhotoCompressionService;
use App\Services\PhotoThumbnailService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class ScanPhotos extends Command
{
    protected $signature = 'photos:scan
        {--faces : Detect faces}
        {--quality : Rescore quality}
        {--thumbnails : Generate missing thumbnails}
        {--compress : Recompress originals (JPEG quality 85)}
        {--force : Rescan all, not just unscanned}';

    protected $description = 'Scan event photos for faces, rescore quality, backfill missing thumbnails, and/or recompress originals';

    public function handle(
        FaceDetectionService $faceService,
        ImageQualityService $qualityService,
        PhotoThumbnailService $thumbnailService,
        PhotoCompressionService $compressionService,
    ): int {
        $doFaces = $this->option('faces') || ! $this->option('quality');
        $doQuality = $this->option('quality') || ! $this->option('faces');
        $doThumbnails = (bool) $this->option('thumbnails');
        $doCompress = (bool) $this->option('compress');
        $force = $this->option('force');

        $query = EventPhoto::query();
        if (! $force) {
            $query->where(function ($q) use ($doFaces, $doQuality, $doThumbnails, $doCompress): void {
                if ($doFaces) {
                    $q->orWhereNull('has_faces');
                }
                if ($doQuality) {
                    $q->orWhereNull('quality_score')->orWhere('quality_score', 0);
                }
                if ($doThumbnails) {
                    $q->orWhereNull('thumbnail_path');
                }
                // There's no "already compressed" marker column — re-running
                // compress() on an already-compressed file is safe (it only
                // replaces the file when re-encoding is actually smaller), so
                // just consider every row rather than guess.
                if ($doCompress) {
                    $q->orWhereRaw('1 = 1');
                }
            });
        }

        $photos = $query->get();
        $this->info("Scanning {$photos->count()} photos…");

        $bar = $this->output->createProgressBar($photos->count());
        $facesFound = 0;
        $thumbnailsGenerated = 0;
        $compressedCount = 0;

        foreach ($photos as $photo) {
            if (! Storage::disk('public')->exists($photo->path)) {
                $bar->advance();

                continue;
            }

            $updates = [];
            $currentPath = $photo->path;
            $currentMime = $photo->mime_type;
            // mime_type is frequently empty for photos from older imports even
            // though the file is a real image — mirror EventPhoto::isVideo()'s
            // own convention of treating anything not explicitly "video/" as
            // not a video, rather than requiring "image/" to be set.
            $isVideo = str_starts_with($currentMime ?? '', 'video/');

            if ($doCompress && ! $isVideo) {
                $compressed = $compressionService->compress($currentPath, $currentMime ?? '');
                if ($compressed['path'] !== $currentPath) {
                    $updates['path'] = $currentPath = $compressed['path'];
                    $updates['mime_type'] = $currentMime = $compressed['mime'];
                    $compressedCount++;
                }
            }

            $absolutePath = Storage::disk('public')->path($currentPath);
            if ($doQuality) {
                $updates['quality_score'] = $qualityService->score($absolutePath);
            }
            if ($doFaces) {
                $updates['has_faces'] = $faceService->hasFaces($absolutePath);
                if ($updates['has_faces']) {
                    $facesFound++;
                }
            }
            if ($doThumbnails && ! $isVideo && ($force || ! $photo->thumbnail_path)) {
                $updates['thumbnail_path'] = $thumbnailService->generate($currentPath);
                if ($updates['thumbnail_path']) {
                    $thumbnailsGenerated++;
                }
            }

            $photo->update($updates);
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        if ($doFaces) {
            $this->info("Faces detected in {$facesFound}/{$photos->count()} photos.");
        }
        if ($doThumbnails) {
            $this->info("Thumbnails generated for {$thumbnailsGenerated}/{$photos->count()} photos.");
        }
        if ($doCompress) {
            $this->info("Recompressed {$compressedCount}/{$photos->count()} photos.");
        }
        $this->info('Done.');

        return 0;
    }
}
