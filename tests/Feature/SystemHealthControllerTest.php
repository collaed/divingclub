<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MemberDetail;
use App\Models\SystemFinding;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class SystemHealthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $roleTable = \Schema::hasTable('legacy_roles') ? 'legacy_roles' : 'roles';
        DB::table($roleTable)->insertOrIgnore(['id' => 2, 'name' => 'Member', 'slug' => 'member']);
        DB::table($roleTable)->insertOrIgnore(['id' => 6, 'name' => 'Bureau Master', 'slug' => 'bureau_master']);
        DB::table('member_statuses')->insertOrIgnore(['id' => 1, 'name' => 'Active', 'slug' => 'active']);
        foreach (['member', 'bureau_master'] as $r) {
            SpatieRole::findOrCreate($r, 'web');
        }
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['status_id' => 1]);
        $u->assignRole($role);
        MemberDetail::factory()->create(['user_id' => $u->id, 'first_name' => 'Jane', 'last_name' => 'Doe']);

        return $u;
    }

    public function test_only_bureau_master_can_view_the_page(): void
    {
        $this->actingAs($this->user('member'))->get('/admin/system-health')->assertForbidden();
        $this->actingAs($this->user('bureau_master'))->get('/admin/system-health')->assertOk();
    }

    public function test_active_findings_render_grouped_by_category(): void
    {
        SystemFinding::record('disk-usage', SystemFinding::CATEGORY_INFRA, SystemFinding::SEVERITY_WARNING, 'Disk 90% full');
        SystemFinding::record('kernel-stale', SystemFinding::CATEGORY_SECURITY, SystemFinding::SEVERITY_INFO, 'Kernel stale');

        $this->actingAs($this->user('bureau_master'))->get('/admin/system-health')
            ->assertOk()->assertSee('Disk 90% full')->assertSee('Kernel stale');
    }

    public function test_resolved_findings_do_not_render(): void
    {
        SystemFinding::record('old-finding', SystemFinding::CATEGORY_QUALITY, SystemFinding::SEVERITY_OK, 'Should not show');
        SystemFinding::resolve('old-finding');

        $this->actingAs($this->user('bureau_master'))->get('/admin/system-health')
            ->assertOk()->assertDontSee('Should not show');
    }

    public function test_dismiss_resolves_the_finding(): void
    {
        $finding = SystemFinding::record('stale-pr', SystemFinding::CATEGORY_SECURITY, SystemFinding::SEVERITY_INFO, 'PR open 10 days');

        $this->actingAs($this->user('bureau_master'))
            ->post("/admin/system-health/{$finding->id}/dismiss")
            ->assertRedirect();

        $this->assertNotNull($finding->fresh()->resolved_at);
    }

    public function test_member_cannot_dismiss(): void
    {
        $finding = SystemFinding::record('stale-pr', SystemFinding::CATEGORY_SECURITY, SystemFinding::SEVERITY_INFO, 'PR open 10 days');

        $this->actingAs($this->user('member'))
            ->post("/admin/system-health/{$finding->id}/dismiss")
            ->assertForbidden();
    }
}
