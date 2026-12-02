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
        Schema::table('traffic_daily_stats', function (Blueprint $table) {
            $table->unsignedBigInteger('total_bytes')->default(0)->after('unique_ips');
            $table->double('duration_sum')->default(0)->after('total_bytes');
            $table->unsignedInteger('status_2xx')->default(0)->after('duration_sum');
            $table->unsignedInteger('status_3xx')->default(0)->after('status_2xx');
            $table->unsignedInteger('status_4xx')->default(0)->after('status_3xx');
            $table->unsignedInteger('status_5xx')->default(0)->after('status_4xx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('traffic_daily_stats', function (Blueprint $table) {
            $table->dropColumn(['total_bytes', 'duration_sum', 'status_2xx', 'status_3xx', 'status_4xx', 'status_5xx']);
        });
    }
};
