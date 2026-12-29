<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\DocumentIntake;
use App\Models\LibraryFile;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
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

        foreach ($intakes as $intake) {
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
            ];
        }

        if ($documents === []) {
            return null;
        }

        $uploader = $intakes->first()->uploaded_by ? User::find($intakes->first()->uploaded_by) : null;

        $pdf = Pdf::loadView('admin.document-intake.bon-a-payer-pdf', [
            'documents' => $documents,
            'excluded' => $excluded,
            'grandTotal' => round($grandTotal, 2),
            'generatedBy' => $uploader?->name,
        ])->setPaper('a4', 'portrait');

        $path = 'library/'.Str::random(40).'.pdf';
        Storage::disk('local')->put($path, $pdf->output());

        $references = implode(', ', array_column($documents, 'reference'));

        return LibraryFile::create([
            'filename' => basename($path),
            'original_name' => 'Bon-a-payer-LAFONT-'.now()->format('Ymd-His').'.pdf',
            'path' => $path,
            'mime_type' => 'application/pdf',
            'size' => Storage::disk('local')->size($path),
            'folder' => '/Bureau/Compta',
            'visibility' => 'bureau',
            'description' => __('Bon à payer LAFONT — bordereau(x) :refs, total :total €.', ['refs' => $references, 'total' => number_format($grandTotal, 2, ',', ' ')]),
            'uploaded_by' => $intakes->first()->uploaded_by,
        ]);
    }
}
