<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\PaginatesFromRequest;
use App\Http\Controllers\Controller;
use App\Jobs\ClassifyDocumentIntake;
use App\Models\DocumentIntake;
use App\Models\Federation;
use App\Services\InsuranceBonAPayerService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared upload point for the two OCR-driven bureau intake pipelines
 * (federation licence scans, bank statements) — a document dropped here is
 * classified automatically and routed to whichever existing screen/queue
 * handles that type. Neither pipeline's own review flow changes; this is
 * only the entry point and a record of what was assumed.
 */
class DocumentIntakeController extends Controller
{
    use PaginatesFromRequest;

    public function index(Request $request): View
    {
        $intakes = DocumentIntake::with(['federation', 'licenceScan', 'uploader'])
            ->latest()
            ->paginate($this->perPage(20));

        $federations = Federation::active()->orderBy('acronym')->get();

        // The warnings panel for whoever just uploaded a batch — scoped to
        // their own batch_id and their own uploads, so sharing the URL
        // doesn't leak someone else's warnings.
        $batchIntakes = $request->filled('batch')
            ? DocumentIntake::where('batch_id', $request->string('batch'))->where('uploaded_by', auth()->id())->get()
            : collect();
        $batchSummary = $batchIntakes->isNotEmpty() ? $this->summarizeBatch($batchIntakes) : null;

        // Batches still needing attention are shown to every bureau user,
        // not just the uploader — the queue finishes async and they may
        // have left the page by the time a sibling fails. A batch on
        // 'hold_all' stays here (with just the upgrade option) until every
        // failed sibling is either fixed or the decision is upgraded.
        $awaitingDecision = DocumentIntake::where('detected_type', 'insurance_invoice')
            ->where(fn ($q) => $q->whereNull('batch_decision')->orWhere('batch_decision', 'hold_all'))
            ->whereNotNull('batch_id')
            ->get()
            ->groupBy('batch_id')
            ->filter(function (Collection $batch): bool {
                // Still uploading/classifying — too early to ask.
                if ($batch->contains('status', 'processing')) {
                    return false;
                }

                $eligible = $batch->whereNotIn('status', ['failed', 'duplicate']);
                // A recap already went out for this batch — it's in
                // addendum mode now, no upfront decision applies to it.
                if ($eligible->contains(fn (DocumentIntake $i): bool => $i->bon_a_payer_file_id !== null)) {
                    return false;
                }

                return $batch->contains('status', 'failed') && $eligible->isNotEmpty();
            })
            ->map(fn (Collection $batch): ?string => $batch->first()->batch_decision);

        $ffessmOverlaps = $this->ffessmOverlaps();

        return view('admin.document-intake.index', compact('intakes', 'federations', 'batchSummary', 'awaitingDecision', 'ffessmOverlaps'));
    }

    /**
     * Two FFESSM invoices whose billing periods overlap is the only
     * generic, always-fresh signal that one of them was retracted and
     * reissued (the PDF itself never says so) — computed here, across every
     * invoice regardless of which was imported first, rather than stamped
     * once at import time, so the flag never goes stale and shows on both
     * sides of the pair.
     *
     * @return array<int, array<int, array{number: string|null, period_start: string, period_end: string}>>
     */
    private function ffessmOverlaps(): array
    {
        $invoices = DocumentIntake::where('detected_type', 'ffessm_invoice')
            ->whereNotIn('status', ['failed', 'duplicate'])
            ->whereNotNull('import_result')
            ->get()
            ->filter(fn (DocumentIntake $i): bool => ($i->import_result['period_start'] ?? null) !== null && ($i->import_result['period_end'] ?? null) !== null)
            ->values();

        $overlaps = [];
        foreach ($invoices as $a) {
            $aStart = Carbon::createFromFormat('d/m/Y', $a->import_result['period_start']);
            $aEnd = Carbon::createFromFormat('d/m/Y', $a->import_result['period_end']);
            foreach ($invoices as $b) {
                if ($a->id === $b->id) {
                    continue;
                }
                $bStart = Carbon::createFromFormat('d/m/Y', $b->import_result['period_start']);
                $bEnd = Carbon::createFromFormat('d/m/Y', $b->import_result['period_end']);
                if ($bStart->lte($aEnd) && $bEnd->gte($aStart)) {
                    $overlaps[$a->id][] = [
                        'number' => $b->import_result['invoice_number'] ?? null,
                        'period_start' => $b->import_result['period_start'],
                        'period_end' => $b->import_result['period_end'],
                    ];
                }
            }
        }

        return $overlaps;
    }

