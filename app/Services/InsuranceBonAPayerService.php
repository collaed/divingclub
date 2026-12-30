<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DocumentIntake;
use App\Models\Federation;
use App\Models\LibraryFile;
use App\Models\MemberLicence;
use App\Models\Season;
use App\Models\ThemeSetting;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Recaps a batch of processed insurance-bordereau DocumentIntakes into one
 * "Bon à payer" PDF — the internal payment authorization a bureau member
 * uses to pay LAFONT for the whole batch at once — and files it into the
 * Library's accounting folder, the same way VoteGroupController's
 * exportEligibleVoters() files a generated PDF today.
 */
class InsuranceBonAPayerService
{
    /**
     * @param  Collection<int, DocumentIntake>  $intakes  every insurance_invoice intake in one upload batch
     */
    public function generate(Collection $intakes): ?LibraryFile
    {
        $documents = [];
        $excluded = [];
        $grandTotal = 0.0;
        $batchDate = $intakes->min('created_at') ?? now();

        foreach ($intakes as $intake) {
            // A duplicate was never applied and is already filed under its
            // original import — list it nowhere in the recap, not even as
            // "needs a manual look".
            if ($intake->status === 'duplicate') {
                continue;
            }

            // import_result is never set on a 'failed' intake (the import
            // threw before anything was recorded) — guard against indexing
            // null before falling back, rather than indexing it directly.
            $importResult = $intake->import_result ?? [];
            $rowDetails = $importResult['row_details'] ?? [];

            if ($intake->status === 'failed' || $rowDetails === []) {
                $excluded[] = [
                    'filename' => $intake->original_filename,
                    'reason' => $intake->error ?: __('Processing failed — needs a manual look before this amount can be paid.'),
                ];

                continue;
            }

            $flagged = [...($importResult['unmatched'] ?? []), ...($importResult['ambiguous'] ?? []), ...($importResult['no_payment_found'] ?? [])];

            $subtotal = round((float) array_sum(array_column($rowDetails, 'amount')), 2);
            $grandTotal += $subtotal;

            $documents[] = [
                'reference' => $importResult['bordereau_number'] ?? $intake->original_filename,
                'date' => $importResult['date'] ?? null,
                'rows' => array_map(fn (array $r): array => [...$r, 'flagged' => in_array($r['name'], $flagged, true)], $rowDetails),
                'subtotal' => $subtotal,
                'thumbnail' => $this->renderThumbnail($intake->file_path),
            ];
        }

        if ($documents === []) {
            return null;
        }

        $uploader = $intakes->first()->uploaded_by ? User::find($intakes->first()->uploaded_by) : null;

        $previousLocale = App::getLocale();
        App::setLocale(ThemeSetting::get('default_locale', config('app.locale')));
        try {
            $pdfBytes = Pdf::loadView('admin.document-intake.bon-a-payer-pdf', [
                'documents' => $documents,
                'excluded' => $excluded,
                'grandTotal' => round($grandTotal, 2),
                'generatedBy' => $uploader?->name,
            ])->setPaper('a4', 'portrait')->output();

            $references = implode(', ', array_column($documents, 'reference'));
            $description = __('Bon à payer LAFONT — bordereau(x) :refs, total :total €.', ['refs' => $references, 'total' => number_format($grandTotal, 2, ',', ' ')]);
        } finally {
            App::setLocale($previousLocale);
        }

        $path = 'library/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, $pdfBytes);

        return LibraryFile::create([
            'filename' => basename($path),
            'original_name' => "Bap assurances optionnelles {$batchDate->format('d-m-Y')}.pdf",
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => Storage::disk('local')->size($path),
            'folder' => '/Bureau/Compta/'.$this->seasonLabel($batchDate),
            'visibility' => 'bureau',
            'description' => $description,
            'uploaded_by' => $intakes->first()->uploaded_by,
        ]);
    }

