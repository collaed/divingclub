<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CertificationLevel;
use App\Models\DiveGroup;
use App\Models\DiveGroupMember;
use App\Models\DiveSite;
use App\Models\Document;
use App\Models\Event;
use App\Models\Federation;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

/**
 * Supervised/autonomous is no longer an organizer choice — it's derived from
 * who leads the group (DiveGroup::autoDiveMode()) and re-derived by
 * DiveGroupController every time membership or the leader changes. Planned
 * depth is capped at the event's dive site max_depth instead of being a free
 * number.
 */
class DiveGroupAutoModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::upsert([['id' => 2, 'name' => 'Member', 'slug' => 'member']], ['id']);
        MemberStatus::upsert([['id' => 1, 'name' => 'Active', 'slug' => 'active']], ['id']);
        foreach (['member', 'bureau_master'] as $r) {
            SpatieRole::findOrCreate($r, 'web');
        }
    }

    private function bureauMaster(): User
    {
        $u = User::factory()->create(['status_id' => 1, 'email_verified_at' => now()]);
        $u->assignRole('bureau_master');
        MemberDetail::factory()->create(['user_id' => $u->id]);

        return $u;
    }

    private function diver(string $lastName, string $category = 'diver', int $rank = 20): User
    {
        $u = User::factory()->create(['status_id' => 1, 'email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $u->id, 'first_name' => 'Test', 'last_name' => $lastName]);

        $federation = Federation::firstOrCreate(['acronym' => 'FFESSM'], ['full_name' => 'FFESSM', 'visibility' => 'active']);
        $cert = CertificationLevel::create([
            'federation_id' => $federation->id, 'code' => $category.'-'.$rank, 'name' => $category, 'category' => $category, 'discipline' => 'scuba', 'rank' => $rank,
        ]);
        $u->certificationLevels()->attach($cert->id, ['is_primary' => true, 'display_priority' => 1]);

        return $u;
    }

    private function event(?int $diveSiteMaxDepth = null): Event
    {
        $bureau = $this->bureauMaster();
        $siteId = null;
        if ($diveSiteMaxDepth !== null) {
            $siteId = DiveSite::create(['name' => 'Test Site', 'max_depth' => $diveSiteMaxDepth])->id;
        }

        return Event::create([
            'title' => 'Sortie test', 'event_type' => 'dive', 'event_date' => now()->addWeek(),
            'status' => 'scheduled', 'created_by' => $bureau->id, 'dive_site_id' => $siteId,
        ]);
    }

    public function test_a_new_group_with_no_members_defaults_to_autonomous(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event();

        $this->actingAs($bureau)->post("/events/{$event->id}/dive-groups", ['name' => 'G1'])->assertRedirect();

        $this->assertSame('autonomous', DiveGroup::where('name', 'G1')->sole()->dive_mode);
    }

    public function test_adding_an_instructor_as_leader_marks_the_group_supervised(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event();
        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'created_by' => $bureau->id]);
        $instructor = $this->diver('Instructeur', category: 'instructor', rank: 150);

        $this->actingAs($bureau)->post("/dive-groups/{$group->id}/members", [
            'user_id' => $instructor->id, 'role' => 'leader',
        ])->assertRedirect();

        $this->assertSame('supervised', $group->fresh()->dive_mode);
    }

    public function test_adding_a_qualified_diver_as_leader_keeps_the_group_autonomous(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event();
        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'created_by' => $bureau->id]);
        $guide = $this->diver('Guide', category: 'diver', rank: 90);

        $this->actingAs($bureau)->post("/dive-groups/{$group->id}/members", [
            'user_id' => $guide->id, 'role' => 'leader',
        ])->assertRedirect();

        $this->assertSame('autonomous', $group->fresh()->dive_mode);
    }

    public function test_removing_the_leader_reverts_the_group_to_autonomous(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event();
        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'created_by' => $bureau->id]);
        $instructor = $this->diver('Instructeur', category: 'instructor', rank: 150);
        $member = DiveGroupMember::create(['dive_group_id' => $group->id, 'user_id' => $instructor->id, 'role' => 'leader']);
        $group->update(['dive_mode' => 'supervised']);

        $this->actingAs($bureau)->delete("/dive-group-members/{$member->id}")->assertRedirect();

        $this->assertSame('autonomous', $group->fresh()->dive_mode);
    }

    public function test_toggling_a_diver_to_leader_recomputes_the_mode(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event();
        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'created_by' => $bureau->id]);
        $instructor = $this->diver('Instructeur', category: 'instructor', rank: 150);
        $member = DiveGroupMember::create(['dive_group_id' => $group->id, 'user_id' => $instructor->id, 'role' => 'diver']);

        $this->actingAs($bureau)->post("/dive-group-members/{$member->id}/toggle-leader")->assertRedirect();

        $this->assertSame('supervised', $group->fresh()->dive_mode);
    }

    public function test_promoting_a_second_member_demotes_the_existing_leader(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event();
        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'created_by' => $bureau->id]);
        $firstInstructor = $this->diver('Premier', category: 'instructor', rank: 150);
        $secondInstructor = $this->diver('Second', category: 'instructor', rank: 151);
        $firstMember = DiveGroupMember::create(['dive_group_id' => $group->id, 'user_id' => $firstInstructor->id, 'role' => 'leader']);
        $secondMember = DiveGroupMember::create(['dive_group_id' => $group->id, 'user_id' => $secondInstructor->id, 'role' => 'diver']);

        $this->actingAs($bureau)->post("/dive-group-members/{$secondMember->id}/toggle-leader")->assertRedirect();

        $this->assertSame('diver', $firstMember->fresh()->role);
        $this->assertSame('leader', $secondMember->fresh()->role);
        $this->assertSame(1, $group->members()->where('role', 'leader')->count());
    }

    public function test_training_mode_is_not_overridden_by_membership_changes(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event();
        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'training', 'created_by' => $bureau->id]);
        $instructor = $this->diver('Instructeur', category: 'instructor', rank: 150);

        $this->actingAs($bureau)->post("/dive-groups/{$group->id}/members", [
            'user_id' => $instructor->id, 'role' => 'leader',
        ])->assertRedirect();

        $this->assertSame('training', $group->fresh()->dive_mode);
    }

    public function test_planned_depth_cannot_exceed_the_dive_sites_max_depth(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event(diveSiteMaxDepth: 20);

        $this->actingAs($bureau)->post("/events/{$event->id}/dive-groups", [
            'name' => 'Too deep', 'planned_depth' => 40,
        ])->assertSessionHasErrors('planned_depth');

        $this->actingAs($bureau)->post("/events/{$event->id}/dive-groups", [
            'name' => 'At limit', 'planned_depth' => 20,
        ])->assertSessionDoesntHaveErrors();
    }

    public function test_planned_depth_defaults_to_the_dive_sites_max_depth_when_omitted(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event(diveSiteMaxDepth: 30);

        $this->actingAs($bureau)->post("/events/{$event->id}/dive-groups", ['name' => 'Default depth'])->assertRedirect();

        $this->assertSame(30, (int) DiveGroup::where('name', 'Default depth')->sole()->planned_depth);
    }

    public function test_validating_groups_does_not_error_once_a_group_actually_exists(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event();
        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'created_by' => $bureau->id]);
        $leader = $this->diver('Guide', category: 'diver', rank: 90);
        DiveGroupMember::create(['dive_group_id' => $group->id, 'user_id' => $leader->id, 'role' => 'leader']);

        $response = $this->actingAs($bureau)->getJson("/events/{$event->id}/dive-groups/validate");

        $response->assertOk();
        $response->assertJsonStructure(['valid', 'violations', 'homogeneity']);
    }

    /**
     * The group dives together, so planned_depth can't exceed a member's
     * medical certificate restriction, even if the rank-based rule and the
     * dive site would otherwise allow it.
     */
    public function test_validating_flags_a_group_planned_deeper_than_a_members_medical_restriction(): void
    {
        $bureau = $this->bureauMaster();
        $event = $this->event(diveSiteMaxDepth: 30);
        $group = DiveGroup::create(['event_id' => $event->id, 'name' => 'G1', 'dive_mode' => 'autonomous', 'planned_depth' => 30, 'created_by' => $bureau->id]);
        $leader = $this->diver('Restricted', category: 'diver', rank: 90);
        DiveGroupMember::create(['dive_group_id' => $group->id, 'user_id' => $leader->id, 'role' => 'leader']);

        Document::create([
            'user_id' => $leader->id, 'category' => 'medical', 'file_path' => 'documents/'.$leader->id.'/cert.pdf',
            'original_filename' => 'cert.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 1024,
            'date_established' => now()->subDay(), 'expiry_date' => now()->addYear(), 'is_current' => true,
            'is_verified' => true, 'verified_at' => now(), 'is_compliant' => true, 'restriction_depth_limit_m' => 20,
        ]);

        $response = $this->actingAs($bureau)->getJson("/events/{$event->id}/dive-groups/validate");

        $response->assertOk()->assertJsonPath('valid', false);
        $response->assertJsonFragment(['G1' => ['Test Restricted has a medical depth limit of 20 m (planned: 30 m)']]);
    }
}
