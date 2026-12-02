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
        // Non-bot requests only — bots run around the clock fairly evenly,
        // which would wash out the real usage-pattern signal this feeds
        // (the /admin/analytics day-of-week x hour heatmap).
        Schema::create('traffic_hourly_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedTinyInteger('hour');
            $table->unsignedInteger('total_requests')->default(0);
            $table->timestamps();

            $table->unique(['date', 'hour']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('traffic_hourly_stats');
    }
};
