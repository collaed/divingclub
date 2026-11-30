<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traffic_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->unsignedInteger('total_requests')->default(0);
            $table->unsignedInteger('anon_requests')->default(0);
            $table->unsignedInteger('bot_requests')->default(0);
            $table->unsignedInteger('unique_ips')->default(0);
            $table->timestamps();

            $table->unique('date');
        });

        Schema::create('traffic_uri_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('uri', 500);
            $table->boolean('is_bot')->default(false);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamps();

            $table->unique(['date', 'uri', 'is_bot'], 'traffic_uri_stats_date_uri_bot_unique');
        });

        // Only real app routes, bots excluded — the most identifying of the
        // three tables, so it gets the shortest retention (see config/tracking.php).
        Schema::create('traffic_ip_visits', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('ip', 45);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamps();

            $table->unique(['date', 'ip']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('traffic_ip_visits');
        Schema::dropIfExists('traffic_uri_stats');
        Schema::dropIfExists('traffic_daily_stats');
    }
};
