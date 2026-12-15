<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\GuardianLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class ProfileFamilyTabMinorsTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_a_guardians_own_profile_links_to_their_minors_profile(): void
    {
        $guardian = $this->createMemberUser();
        $minor = $this->createMemberUser();
        GuardianLink::create(['guardian_user_id' => $guardian->id, 'minor_user_id' => $minor->id, 'relationship' => 'parent']);

        $response = $this->actingAs($guardian)->get('/profile?tab=family');

        $response->assertOk();
        $response->assertSee(__('Minors You Manage'));
        $response->assertSee(route('members.profile', $minor), false);
        $response->assertSee($minor->name);
    }

    public function test_a_member_with_no_minors_does_not_see_the_minors_section(): void
    {
        $member = $this->createMemberUser();

        $response = $this->actingAs($member)->get('/profile?tab=family');

        $response->assertOk();
        $response->assertDontSee(__('Minors You Manage'));
    }
}
