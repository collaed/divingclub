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
        Schema::table('events', function (Blueprint $table) {
            $table->string('weather', 120)->nullable()->after('location');
            $table->string('boat_name', 120)->nullable()->after('weather');
            $table->string('boat_registration', 40)->nullable()->after('boat_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['weather', 'boat_name', 'boat_registration']);
        });
    }
};
