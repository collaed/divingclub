<?php

namespace Tests\Feature\Admin;

use App\Models\TrafficDailyStat;
use App\Models\TrafficIpVisit;
use App\Models\TrafficUriStat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

#[Group('p2')]
class AnalyticsPageTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Permission::findOrCreate('view analytics', 'web');
    }

    public function test_bureau_master_can_open_analytics(): void
    {
        $this->actingAs($this->createBureauUser())
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->assertSee(__('Site analytics'));
    }

    public function test_shows_traffic_data_from_the_sync_tables(): void
    {
        TrafficDailyStat::create(['date' => today(), 'total_requests' => 42, 'anon_requests' => 10, 'bot_requests' => 5, 'unique_ips' => 8]);
        TrafficUriStat::create(['date' => today(), 'uri' => '/events', 'is_bot' => false, 'hits' => 20]);
        TrafficIpVisit::create(['date' => today(), 'ip' => '203.0.113.5', 'hits' => 3]);

        $this->actingAs($this->createBureauUser())
            ->get(route('admin.analytics.index'))
            ->assertOk()
            ->assertSee('/events')
            ->assertSee('203.0.113.5');
    }

    public function test_member_without_the_permission_is_denied(): void
    {
        $member = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'm'.uniqid().'@t.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1, 'email_verified_at' => now(),
        ]);
        $member->assignRole('member');

        $this->actingAs($member)->get(route('admin.analytics.index'))->assertForbidden();
    }
}
