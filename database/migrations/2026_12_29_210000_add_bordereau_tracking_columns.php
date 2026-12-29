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
            $table->string('bordereau_number')->nullable()->index()->after('bon_a_payer_file_id');
            $table->foreignId('library_file_id')->nullable()->after('bordereau_number')->constrained('library_files')->nullOnDelete();
        });

        Schema::table('member_licences', function (Blueprint $table) {
            $table->foreignId('bordereau_library_file_id')->nullable()->after('registration_date')->constrained('library_files')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('member_licences', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bordereau_library_file_id');
        });

        Schema::table('document_intakes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('library_file_id');
            $table->dropColumn('bordereau_number');
        });
    }
};
