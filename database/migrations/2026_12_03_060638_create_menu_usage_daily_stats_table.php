<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_usage_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('route_name', 150);
            $table->unsignedInteger('hits')->default(0);
            $table->timestamps();

            $table->unique(['date', 'route_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_usage_daily_stats');
    }
};
