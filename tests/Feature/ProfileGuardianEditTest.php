<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\GuardianLink;
use App\Models\MemberStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * A minor has no login of their own to fill in the private/emergency info an
 * event registration needs, so their guardian must be able to do it on their
 * behalf — see User::canManagePrivateInfoFor().
 */
class ProfileGuardianEditTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private function minor(): User
    {
        $minor = $this->createMemberUser();
        $minor->detail->update(['date_of_birth' => now()->subYears(10)]);

        return $minor;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_a_guardian_can_see_their_minors_private_info_tab(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->minor();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);

        $response = $this->actingAs($guardian)->get(route('members.profile', $minor).'?tab=private');

        $response->assertOk();
        $response->assertSee(__('Emergency Contact'));
    }

    public function test_a_guardian_can_fill_in_their_minors_emergency_contact(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->minor();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);

        $this->actingAs($guardian)->post(route('profile.update.private'), [
            'target_user_id' => $minor->id,
            'emergency_contact_name' => 'Jane Doe',
            'emergency_contact_phone' => '+352 621 000 000',
            'emergency_contact_relationship' => 'Mother',
            'address_line1' => '1 rue Example',
        ])->assertRedirect();

        $minor->detail->refresh();
        $this->assertSame('Jane Doe', $minor->detail->emergency_contact_name);
        $this->assertSame('1 rue Example', $minor->detail->address_line1);
    }

    public function test_a_guardian_can_update_their_minors_basic_info(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->minor();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);

        $this->actingAs($guardian)->post(route('profile.update.info'), [
            'target_user_id' => $minor->id,
            'first_name' => $minor->detail->first_name,
            'last_name' => $minor->detail->last_name,
            'sex' => 'F',
            'phone_mobile' => '+352 621 111 111',
        ])->assertRedirect();

        $minor->detail->refresh();
        $this->assertSame('F', $minor->detail->sex);
        $this->assertSame('+352 621 111 111', $minor->detail->phone_mobile);
    }

    public function test_a_guardian_submitting_a_status_change_on_their_minor_has_it_silently_ignored(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->minor();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);
        $originalStatusId = $minor->status_id;
        $otherStatus = MemberStatus::firstOrCreate(['slug' => 'honoraire'], ['name' => 'Honoraire']);

        $this->actingAs($guardian)->post(route('profile.update.info'), [
            'target_user_id' => $minor->id,
            'first_name' => $minor->detail->first_name,
            'last_name' => $minor->detail->last_name,
            'sex' => 'F',
            'status_id' => $otherStatus->id,
        ])->assertRedirect();

        $this->assertSame($originalStatusId, $minor->refresh()->status_id);
    }

    public function test_a_guardian_submitting_bureau_only_flags_on_their_minor_is_refused(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->minor();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);

        $this->actingAs($guardian)->post(route('profile.update.info'), [
            'target_user_id' => $minor->id,
            'first_name' => $minor->detail->first_name,
            'last_name' => $minor->detail->last_name,
            'sex' => 'F',
            'bureau_member' => '1',
        ])->assertForbidden();

        $this->assertFalse((bool) $minor->detail->fresh()->bureau_member);
    }

    public function test_a_same_family_adult_cannot_edit_another_adults_private_info(): void
    {
        $actor = $this->createMemberUser();
        $otherAdult = $this->createMemberUser();
        $familyId = 42;
        $actor->detail->update(['family_id' => $familyId]);
        $otherAdult->detail->update(['family_id' => $familyId]);

        $this->actingAs($actor)->post(route('profile.update.private'), [
            'target_user_id' => $otherAdult->id,
            'emergency_contact_name' => 'Should Not Save',
        ])->assertForbidden();
    }

    public function test_an_unrelated_member_cannot_edit_a_minors_private_info(): void
    {
        $stranger = $this->createMemberUser();
        $minor = $this->minor();

        $this->actingAs($stranger)->post(route('profile.update.private'), [
            'target_user_id' => $minor->id,
            'emergency_contact_name' => 'Should Not Save',
        ])->assertForbidden();
    }
}
