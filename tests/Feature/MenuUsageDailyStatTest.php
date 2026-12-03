<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MenuUsageDailyStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuUsageDailyStatTest extends TestCase
{
    use RefreshDatabase;

    public function test_record_increments_todays_row_for_a_route(): void
    {
        MenuUsageDailyStat::record('admin.members.index');
        MenuUsageDailyStat::record('admin.members.index');

        $this->assertSame(2, MenuUsageDailyStat::where('date', today())->where('route_name', 'admin.members.index')->sole()->hits);
    }

    public function test_hits_for_feature_sums_the_index_route_and_its_sub_routes(): void
    {
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'admin.members.index', 'hits' => 5]);
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'admin.members.edit', 'hits' => 3]);
        // A different feature sharing the "admin.member" text must not bleed in.
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'admin.member-statuses.index', 'hits' => 100]);

        $this->assertSame(8, MenuUsageDailyStat::hitsForFeature('admin.members.index', 30));
    }

    public function test_hits_for_feature_matches_a_flat_route_with_no_sub_routes(): void
    {
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'admin.audit-finances', 'hits' => 4]);
        // Must not bleed into an unrelated route sharing the same text prefix.
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'admin.audit-logs.index', 'hits' => 9]);

        $this->assertSame(4, MenuUsageDailyStat::hitsForFeature('admin.audit-finances', 30));
    }

    public function test_hits_for_feature_respects_the_day_window(): void
    {
        MenuUsageDailyStat::create(['date' => today()->subDays(40), 'route_name' => 'admin.members.index', 'hits' => 5]);
        MenuUsageDailyStat::create(['date' => today()->subDays(5), 'route_name' => 'admin.members.index', 'hits' => 2]);

        $this->assertSame(2, MenuUsageDailyStat::hitsForFeature('admin.members.index', 30));
    }
}
