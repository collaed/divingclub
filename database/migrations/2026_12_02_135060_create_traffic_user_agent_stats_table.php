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
        // Non-bot requests only — a scanner's User-Agent isn't a "browser" or
        // "device" in any meaningful sense for this breakdown.
        Schema::create('traffic_user_agent_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('browser', 30);
            $table->string('device', 20);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamps();

            $table->unique(['date', 'browser', 'device']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('traffic_user_agent_stats');
    }
};
