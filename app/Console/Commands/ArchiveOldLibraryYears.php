<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\LibraryFile;
use Illuminate\Console\Command;

/**
 * Keeps year-ordered document trees (e.g. /Bureau/CR/<year>,
 * /Bureau/AG/<year>/..., Compta/<year>/...) from growing without bound: any
 * folder whose path contains a bare 4-digit year older than the threshold
 * gets that year nested under an "Archives" folder instead, e.g.
 * /Bureau/CR/2019 -> /Bureau/CR/Archives/2019. Visibility and filenames are
 * untouched — this only rewrites LibraryFile::folder (storage path is
 * decoupled from folder, so no physical files move).
 *
 * Safe to run repeatedly (already-archived folders are left alone) and is
 * scheduled yearly in routes/console.php.
 */
class ArchiveOldLibraryYears extends Command
{
    protected $signature = 'library:archive-old-years
        {--years=5 : Archive years older than this many years ago}
        {--dry-run : Preview without saving}';

    protected $description = 'Move year-ordered library folders older than N years into an "Archives" subfolder';

    public function handle(): int
    {
        $cutoffYear = now()->year - (int) $this->option('years');

        $moves = LibraryFile::query()->select('folder')->distinct()->pluck('folder')
            ->mapWithKeys(fn (string $folder) => [$folder => $this->archivedFolder($folder, $cutoffYear)])
            ->filter();

        if ($moves->isEmpty()) {
            $this->info("No folders older than {$cutoffYear} to archive.");

            return self::SUCCESS;
        }

        $this->table(['Folder', '-> Archived to'], $moves->map(fn ($to, $from) => [$from, $to])->values()->toArray());

        if ($this->option('dry-run')) {
            $this->info($moves->count().' folder(s) would be archived (dry run — nothing saved).');

            return self::SUCCESS;
        }

        foreach ($moves as $from => $to) {
            LibraryFile::where('folder', $from)->update(['folder' => $to]);
        }

        $this->info($moves->count().' folder(s) archived.');

        return self::SUCCESS;
    }

    /**
     * Finds the first bare-year path segment (not already under "Archives")
     * and, if it's older than the cutoff, returns the folder with "Archives"
     * inserted right before it. Returns null when nothing should move.
     */
    private function archivedFolder(string $folder, int $cutoffYear): ?string
    {
        $leadingSlash = str_starts_with($folder, '/');
        $segments = explode('/', trim($folder, '/'));

        foreach ($segments as $i => $segment) {
            if (! preg_match('/^(19|20)\d{2}$/', $segment)) {
                continue;
            }

            if (($segments[$i - 1] ?? null) === 'Archives') {
                return null;
            }

            if ((int) $segment >= $cutoffYear) {
                return null;
            }

            array_splice($segments, $i, 0, ['Archives']);
            $rebuilt = implode('/', $segments);

            return $leadingSlash ? '/'.$rebuilt : $rebuilt;
        }

        return null;
    }
}
