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
        Schema::table('member_details', function (Blueprint $table) {
            // Dependant profile (e.g. a child brought to the pool) with a
            // system-generated placeholder in users.primary_email — not a
            // real address, so mass mail and voting-link sending must skip
            // them. Guardianship is still the existing admin-vetted
            // guardian_links table, not a new authority.
            $table->boolean('no_personal_email')->default(false)->after('family_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('member_details', function (Blueprint $table) {
            $table->dropColumn('no_personal_email');
        });
    }
};
