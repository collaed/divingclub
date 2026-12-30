<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\DocumentIntake;
use App\Models\LibraryFile;
use App\Models\LicenceScan;
use App\Models\User;
use App\Services\BankReconciliationService;
use App\Services\DocumentClassifierService;
use App\Services\FfessmBrevetImportService;
use App\Services\InsuranceBonAPayerService;
use App\Services\InsuranceInvoiceImportService;
use App\Services\LedgerStatementImportService;
use App\Services\PdfTextExtractionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Classifies one document dropped on the shared intake screen and routes it
 * to whichever existing pipeline handles that type — DocumentIntake is just
 * the record of what was assumed and what happened; LicenceScan and
 * BankTransaction (via BankReconciliationService) keep doing the real work,
 * completely unchanged.
 */
class ClassifyDocumentIntake implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 90;

    /**
     * $forcedType/$forcedFederationId are set when a bureau member manually
     * reclassified a "needs_review" intake — skips auto-classification
     * entirely and routes straight to the chosen pipeline.
     */
    public function __construct(
        public int $intakeId,
        public ?string $forcedType = null,
        public ?int $forcedFederationId = null,
    ) {}

    public function handle(PdfTextExtractionService $extractor, DocumentClassifierService $classifier, BankReconciliationService $bankSvc, LedgerStatementImportService $ledgerSvc, InsuranceInvoiceImportService $insuranceSvc): void
    {
        $intake = DocumentIntake::find($this->intakeId);
        if (! $intake) {
            return;
        }

        $sourcePath = Storage::disk('local')->path($intake->file_path);
        if (! file_exists($sourcePath)) {
            $intake->update(['status' => 'failed', 'error' => 'Uploaded file is missing on disk.']);

            return;
        }

        if ($this->forcedType === 'licence_scan') {
            $intake->update(['detected_type' => 'licence_scan', 'detection_reason' => 'Set manually.', 'federation_id' => $this->forcedFederationId]);
            $this->routeToLicenceScan($intake, $this->forcedFederationId);

            return;
        }
        if ($this->forcedType === 'bank_statement') {
            $intake->update(['detected_type' => 'bank_statement', 'detection_reason' => 'Set manually.', 'federation_id' => null]);
            if ($this->isXlsx($intake->original_filename)) {
                $this->routeToXlsxBankStatement($intake, $bankSvc, $ledgerSvc, $sourcePath);
            } else {
                $this->routeToBankStatement($intake, $bankSvc, $extractor->extract($sourcePath));
            }

            return;
        }
        if ($this->forcedType === 'ffessm_brevet') {
            $intake->update(['detected_type' => 'ffessm_brevet', 'detection_reason' => 'Set manually.']);
            $this->routeToFfessmBrevet($intake, $sourcePath);

            return;
        }
        if ($this->forcedType === 'insurance_invoice') {
            $intake->update(['detected_type' => 'insurance_invoice', 'detection_reason' => 'Set manually.']);
            $this->routeToInsuranceInvoice($intake, $insuranceSvc, $extractor->extract($sourcePath));

            return;
        }

        $mime = mime_content_type($sourcePath) ?: '';
        if (! str_contains($mime, 'pdf')) {
            // A bank statement is always exported as a PDF — a photographed
            // image can only sensibly be a licence card. The federation
            // still needs a human pick, since there's no text to classify
            // from without running OCR on it first.
            $intake->update(['detected_type' => 'licence_scan', 'detection_reason' => 'Image upload — only a licence scan can be a photo.', 'status' => 'needs_review']);

            return;
        }

        $text = $extractor->extract($sourcePath);
        if (trim($text) === '') {
            $intake->update(['status' => 'needs_review', 'error' => 'Could not read any text from this file — pick the type manually.']);

            return;
        }

        $result = $classifier->classify($text);
        $intake->update(['detected_type' => $result['type'] ?: null, 'detection_reason' => $result['reason'], 'federation_id' => $result['federation_id']]);

        match ($result['type']) {
            'bank_statement' => $this->routeToBankStatement($intake, $bankSvc, $text),
            'licence_scan' => $this->routeToLicenceScan($intake, $result['federation_id']),
            'insurance_invoice' => $this->routeToInsuranceInvoice($intake, $insuranceSvc, $text),
            default => $intake->update(['status' => 'needs_review']),
        };
    }

    private function routeToBankStatement(DocumentIntake $intake, BankReconciliationService $bankSvc, string $text): void
    {
        $transactions = $bankSvc->parseStatement($text);
        foreach ($transactions as $tx) {
            $tx->update(['statement_ref' => $intake->original_filename]);
        }

        if ($transactions === []) {
            $intake->update(['status' => 'needs_review', 'error' => 'No transactions could be extracted from this statement.', 'transactions_created' => 0]);

            return;
        }

        $intake->update(['status' => 'routed', 'transactions_created' => count($transactions)]);
    }

    private function isXlsx(string $originalFilename): bool
    {
        return str_ends_with(strtolower($originalFilename), '.xlsx');
    }

    /**
     * The bank's XLSX account-history export — parsed directly by
     * BankReconciliationService::parseXlsxStatement(), which already stamps
     * $intake->original_filename as each transaction's statement_ref and
     * dedups against previously imported lines, same as the PDF path below.
     *
     * The same file is also fed to LedgerStatementImportService, which reads
     * every line (not just incoming transfers) into the full bookkeeping
     * ledger. These are two independent tables for two different screens
     * (payment reconciliation vs. the Ledger), both built from the same
     * export — one upload here must satisfy both, or the Ledger silently
     * falls behind every time a statement only reaches this intake screen.
     */
    private function routeToXlsxBankStatement(DocumentIntake $intake, BankReconciliationService $bankSvc, LedgerStatementImportService $ledgerSvc, string $sourcePath): void
    {
        try {
            $result = $bankSvc->parseXlsxStatement($sourcePath, $intake->original_filename);
        } catch (\RuntimeException $e) {
            $intake->update(['status' => 'failed', 'error' => $e->getMessage()]);

            return;
        }

        $ledgerResult = $this->importIntoLedger($intake, $ledgerSvc, $sourcePath);

        $count = count($result['transactions']);
        if ($count === 0) {
            $intake->update(['status' => 'needs_review', 'error' => 'No transactions could be extracted from this statement.', 'transactions_created' => 0, 'import_result' => $ledgerResult]);

            return;
        }

        $intake->update(['status' => 'routed', 'transactions_created' => $count, 'import_result' => $ledgerResult]);
    }

    /**
     * Never lets a Ledger-side failure undo the reconciliation import above
     * (already committed) — records the problem on the intake row instead,
     * same as every other partial-failure case on this job.
     *
     * @return array{imported?: int, duplicates?: int, error?: string}
     */
    private function importIntoLedger(DocumentIntake $intake, LedgerStatementImportService $ledgerSvc, string $sourcePath): array
    {
        $uploader = $intake->uploaded_by ? User::find($intake->uploaded_by) : null;
        if (! $uploader) {
            return ['error' => 'No uploader on this intake — skipped the Ledger import.'];
        }

        try {
            $result = $ledgerSvc->import($sourcePath, $intake->original_filename, $uploader);

            return ['imported' => $result['imported'], 'duplicates' => $result['duplicates']];
        } catch (\RuntimeException $e) {
            Log::warning('Document intake: Ledger import failed for bank statement', ['intake_id' => $intake->id, 'error' => $e->getMessage()]);

            return ['error' => $e->getMessage()];
        }
    }

    private function routeToFfessmBrevet(DocumentIntake $intake, string $sourcePath): void
    {
        try {
            $result = app(FfessmBrevetImportService::class)->import($sourcePath, $intake->original_filename);
        } catch (\RuntimeException $e) {
            $intake->update(['status' => 'failed', 'error' => $e->getMessage()]);

            return;
        }

        $unresolved = [...$result['unmatched_names'], ...$result['ambiguous_names'], ...$result['unmatched_levels']];

        $intake->update([
            'import_result' => $result,
            'status' => $unresolved === [] ? 'routed' : 'needs_review',
            'error' => $unresolved === []
                ? null
                : __('Not applied — needs a manual look: :count name(s)/level(s) (:names).', [
                    'count' => count($unresolved), 'names' => implode(', ', $unresolved),
                ]),
        ]);
    }

    private function routeToInsuranceInvoice(DocumentIntake $intake, InsuranceInvoiceImportService $insuranceSvc, string $text): void
    {
        $bordereauNumber = $insuranceSvc->peekBordereauNumber($text);
        if ($bordereauNumber !== null) {
            $intake->update(['bordereau_number' => $bordereauNumber]);

            if ($this->isDuplicateBordereau($intake, $bordereauNumber)) {
                $intake->update(['status' => 'duplicate', 'error' => null]);
                if ($intake->batch_id) {
                    $this->maybeFinalizeBatch($intake->batch_id);
                }

                return;
            }
        }

        try {
            $result = $insuranceSvc->import($text, $intake->original_filename);
        } catch (\RuntimeException $e) {
            $intake->update(['status' => 'failed', 'error' => $e->getMessage()]);
            // A batch whose last-finishing file happens to be this failed
            // one must still get finalized, or the recap never generates.
            if ($intake->batch_id) {
                $this->maybeFinalizeBatch($intake->batch_id);
            }

            return;
        }

        // unmatched/ambiguous couldn't be resolved at all; no_payment_found
        // did resolve but found a reconciliation gap — both force a human
        // look, but are reported separately (see import_result) so the view
        // can show them with different severity instead of one flat notice.
        $unresolved = [...$result['unmatched'], ...$result['ambiguous'], ...$result['no_payment_found']];

        $intake->update([
            'import_result' => $result,
            'status' => $unresolved === [] ? 'routed' : 'needs_review',
            'error' => [...$result['unmatched'], ...$result['ambiguous']] === []
                ? null
                : __('Not applied — needs a manual look: :count name(s) (:names).', [
                    'count' => count($result['unmatched']) + count($result['ambiguous']),
                    'names' => implode(', ', [...$result['unmatched'], ...$result['ambiguous']]),
                ]),
        ]);

        $libraryFile = app(InsuranceBonAPayerService::class)->fileOriginalBordereau($intake, $result);
        if ($libraryFile) {
            $intake->update(['library_file_id' => $libraryFile->id]);
        }

        if ($intake->batch_id) {
            $this->maybeFinalizeBatch($intake->batch_id);
        }
    }

    /**
     * A bordereau already successfully imported before (by number) must not
     * be reprocessed — the same licence/payment writes would apply twice,
     * and the insurer already billed for it once. A prior 'failed' attempt
     * never blocks a retry, and an intake never counts as a duplicate of
     * itself.
     */
    private function isDuplicateBordereau(DocumentIntake $intake, string $bordereauNumber): bool
    {
        return DocumentIntake::where('bordereau_number', $bordereauNumber)
            ->where('id', '!=', $intake->id)
            ->where('detected_type', 'insurance_invoice')
            ->whereIn('status', ['routed', 'needs_review'])
            ->exists();
    }

    /**
     * Once every file in an upload batch has finished processing, recap
     * whichever of them turned out to be insurance bordereaux into one
     * "Bon à payer" PDF — never twice for the same batch unless a sibling
     * has changed since the existing recap was generated (the staleness
     * check below), and never before every sibling intake is past
     * 'processing' (a job finishing early must not generate a partial recap
     * of a still-uploading batch). Locking the batch's own rows for the
     * duration of this check is what keeps two jobs finishing at nearly the
     * same moment from both generating a PDF.
     */
    private function maybeFinalizeBatch(string $batchId): void
    {
        DB::transaction(function () use ($batchId): void {
            $batch = DocumentIntake::where('batch_id', $batchId)->lockForUpdate()->get();

            if ($batch->contains(fn (DocumentIntake $i): bool => $i->status === 'processing')) {
                return;
            }

            $invoices = $batch->where('detected_type', 'insurance_invoice');
            if ($invoices->isEmpty()) {
                return;
            }

            $existingFileId = $batch->firstWhere('bon_a_payer_file_id', '!=', null)?->bon_a_payer_file_id;
            if ($existingFileId !== null) {
                $existingFile = LibraryFile::find($existingFileId);
                // Every batch member gets stamped with the recap's file id,
                // even one excluded from it (failed/duplicate), so a row in
                // the UI can always point back to its batch's recap — but
                // that means a sibling retried after the recap was already
                // generated carries a stale stamp from before its own
                // success, not proof it's already reflected in the PDF.
                // Only a sibling updated after the recap was built is stale.
                $stale = $existingFile === null || $invoices
                    ->whereNotIn('status', ['failed', 'duplicate'])
                    ->contains(fn (DocumentIntake $i): bool => $i->updated_at->gt($existingFile->created_at));

                if (! $stale) {
                    return;
                }
            }

            $file = app(InsuranceBonAPayerService::class)->generate($invoices);
            if ($file) {
                DocumentIntake::whereIn('id', $batch->pluck('id'))->update(['bon_a_payer_file_id' => $file->id]);
            }
        });
    }

    private function routeToLicenceScan(DocumentIntake $intake, ?int $federationId): void
    {
        if (! $federationId) {
            $intake->update(['status' => 'needs_review', 'error' => 'Could not tell which federation this licence is for — pick it manually.']);

            return;
        }

        $scan = LicenceScan::create([
            'federation_id' => $federationId,
            'original_filename' => $intake->original_filename,
            'file_path' => $intake->file_path,
            'status' => 'processing',
            'uploaded_by' => $intake->uploaded_by,
        ]);

        $intake->update(['status' => 'routed', 'licence_scan_id' => $scan->id]);

        ProcessLicenceScan::dispatch($scan->id)->afterCommit();
    }
}
