<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('equipment', function (Blueprint $table) {
            $table->date('last_seen_at')->nullable()->after('last_inventory_date');
        });

        // Backfill from loan history — done in PHP rather than raw SQL since
        // GREATEST() isn't portable to SQLite (MySQL/Postgres both have it).
        DB::table('equipment_loans')
            ->selectRaw('equipment_id, MAX(loaned_at) as max_loaned, MAX(returned_at) as max_returned')
            ->groupBy('equipment_id')
            ->get()
            ->each(function (object $row): void {
                $dates = array_filter([$row->max_loaned, $row->max_returned]);
                if ($dates === []) {
                    return;
                }
                DB::table('equipment')->where('id', $row->equipment_id)->update(['last_seen_at' => max($dates)]);
            });
        // Override with inventory date if more recent
        DB::statement('
            UPDATE equipment SET last_seen_at = last_inventory_date
            WHERE last_inventory_date IS NOT NULL AND (last_seen_at IS NULL OR last_inventory_date > last_seen_at)
        ');
    }

    public function down(): void
    {
        Schema::table('equipment', fn (Blueprint $t) => $t->dropColumn('last_seen_at'));
    }
};
