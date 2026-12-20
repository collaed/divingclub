<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class UserStatusInactiveAtTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_status_became_inactive_at_is_stamped_when_a_member_goes_former(): void
    {
        $active = MemberStatus::create(['name' => 'Actif', 'slug' => 'actif']);
        $former = MemberStatus::create(['name' => 'Ancien membre', 'slug' => 'former']);

        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'm'.uniqid().'@test.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => $active->id, 'email_verified_at' => now(),
        ]);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'A', 'last_name' => 'B']);

        $this->assertNull($user->fresh()->status_became_inactive_at);

        $user->update(['status_id' => $former->id]);

        $this->assertNotNull($user->fresh()->status_became_inactive_at);
    }

    public function test_status_became_inactive_at_is_cleared_when_a_former_member_rejoins(): void
    {
        $active = MemberStatus::create(['name' => 'Actif', 'slug' => 'actif']);
        $former = MemberStatus::create(['name' => 'Ancien membre', 'slug' => 'former']);

        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'm'.uniqid().'@test.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => $former->id, 'email_verified_at' => now(),
        ]);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'A', 'last_name' => 'B']);

        $this->assertNotNull($user->fresh()->status_became_inactive_at);

        $user->update(['status_id' => $active->id]);

        $this->assertNull($user->fresh()->status_became_inactive_at);
    }

    public function test_status_became_inactive_at_is_not_reset_by_an_unrelated_update(): void
    {
        $former = MemberStatus::create(['name' => 'Ancien membre', 'slug' => 'former']);

        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'm'.uniqid().'@test.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => $former->id, 'email_verified_at' => now(),
        ]);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'A', 'last_name' => 'B']);

        $original = $user->fresh()->status_became_inactive_at;
        $this->assertNotNull($original);

        $user->update(['preferred_locale' => 'fr']);

        $this->assertTrue($original->equalTo($user->fresh()->status_became_inactive_at));
    }
}
