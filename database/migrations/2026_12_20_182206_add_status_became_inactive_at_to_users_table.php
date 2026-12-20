<?php

use App\Models\MemberStatus;
use App\Models\ThemeSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('status_became_inactive_at')->nullable()->after('status_id');
        });

        // Backfill for members already "former" before this column existed.
        // There's no historical record of the exact day they lapsed, so the
        // row's own last-modified time is the best available approximation
        // (most lapsed accounts go untouched afterwards).
        $inactiveIds = MemberStatus::inactiveIds();
        if ($inactiveIds->isNotEmpty()) {
            DB::table('users')
                ->whereIn('status_id', $inactiveIds)
                ->whereNull('status_became_inactive_at')
                ->update(['status_became_inactive_at' => DB::raw('updated_at')]);
        }

        ThemeSetting::firstOrCreate(
            ['key' => 'member_data_retention_years'],
            ['value' => '3']
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('status_became_inactive_at');
        });

        ThemeSetting::where('key', 'member_data_retention_years')->delete();
    }
};