    /**
     * Files the original bordereau PDF into the Library once its intake has
     * been successfully imported (never for a 'failed' or 'duplicate'
     * intake) — the bureau's permanent record of the insurer's own invoice,
     * alongside the "Bon à payer" that authorizes paying it.
     *
     * @param  array{bordereau_number: string|null, date: string|null, row_details: array<int, array{licence_number: string, matched: bool}>}  $importResult
     */
    public function fileOriginalBordereau(DocumentIntake $intake, array $importResult): ?LibraryFile
    {
        if (! $intake->uploaded_by || ! Storage::disk('local')->exists($intake->file_path)) {
            return null;
        }

        $batchDate = $intake->created_at ?? now();
        $bordereauNumber = $importResult['bordereau_number'] ?? $intake->bordereau_number;
        // A retried intake's created_at is today, not the bordereau's own
        // date — name and file the invoice by the date it was actually
        // issued, so a late retry doesn't land it in the wrong season or
        // under a filename that just says "today".
        $invoiceDate = isset($importResult['date']) ? Carbon::createFromFormat('d/m/Y', $importResult['date']) : $batchDate;

        $path = 'library/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, Storage::disk('local')->get($intake->file_path));

        $previousLocale = App::getLocale();
        App::setLocale(ThemeSetting::get('default_locale', config('app.locale')));
        try {
            $description = __('Bordereau LAFONT :number, reçu le :date.', ['number' => $bordereauNumber, 'date' => $importResult['date'] ?? $batchDate->format('d/m/Y')]);
        } finally {
            App::setLocale($previousLocale);
        }

        $file = LibraryFile::create([
            'filename' => basename($path),
            'original_name' => "Facture assurances optionnelles {$invoiceDate->format('d-m-Y')} - {$bordereauNumber}.pdf",
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => Storage::disk('local')->size($path),
            'folder' => '/Bureau/Compta/'.$this->seasonLabel($invoiceDate),
            'visibility' => 'bureau',
            'description' => $description,
            'uploaded_by' => $intake->uploaded_by,
        ]);

        $matchedLicenceNumbers = array_column(array_filter($importResult['row_details'] ?? [], fn (array $r): bool => $r['matched']), 'licence_number');
        if ($matchedLicenceNumbers !== []) {
            $federationId = Federation::where('acronym', 'FFESSM')->value('id');
            MemberLicence::where('federation_id', $federationId)
                ->whereIn('licence_number', $matchedLicenceNumbers)
                ->update(['bordereau_library_file_id' => $file->id]);
        }

        return $file;
    }

    /** "{duesYear-1}-{duesYear}" (e.g. "2026-2027"), same dues-year rollover rule as Season::currentDuesYear(). */
    private function seasonLabel(Carbon $reference): string
    {
        $duesYear = (int) Season::currentDuesYear($reference);

        return ($duesYear - 1).'-'.$duesYear;
    }

    /**
     * A base64 PNG data URI of the original bordereau's first page, for the
     * "Bon à payer" PDF's appendix — or null if the file is missing or
     * poppler-utils (pdftoppm) can't render it, so the appendix simply skips
     * that document rather than failing the whole recap.
     */
    private function renderThumbnail(string $filePath): ?string
    {
        if (! Storage::disk('local')->exists($filePath)) {
            return null;
        }

        $outDir = tempnam(sys_get_temp_dir(), 'bap_thumb_');
        @unlink($outDir);
        @mkdir($outDir);

        try {
            $source = escapeshellarg(Storage::disk('local')->path($filePath));
            $prefix = escapeshellarg("{$outDir}/thumb");
            exec("pdftoppm -png -r 150 -f 1 -l 1 {$source} {$prefix} 2>/dev/null", result_code: $code);

            $pages = glob("{$outDir}/thumb*.png");
            if ($code !== 0 || $pages === [] || $pages === false) {
                return null;
            }

            return 'data:image/png;base64,'.base64_encode(file_get_contents($pages[0]));
        } finally {
            @array_map('unlink', glob("{$outDir}/*"));
            @rmdir($outDir);
        }
    }
}
