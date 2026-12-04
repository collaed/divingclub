<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_expected', function (Blueprint $table) {
            $table->foreignId('bank_transaction_id')->nullable()->after('id')->constrained('bank_transactions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payment_expected', function (Blueprint $table) {
            $table->dropColumn('bank_transaction_id');
        });
    }
};
