<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\GuardianLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Two separated parents can each independently guard the same child without
 * being linked to each other as "family" (GuardianLink has no such
 * constraint — see User::canActFor()). The event-registration, medical
 * upload and dues-preview "quick pick" candidate lists used to only read
 * family_id, so a guardian-only link (no shared family_id) never showed up
 * there even though canActFor() already accepted it — see User::actableFor().
 */
class ActableForQuickPickTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_actable_for_includes_a_guardian_only_minor_with_no_shared_family_id(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->createMemberUser();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);

        $this->assertTrue($guardian->fresh()->actableFor()->contains('id', $minor->id));
    }

    public function test_actable_for_does_not_duplicate_someone_who_is_both_a_guardian_link_and_same_family(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->createMemberUser();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);
        $guardian->detail->update(['family_id' => 99]);
        $minor->detail->update(['family_id' => 99]);

        $this->assertCount(1, $guardian->fresh()->actableFor()->where('id', $minor->id));
    }

    public function test_a_guardian_sees_their_guardian_only_minor_as_an_event_quick_pick_option(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->createMemberUser();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);
        $event = Event::factory()->create();

        $response = $this->actingAs($guardian)->get(route('events.show', $event));

        $response->assertOk();
        $response->assertSee('data-family-pick="'.$minor->id.'"', false);
    }
}
