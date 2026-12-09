<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A medical certificate can carry special-care restrictions even once
 * validated — e.g. a depth limit, a daily dive-count limit, a ban on
 * apnea, or a requirement to dive nitrox only (not air) — set by bureau
 * when reviewing the cert. Visible only to instructors, bureau, and the
 * member themselves (see Document::restrictionBadges()).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->unsignedSmallInteger('restriction_depth_limit_m')->nullable()->after('review_comment');
            $table->unsignedTinyInteger('restriction_dives_per_day')->nullable()->after('restriction_depth_limit_m');
            $table->boolean('restriction_no_apnea')->default(false)->after('restriction_dives_per_day');
            $table->boolean('restriction_nitrox_only')->default(false)->after('restriction_no_apnea');
            $table->string('restriction_notes')->nullable()->after('restriction_nitrox_only');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropColumn(['restriction_depth_limit_m', 'restriction_dives_per_day', 'restriction_no_apnea', 'restriction_nitrox_only', 'restriction_notes']);
        });
    }
};
