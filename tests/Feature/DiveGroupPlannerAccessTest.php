<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DiveGroup;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\TestCase;

class DiveGroupPlannerAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::upsert([['id' => 2, 'name' => 'Member', 'slug' => 'member']], ['id']);
        MemberStatus::upsert([['id' => 1, 'name' => 'Active', 'slug' => 'active']], ['id']);
        foreach (['member', 'instructor', 'instructor_apnea', 'bureau_master', 'assistant'] as $r) {
            SpatieRole::findOrCreate($r, 'web');
        }
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['status_id' => 1, 'email_verified_at' => now()]);
        $u->assignRole($role);
        MemberDetail::factory()->create(['user_id' => $u->id]);

        return $u;
    }

    private function event(): Event
    {
        return Event::create([
            'title' => 'Gravière', 'event_type' => 'dive', 'event_date' => now()->addWeek(),
            'status' => 'scheduled', 'created_by' => User::first()?->id ?? $this->user('bureau_master')->id,
        ]);
    }

    public function test_a_plain_member_cannot_reach_the_planner_or_its_validation(): void
    {
        $member = $this->user('member');
        $event = $this->event();

        $this->actingAs($member)->get("/events/{$event->id}/dive-groups")->assertForbidden();
        $this->actingAs($member)->get("/events/{$event->id}/dive-groups/validate")->assertForbidden();
    }

    public function test_bureau_master_can_reach_the_planner(): void
    {
        $event = $this->event();

        $this->actingAs($this->user('bureau_master'))
            ->get("/events/{$event->id}/dive-groups")->assertOk();
        $this->actingAs($this->user('bureau_master'))
            ->get("/events/{$event->id}/dive-groups/validate")->assertOk();
    }

    /**
     * Regression test: `1@icon('★') / OWD` (no space before the directive)
     * silently failed to compile — Blade's directive regex requires a
     * non-word character immediately before `@`, the same rule that lets
     * `user@example.com` print literally instead of being parsed as a
     * directive — so the legend showed the literal text "1@icon('★')"
     * instead of a star icon.
     */
    public function test_the_level_colour_legend_renders_the_star_icon_not_the_literal_directive(): void
    {
        $event = $this->event();

        $response = $this->actingAs($this->user('bureau_master'))->get("/events/{$event->id}/dive-groups");

        $response->assertOk();
        $response->assertSee('<span aria-hidden="true">★</span>', false);
        $response->assertDontSee("@icon('★')", false);
    }

    /**
     * Regression test: the "quick add" form's unassigned-member options were
     * built inside a `->map(function ($reg) { ... })` closure that used
     * `$discipline` without `use ($discipline)` — PHP closures don't inherit
     * the enclosing scope, so this 500'd with "Undefined variable
     * $discipline" as soon as an event had an unassigned confirmed
     * registration (no existing test exercised that branch).
     */
    public function test_the_planner_renders_with_an_unassigned_registration_waiting_for_a_group(): void
    {
        $event = $this->event();
        $diver = $this->user('member');
        EventRegistration::create(['event_id' => $event->id, 'user_id' => $diver->id, 'status' => 'confirmed']);
        // The "quick add" form (where this bug lived) only renders per
        // existing dive group, so there must be at least one.
        DiveGroup::create(['event_id' => $event->id, 'name' => 'Group 1', 'created_by' => $diver->id]);

        $this->actingAs($this->user('bureau_master'))
            ->get("/events/{$event->id}/dive-groups")
            ->assertOk();
    }

    /**
     * The planner is open to the whole bureau (see the "manage dive groups"
     * permission migrations) but deliberately not yet to instructors, even
     * though they lead the dives it plans.
     */
    public function test_instructors_cannot_yet_reach_the_planner(): void
    {
        $event = $this->event();

        foreach (['instructor', 'instructor_apnea'] as $role) {
            $this->actingAs($this->user($role))
                ->get("/events/{$event->id}/dive-groups")->assertForbidden();
            $this->actingAs($this->user($role))
                ->get("/events/{$event->id}/dive-groups/validate")->assertForbidden();
        }
    }
}