    /**
     * Records the bureau's upfront decision for a batch that finished with
     * a mix of failed and payable documents, then immediately applies it —
     * the decision alone determines what happens, so this is the only time
     * it's asked. Locking the batch's own rows is what keeps this from
     * racing a queue worker finishing a late retry at the same moment.
     */
    public function batchDecision(Request $request, string $batchId): RedirectResponse
    {
        $decision = $request->validate([
            'decision' => 'required|in:'.implode(',', DocumentIntake::BATCH_DECISIONS),
        ])['decision'];

        DB::transaction(function () use ($batchId, $decision): void {
            $batch = DocumentIntake::where('batch_id', $batchId)->lockForUpdate()->get();
            if ($batch->isEmpty() || $batch->first()->batch_decision === 'generate_partial') {
                // Already fully resolved, or the batch doesn't exist — never
                // downgrade from generate_partial back to hold_all.
                return;
            }

            DocumentIntake::where('batch_id', $batchId)->update(['batch_decision' => $decision]);

            // A sibling is still being classified — the job's own
            // maybeFinalizeBatch() will apply the now-recorded decision
            // once it finishes; finalizing early here would wrongly treat
            // it as "never coming" and addend it later instead of including it.
            if ($batch->contains('status', 'processing')) {
                return;
            }

            app(InsuranceBonAPayerService::class)->finalizeBatch(DocumentIntake::where('batch_id', $batchId)->get());
        });

        return back()->with('success', __('Decision recorded.'));
    }

