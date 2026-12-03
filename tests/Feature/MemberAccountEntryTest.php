<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MemberAccountEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class MemberAccountEntryTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_balance_for_sums_mixed_signs(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        MemberAccountEntry::create(['user_id' => $user->id, 'amount' => 10.0, 'reason' => 'Overpaid 2027 dues']);
        MemberAccountEntry::create(['user_id' => $user->id, 'amount' => -4.5, 'reason' => 'Credit applied to 2028 dues']);
        MemberAccountEntry::create(['user_id' => $other->id, 'amount' => 99.0, 'reason' => 'Not this member']);

        $this->assertSame(5.5, MemberAccountEntry::balanceFor($user->id));
    }

    public function test_balance_for_a_member_with_no_entries_is_zero(): void
    {
        $user = User::factory()->create();

        $this->assertSame(0.0, MemberAccountEntry::balanceFor($user->id));
    }
}
