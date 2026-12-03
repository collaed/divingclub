<?php

namespace Tests\Feature\Admin;

use App\Models\Article;
use App\Models\MenuItem;
use App\Models\MenuUsageDailyStat;
use App\Models\TrafficDailyStat;
use App\Models\TrafficIpUriStat;
use App\Models\TrafficIpVisit;
use App\Models\TrafficReferrerUriStat;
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

    public function test_least_accessed_pages_lists_real_hits_ascending(): void
    {
        TrafficUriStat::create(['date' => today(), 'uri' => '/busy', 'is_bot' => false, 'hits' => 500]);
        TrafficUriStat::create(['date' => today(), 'uri' => '/quiet', 'is_bot' => false, 'hits' => 1]);
        TrafficUriStat::create(['date' => today(), 'uri' => '/.env', 'is_bot' => true, 'hits' => 2]);

        $response = $this->actingAs($this->createBureauUser())->get(route('admin.analytics.index'));

        $response->assertOk()->assertSeeInOrder(['/quiet', '/busy']);
    }

    public function test_ip_drill_down_shows_its_uris(): void
    {
        TrafficIpUriStat::create(['date' => today(), 'ip' => '203.0.113.5', 'uri' => '/events', 'hits' => 4]);

        $this->actingAs($this->createBureauUser())
            ->get(route('admin.analytics.ip', '203.0.113.5'))
            ->assertOk()
            ->assertSee('/events')
            ->assertSee('4');
    }

    public function test_referrer_drill_down_shows_its_uris(): void
    {
        TrafficReferrerUriStat::create(['date' => today(), 'host' => 'www.google.com', 'uri' => '/events', 'hits' => 7]);

        $this->actingAs($this->createBureauUser())
            ->get(route('admin.analytics.referrer', 'www.google.com'))
            ->assertOk()
            ->assertSee('/events')
            ->assertSee('7');
    }

    public function test_uri_drill_down_shows_trend_and_contributors(): void
    {
        TrafficUriStat::create(['date' => today(), 'uri' => '/events', 'is_bot' => false, 'hits' => 9]);
        TrafficIpUriStat::create(['date' => today(), 'ip' => '203.0.113.5', 'uri' => '/events', 'hits' => 9]);
        TrafficReferrerUriStat::create(['date' => today(), 'host' => 'www.google.com', 'uri' => '/events', 'hits' => 3]);

        $this->actingAs($this->createBureauUser())
            ->get(route('admin.analytics.uri', ['uri' => '/events']))
            ->assertOk()
            ->assertSee('203.0.113.5')
            ->assertSee('www.google.com');
    }

    public function test_drill_down_pages_require_the_permission_too(): void
    {
        $member = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'm'.uniqid().'@t.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1, 'email_verified_at' => now(),
        ]);
        $member->assignRole('member');

        $this->actingAs($member)->get(route('admin.analytics.ip', '203.0.113.5'))->assertForbidden();
    }

    public function test_menu_usage_lists_every_catalog_item_least_used_first(): void
    {
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'admin.members.index', 'hits' => 50]);
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'admin.members.show', 'hits' => 20]);
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'admin.partnerships.index', 'hits' => 1]);

        $response = $this->actingAs($this->createBureauUser())->get(route('admin.analytics.menu-usage'));

        $response->assertOk()
            ->assertSee(__('Partners'))
            ->assertSee(__('Members'))
            ->assertSeeInOrder([__('Partners'), __('Members')]);
    }

    public function test_menu_usage_includes_member_and_public_nav_items_colour_coded_by_audience(): void
    {
        $about = MenuItem::create(['type' => 'dropdown', 'label' => 'About', 'auth_required' => null]);
        $dues = MenuItem::create(['parent_id' => $about->id, 'type' => 'link', 'label' => 'Membership Fees', 'link_type' => 'route', 'target' => 'dues.show']);

        $calendar = MenuItem::create(['type' => 'dropdown', 'label' => 'Calendar', 'auth_required' => true]);
        $events = MenuItem::create(['parent_id' => $calendar->id, 'type' => 'link', 'label' => 'Events', 'link_type' => 'route', 'target' => 'events.index']);
        $availability = MenuItem::create(['parent_id' => $calendar->id, 'type' => 'link', 'label' => 'Instructor Availability', 'link_type' => 'route', 'target' => 'availability.index', 'roles' => ['instructor']]);

        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'dues.show', 'hits' => 3]);
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'events.index', 'hits' => 9]);
        MenuUsageDailyStat::create(['date' => today(), 'route_name' => 'availability.index', 'hits' => 2]);

        $response = $this->actingAs($this->createBureauUser())->get(route('admin.analytics.menu-usage'));

        $response->assertOk()
            ->assertSee(__('Membership Fees'))
            ->assertSee(__('Events'))
            ->assertSee(__('Instructor Availability'))
            ->assertSee('table-light', false)   // public
            ->assertSee('table-info', false)    // member
            ->assertSee('table-primary', false); // bureau (both the sidebar catalog and this role-gated nav item)
    }

    public function test_menu_usage_lists_article_and_url_links_as_not_tracked(): void
    {
        $article = Article::factory()->create(['title' => 'Our Values']);
        $about = MenuItem::create(['type' => 'dropdown', 'label' => 'About']);
        MenuItem::create(['parent_id' => $about->id, 'type' => 'link', 'link_type' => 'article', 'article_id' => $article->id]);
        MenuItem::create(['parent_id' => $about->id, 'type' => 'link', 'label' => 'Horizon', 'link_type' => 'url', 'target' => '/horizon']);

        $response = $this->actingAs($this->createBureauUser())->get(route('admin.analytics.menu-usage'));

        $response->assertOk()
            ->assertSee(__('Our Values'))
            ->assertSee(__('Horizon'))
            ->assertSee(__('Not tracked'));
    }

    public function test_menu_usage_requires_the_permission_too(): void
    {
        $member = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'm'.uniqid().'@t.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1, 'email_verified_at' => now(),
        ]);
        $member->assignRole('member');

        $this->actingAs($member)->get(route('admin.analytics.menu-usage'))->assertForbidden();
    }
}