    /**
     * Builds the uploader's own upload-batch panel: one line per document,
     * every member name flagged red (couldn't be matched/reconciled at all)
     * or amber (resolved, but worth a second look) across the whole batch,
     * and the resulting "Bon à payer" total(s) once generated — a batch can
     * reference more than one file once an addendum exists alongside the
     * original.
     *
     * @param  Collection<int, DocumentIntake>  $batchIntakes
     * @return array{documents: array<int, array{filename: string, status: string, number: string|null, rows: int|null, total: float|null, error: string|null}>, red: array<int, string>, amber: array<int, string>, grandTotal: float, bonAPayerFileIds: array<int, int>, stillProcessing: bool}
     */
    private function summarizeBatch(Collection $batchIntakes): array
    {
        $documents = [];
        $red = [];
        $amber = [];
        $grandTotal = 0.0;
        $bonAPayerFileIds = [];

        foreach ($batchIntakes as $intake) {
            $result = $intake->import_result ?? [];
            $documents[] = [
                'filename' => $intake->original_filename,
                'status' => $intake->status,
                'number' => $result['bordereau_number'] ?? $intake->bordereau_number,
                'rows' => $result['rows'] ?? null,
                'total' => $result['declared_total'] ?? null,
                'error' => $intake->error,
            ];

            if ($intake->detected_type !== 'insurance_invoice' || $intake->status === 'duplicate') {
                continue;
            }

            $grandTotal += $result['declared_total'] ?? 0.0;
            if ($intake->bon_a_payer_file_id !== null) {
                $bonAPayerFileIds[] = $intake->bon_a_payer_file_id;
            }

            foreach ([...($result['unmatched'] ?? []), ...($result['ambiguous'] ?? []), ...($result['no_payment_found'] ?? [])] as $name) {
                $red[] = $name;
            }
            foreach ([...($result['caught_up_registrations'] ?? []), ...($result['unreconciled_payments'] ?? [])] as $name) {
                $amber[] = $name;
            }
            foreach ($result['registration_date_mismatches'] ?? [] as $mismatch) {
                $amber[] = __(':name (:days day(s) off)', ['name' => $mismatch['name'], 'days' => $mismatch['days']]);
            }
        }

        return [
            'documents' => $documents,
            'red' => array_values(array_unique($red)),
            'amber' => array_values(array_unique($amber)),
            'grandTotal' => round($grandTotal, 2),
            'bonAPayerFileIds' => array_values(array_unique($bonAPayerFileIds)),
            'stillProcessing' => $batchIntakes->contains('status', 'processing'),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        // The generic zone sends no intake_type and keeps today's pdf/image
        // auto-classify behavior unchanged; the dedicated licence-scan and
        // FFESSM-brevet zones each declare their own type up front, so the
        // mimetypes accepted narrow to whatever that zone actually sends.
        $request->validate([
            'intake_type' => 'nullable|in:licence_scan,bank_statement,ffessm_brevet,insurance_invoice,ffessm_invoice',
            'federation_id' => 'nullable|exists:federations,id',
            'files' => 'required|array|min:1',
            // 5MB is generous for a scanned document and keeps the limit under
            // SonarCloud's 8MB permissive-upload-size threshold (php:S5693).
            'files.*' => match ($request->input('intake_type')) {
                'ffessm_brevet' => 'file|mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel|max:5120',
                // A licence scan is as often a scanned PDF (see
                // ProcessLicenceScan's pdftoppm conversion, and FLASSA's
                // PDF-only metadata/text handling) as a photographed card.
                'licence_scan' => 'file|mimetypes:application/pdf,image/jpeg,image/png|max:5120',
                // The bank statement zone accepts the bank's own PDF export
                // (OCR'd/text-parsed) or its XLSX account-history export
                // (parsed directly, no OCR — see BankReconciliationService::parseXlsxStatement()).
                'bank_statement' => 'file|mimetypes:application/pdf,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel|max:5120',
                // An insurer's bordereau is always a generated PDF, never a scan.
                'insurance_invoice' => 'file|mimetypes:application/pdf|max:5120',
                // FFESSM's recurring licence/brevet invoice is also always a generated PDF.
                'ffessm_invoice' => 'file|mimetypes:application/pdf|max:5120',
                default => 'file|mimetypes:application/pdf,image/jpeg,image/png|max:5120',
            },
        ]);

        $intakeType = $request->input('intake_type');
        $federationId = $intakeType === 'licence_scan' && $request->filled('federation_id') ? (int) $request->input('federation_id') : null;
        // Every file submitted together shares one batch_id — this is what
        // lets a batch of insurance bordereaux be recapped into a single
        // "Bon à payer" once every file in it has finished processing (see
        // ClassifyDocumentIntake::maybeFinalizeBatch()). Harmless for every
        // other intake type, which never reads it.
        $batchId = (string) Str::uuid();

        foreach ($request->file('files') as $file) {
            $path = $file->store('document-intake/uploads', 'local');

            $intake = DocumentIntake::create([
                'original_filename' => $file->getClientOriginalName(),
                'file_path' => $path,
                'status' => 'processing',
                'uploaded_by' => auth()->id(),
                'batch_id' => $batchId,
            ]);

            ClassifyDocumentIntake::dispatch($intake->id, $intakeType, $federationId)->afterCommit();
        }

        return redirect()->route('admin.document-intake.index', ['batch' => $batchId])
            ->with('success', __(':count file(s) queued for classification.', ['count' => count($request->file('files'))]));
    }

    public function reclassify(Request $request, DocumentIntake $intake): RedirectResponse
    {
        $v = $request->validate([
            'type' => 'required|in:licence_scan,bank_statement,ffessm_brevet,insurance_invoice,ffessm_invoice',
            'federation_id' => 'required_if:type,licence_scan|nullable|exists:federations,id',
        ]);

        $intake->update(['status' => 'processing', 'error' => null]);

        ClassifyDocumentIntake::dispatch($intake->id, $v['type'], $v['federation_id'] ?? null)->afterCommit();

        return back()->with('success', __('Reclassifying — refresh in a moment.'));
    }
}
