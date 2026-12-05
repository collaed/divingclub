<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\DiveGroupRule;
use App\Models\DiveSite;
use App\Models\Season;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Same bug class as RolePermissionControllerTest/BackupControllerTest/
 * AdminPaymentTest/AdminSettingsTest — these six controllers sat only behind
 * the generic bureau route wall, with no check of their own, letting
 * bureau_finance (who PermissionSeeder's matrix never grants any of
 * "manage articles"/"manage dive sites"/"send newsletters"/"manage seasons")
 * reach them anyway.
 */
class RemainingPermissionGapsTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function bureauFinance(): User
    {
        SpatieRole::findOrCreate('bureau_finance', 'web');
        $user = $this->createBureauUser();
        $user->syncRoles(['bureau_finance']);

        return $user;
    }

    public function test_bureau_finance_cannot_manage_newsletters(): void
    {
        $finance = $this->bureauFinance();

        $this->actingAs($finance)->get(route('admin.newsletters.index'))->assertStatus(403);
        $this->actingAs($finance)->post(route('admin.newsletters.store'), ['title' => 'X', 'month' => '2027-01', 'slots' => []])->assertStatus(403);
    }

    public function test_bureau_finance_cannot_manage_articles_or_menu_items(): void
    {
        $finance = $this->bureauFinance();

        $this->actingAs($finance)->get(route('admin.articles.index'))->assertStatus(403);
        $this->actingAs($finance)->postJson(route('admin.menu-items.store'), ['type' => 'dropdown', 'label' => 'X'])->assertStatus(403);
    }

    public function test_bureau_finance_cannot_manage_dive_sites_or_dive_group_rules(): void
    {
        $finance = $this->bureauFinance();
        $site = DiveSite::create(['name' => 'Test Site', 'country' => 'LU']);
        $rule = DiveGroupRule::create([
            'name' => 'Test Rule', 'scope' => 'global', 'diver_condition' => 'any',
            'dive_mode' => 'supervised', 'min_leader_rank' => 1, 'leader_category' => 'diver',
            'max_depth' => 20, 'max_group_size' => 4,
        ]);

        $this->actingAs($finance)->get(route('admin.dive-sites.index'))->assertStatus(403);
        $this->actingAs($finance)->put(route('admin.dive-sites.update', $site), ['name' => 'Hacked'])->assertStatus(403);
        $this->actingAs($finance)->put(route('admin.dive-group-rules.update', $rule), ['max_depth' => 99])->assertStatus(403);
    }

    public function test_bureau_finance_cannot_manage_seasons(): void
    {
        $finance = $this->bureauFinance();
        $season = Season::factory()->create(['year' => '2027', 'start_date' => '2026-09-01']);

        $this->actingAs($finance)->get(route('admin.seasons.index'))->assertStatus(403);
        $this->actingAs($finance)->delete(route('admin.seasons.destroy', $season))->assertStatus(403);
    }

    public function test_bureau_master_can_still_reach_all_six(): void
    {
        $master = $this->createBureauUser();
        $season = Season::factory()->create(['year' => '2027', 'start_date' => '2026-09-01']);

        $this->actingAs($master)->get(route('admin.newsletters.index'))->assertOk();
        $this->actingAs($master)->get(route('admin.articles.index'))->assertOk();
        $this->actingAs($master)->get(route('admin.dive-sites.index'))->assertOk();
        $this->actingAs($master)->get(route('admin.dive-group-rules.index'))->assertOk();
        $this->actingAs($master)->get(route('admin.seasons.index'))->assertOk();
        $this->actingAs($master)->get(route('admin.menu-items.index'))->assertOk();
    }
}
