<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Same population as traffic_ip_visits (real app routes, bots
        // excluded) — the analytics /admin/analytics/ip/{ip} drill-down
        // needs the uri dimension too. Same retention for the same reason
        // (config/tracking.php: traffic_ip_retention_days).
        Schema::create('traffic_ip_uri_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('ip', 45);
            $table->string('uri', 500);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamps();

            $table->unique(['date', 'ip', 'uri'], 'traffic_ip_uri_stats_date_ip_uri_unique');
        });

        Schema::create('traffic_referrer_uri_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('host', 255);
            $table->string('uri', 500);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamps();

            $table->unique(['date', 'host', 'uri'], 'traffic_referrer_uri_stats_date_host_uri_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('traffic_referrer_uri_stats');
        Schema::dropIfExists('traffic_ip_uri_stats');
    }
};
