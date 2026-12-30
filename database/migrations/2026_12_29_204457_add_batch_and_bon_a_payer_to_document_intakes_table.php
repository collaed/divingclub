<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('document_intakes', function (Blueprint $table) {
            $table->string('batch_id')->nullable()->index()->after('uploaded_by');
            $table->foreignId('bon_a_payer_file_id')->nullable()->after('batch_id')->constrained('library_files')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('document_intakes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bon_a_payer_file_id');
            $table->dropColumn('batch_id');
        });
    }
};
