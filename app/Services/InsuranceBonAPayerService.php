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
     * Decides what (if anything) to recap for a batch whose every member has
     * finished processing — called with the whole batch (every detected
     * type, every status) already locked by the caller.
     *
     * - Nothing eligible yet (all still failed/duplicate, or every eligible
     *   one is already reflected somewhere): nothing to do.
     * - A recap already exists for this batch: anything newly eligible since
     *   then gets its own addendum — the original is never touched again,
     *   since it may already have been paid against.
     * - No recap yet and nothing has failed: the normal one-shot recap, same
     *   as a fully-successful batch always got.
     * - No recap yet and something HAS failed: this is the one case that
     *   needs a human decision (`DocumentIntake::BATCH_DECISIONS`) — with
     *   none recorded yet, or 'hold_all', wait; 'generate_partial' recaps
     *   whatever is currently eligible.
     *
     * Only the invoices actually included in whichever PDF this produces get
     * stamped with its `bon_a_payer_file_id` — a failed/duplicate one, or an
     * unrelated document type sharing the same batch, never does. That
     * stamp is the only signal `finalizeBatch` has for "already reflected
     * somewhere", so it has to mean exactly that.
     *
     * @param  Collection<int, DocumentIntake>  $batch  every DocumentIntake sharing one batch_id
     */
    public function finalizeBatch(Collection $batch): void
    {
        $invoices = $batch->where('detected_type', 'insurance_invoice');
        if ($invoices->isEmpty()) {
            return;
        }

        $eligible = $invoices->whereNotIn('status', ['failed', 'duplicate']);
        $unstamped = $eligible->whereNull('bon_a_payer_file_id');
        if ($unstamped->isEmpty()) {
            return;
        }

        $alreadyIssuedId = $eligible->first(fn (DocumentIntake $i): bool => $i->bon_a_payer_file_id !== null)?->bon_a_payer_file_id;
        $failed = $invoices->where('status', 'failed');

        $file = match (true) {
            $alreadyIssuedId !== null => ($original = LibraryFile::find($alreadyIssuedId)) ? $this->generateAddendum($unstamped, $original) : null,
            $failed->isEmpty() => $this->generate($unstamped),
            $batch->first()->batch_decision === 'generate_partial' => $this->generate($unstamped),
            default => null,
        };

        if ($file) {
            DocumentIntake::whereIn('id', $unstamped->pluck('id'))->update(['bon_a_payer_file_id' => $file->id]);
        }
    }

    /**
     * @param  Collection<int, DocumentIntake>  $intakes  every insurance_invoice intake in one upload batch
     */
    public function generate(Collection $intakes): ?LibraryFile
    {
        ['documents' => $documents, 'excluded' => $excluded, 'grandTotal' => $grandTotal] = $this->buildDocuments($intakes);
        if ($documents === []) {
            return null;
        }

        $batchDate = $intakes->min('created_at') ?? now();

        $previousLocale = App::getLocale();
        App::setLocale(ThemeSetting::get('default_locale', config('app.locale')));
        try {
            $pdfBytes = Pdf::loadView('admin.document-intake.bon-a-payer-pdf', [
                'documents' => $documents,
                'excluded' => $excluded,
                'grandTotal' => round($grandTotal, 2),
                'generatedBy' => $this->uploaderName($intakes),
                'originalReference' => null,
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
     * A sibling resolved after its batch's Bon à payer was already issued
     * (and possibly already paid) must never change that PDF's total — it
     * gets its own small recap instead, covering only what's newly ready
     * and naming the original it supplements. Never chains off a previous
     * addendum: always references the original batch recap.
     *
     * @param  Collection<int, DocumentIntake>  $intakes  the newly-eligible, not-yet-recapped invoices
     */
    public function generateAddendum(Collection $intakes, LibraryFile $original): ?LibraryFile
    {
        ['documents' => $documents, 'excluded' => $excluded, 'grandTotal' => $grandTotal] = $this->buildDocuments($intakes);
        if ($documents === []) {
            return null;
        }

        $batchDate = now();

        $previousLocale = App::getLocale();
        App::setLocale(ThemeSetting::get('default_locale', config('app.locale')));
        try {
            $pdfBytes = Pdf::loadView('admin.document-intake.bon-a-payer-pdf', [
                'documents' => $documents,
                'excluded' => $excluded,
                'grandTotal' => round($grandTotal, 2),
                'generatedBy' => $this->uploaderName($intakes),
                'originalReference' => ['name' => $original->original_name, 'date' => $original->created_at->format('d/m/Y')],
            ])->setPaper('a4', 'portrait')->output();

            $references = implode(', ', array_column($documents, 'reference'));
            $description = __('Bon à payer LAFONT (complément) — bordereau(x) :refs, total :total €. Complète :original.', [
                'refs' => $references,
                'total' => number_format($grandTotal, 2, ',', ' '),
                'original' => $original->original_name,
            ]);
        } finally {
            App::setLocale($previousLocale);
        }

        $path = 'library/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, $pdfBytes);

        return LibraryFile::create([
            'filename' => basename($path),
            'original_name' => "Bap assurances optionnelles {$batchDate->format('d-m-Y')} - complement.pdf",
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
     * @param  Collection<int, DocumentIntake>  $intakes
     * @return array{documents: array<int, array<string, mixed>>, excluded: array<int, array{filename: string, reason: string}>, grandTotal: float}
     */
    private function buildDocuments(Collection $intakes): array
    {
        $documents = [];
        $excluded = [];
        $grandTotal = 0.0;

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
                'thumbnails' => $this->renderThumbnails($intake->file_path),
            ];
        }

        return ['documents' => $documents, 'excluded' => $excluded, 'grandTotal' => $grandTotal];
    }

    /** @param  Collection<int, DocumentIntake>  $intakes */
    private function uploaderName(Collection $intakes): ?string
    {
        $uploaderId = $intakes->first()->uploaded_by;

        return $uploaderId ? User::find($uploaderId)?->name : null;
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
     * Base64 PNG data URIs of every page of the original bordereau, for the
     * "Bon à payer" PDF's appendix — the treasurer wants to see the whole
     * document, not just its first page. Empty if the file is missing or
     * poppler-utils (pdftoppm) can't render it, so the appendix simply skips
     * that document rather than failing the whole recap.
     *
     * @return array<int, string>
     */
    private function renderThumbnails(string $filePath): array
    {
        if (! Storage::disk('local')->exists($filePath)) {
            return [];
        }

        $outDir = tempnam(sys_get_temp_dir(), 'bap_thumb_');
        @unlink($outDir);
        @mkdir($outDir);

        try {
            $source = escapeshellarg(Storage::disk('local')->path($filePath));
            $prefix = escapeshellarg("{$outDir}/thumb");
            exec("pdftoppm -png -r 150 {$source} {$prefix} 2>/dev/null", result_code: $code);

            $pages = glob("{$outDir}/thumb*.png");
            if ($code !== 0 || $pages === [] || $pages === false) {
                return [];
            }

            // pdftoppm pads each page suffix to a consistent digit width, so
            // a plain string sort always puts them back in page order.
            sort($pages);

            return array_map(fn (string $p): string => 'data:image/png;base64,'.base64_encode(file_get_contents($p)), $pages);
        } finally {
            @array_map('unlink', glob("{$outDir}/*"));
            @rmdir($outDir);
        }
    }
}
