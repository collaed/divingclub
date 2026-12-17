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
        Schema::table('email_log', function (Blueprint $table) {
            $table->string('provider_message_id')->nullable()->after('provider');
            $table->index(['provider', 'provider_message_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('email_log', function (Blueprint $table) {
            $table->dropIndex(['provider', 'provider_message_id']);
            $table->dropColumn('provider_message_id');
        });
    }
};
