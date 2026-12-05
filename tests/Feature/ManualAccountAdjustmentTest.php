<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MemberAccountEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class ManualAccountAdjustmentTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_bureau_master_can_record_a_manual_adjustment(): void
    {
        $bureau = $this->createBureauUser();
        $member = $this->createMemberUser();

        $this->actingAs($bureau)->post(route('admin.profile.account.add', $member), [
            'amount' => -5.0, 'reason' => 'Bank fee passed on',
        ])->assertRedirect();

        $this->assertSame(-5.0, MemberAccountEntry::balanceFor($member->id));
        $this->assertDatabaseHas('member_account_entries', [
            'user_id' => $member->id, 'amount' => -5.0, 'reason' => 'Bank fee passed on', 'created_by' => $bureau->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'member_account_entry_create',
            'model_type' => MemberAccountEntry::class,
            'user_id' => $bureau->id,
        ]);
    }

    public function test_a_plain_member_cannot_record_an_adjustment(): void
    {
        $member = $this->createMemberUser();
        $other = $this->createMemberUser();

        $this->actingAs($member)->post(route('admin.profile.account.add', $other), [
            'amount' => 10.0, 'reason' => 'x',
        ])->assertForbidden();

        $this->assertSame(0.0, MemberAccountEntry::balanceFor($other->id));
    }

    public function test_an_amount_of_zero_is_rejected(): void
    {
        $bureau = $this->createBureauUser();
        $member = $this->createMemberUser();

        $this->actingAs($bureau)->post(route('admin.profile.account.add', $member), [
            'amount' => 0, 'reason' => 'x',
        ])->assertRedirect(); // validation failure redirects back with errors

        $this->assertSame(0.0, MemberAccountEntry::balanceFor($member->id));
        $this->assertDatabaseMissing('member_account_entries', ['user_id' => $member->id]);
    }
}
