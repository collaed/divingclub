<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Before this release, generating a batch's Bon à payer stamped
     * bon_a_payer_file_id on every row sharing its batch_id — including a
     * failed/duplicate one excluded from the PDF, and any unrelated
     * document type in a mixed batch. finalizeBatch() now reads that
     * stamp as "this invoice's amount is already reflected somewhere",
     * so a legacy over-broad stamp would make a later-successful retry
     * of a previously-failed sibling silently skip it instead of
     * producing an addendum.
     */
    public function up(): void
    {
        DB::table('document_intakes')
            ->whereNotNull('bon_a_payer_file_id')
            ->where(function ($query) {
                $query->whereIn('status', ['failed', 'duplicate'])
                    ->orWhere('detected_type', '!=', 'insurance_invoice')
                    ->orWhereNull('detected_type');
            })
            ->update(['bon_a_payer_file_id' => null]);
    }

    /**
     * Not reversible — the original stamps are gone, not recorded here.
     */
    public function down(): void
    {
        //
    }
};
