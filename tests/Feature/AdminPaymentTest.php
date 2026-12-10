<?php

namespace Tests\Feature;

use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\PaymentExpected;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as SpatieRole;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class AdminPaymentTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->admin = User::factory()->create(['email_verified_at' => now()]);
        $this->admin->assignRole('bureau_master');
    }

    public function test_bureau_can_access_payments(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.payments.index'))
            ->assertOk();
    }

    public function test_bureau_can_generate_fee(): void
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $member->id, 'first_name' => 'Jean', 'last_name' => 'Dupont']);
        $member->assignRole('member');

        $this->actingAs($this->admin)
            ->post(route('admin.payments.generate', $member))
            ->assertRedirect();

        $this->assertTrue(PaymentExpected::where('user_id', $member->id)->exists());
    }

    public function test_bureau_can_access_reconciliation(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.payments.reconciliation'))
            ->assertOk();
    }

    public function test_the_payments_list_links_each_member_to_their_profile(): void
    {
        $member = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $member->id, 'first_name' => 'Jean', 'last_name' => 'Dupont']);
        $member->assignRole('member');
        PaymentExpected::create([
            'user_id' => $member->id, 'type' => 'cotisation', 'amount_due' => 50, 'amount_paid' => 0,
            'status' => 'pending', 'season_year' => '2027',
        ]);

        $response = $this->actingAs($this->admin)->get(route('admin.payments.index'));

        $response->assertOk();
        $response->assertSee(route('admin.profile.show', $member), false);
    }

    public function test_the_payments_list_can_be_filtered_by_a_minimum_amount_due(): void
    {
        $small = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $small->id, 'first_name' => 'Small', 'last_name' => 'Due']);
        PaymentExpected::create(['user_id' => $small->id, 'type' => 'cotisation', 'amount_due' => 50, 'amount_paid' => 0, 'status' => 'pending', 'season_year' => '2027']);

        $big = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $big->id, 'first_name' => 'Big', 'last_name' => 'Due']);
        PaymentExpected::create(['user_id' => $big->id, 'type' => 'cotisation', 'amount_due' => 150, 'amount_paid' => 0, 'status' => 'pending', 'season_year' => '2027']);

        $response = $this->actingAs($this->admin)->get(route('admin.payments.index', ['amount_min' => 90]));

        $response->assertOk();
        $shown = $response->viewData('payments');
        $this->assertFalse($shown->contains('user_id', $small->id));
        $this->assertTrue($shown->contains('user_id', $big->id));
    }

    public function test_the_payments_list_amount_filter_respects_the_upper_bound(): void
    {
        $mid = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $mid->id, 'first_name' => 'Mid', 'last_name' => 'Due']);
        PaymentExpected::create(['user_id' => $mid->id, 'type' => 'cotisation', 'amount_due' => 50, 'amount_paid' => 0, 'status' => 'pending', 'season_year' => '2027']);

        $tooBig = User::factory()->create(['email_verified_at' => now()]);
        MemberDetail::factory()->create(['user_id' => $tooBig->id, 'first_name' => 'Too', 'last_name' => 'Big']);
        PaymentExpected::create(['user_id' => $tooBig->id, 'type' => 'cotisation', 'amount_due' => 500, 'amount_paid' => 0, 'status' => 'pending', 'season_year' => '2027']);

        $response = $this->actingAs($this->admin)->get(route('admin.payments.index', ['amount_min' => 10, 'amount_max' => 100]));

        $shown = $response->viewData('payments');
        $this->assertTrue($shown->contains('user_id', $mid->id));
        $this->assertFalse($shown->contains('user_id', $tooBig->id));
    }

    public function test_bulk_fee_generation_bills_real_member_statuses_not_just_the_literal_actif_slug(): void
    {
        $realStatus = MemberStatus::firstOrCreate(['slug' => 'membre_de_droit'], ['name' => 'Membre de droit']);
        $member = User::factory()->create(['email_verified_at' => now(), 'status_id' => $realStatus->id]);
        MemberDetail::factory()->create(['user_id' => $member->id]);
        $member->assignRole('member');

        $this->actingAs($this->admin)->post(route('admin.payments.generate-bulk'), ['season' => '2027']);

        $this->assertTrue(PaymentExpected::where('user_id', $member->id)->where('season_year', '2027')->exists());
    }

    public function test_bulk_fee_generation_skips_former_and_honoraire_members(): void
    {
        $former = MemberStatus::firstOrCreate(['slug' => 'former'], ['name' => 'Ancien membre']);
        $honoraire = MemberStatus::firstOrCreate(['slug' => 'honoraire'], ['name' => 'Honoraire']);

        $formerMember = User::factory()->create(['email_verified_at' => now(), 'status_id' => $former->id]);
        MemberDetail::factory()->create(['user_id' => $formerMember->id]);
        $formerMember->assignRole('member');

        $honoraireMember = User::factory()->create(['email_verified_at' => now(), 'status_id' => $honoraire->id]);
        MemberDetail::factory()->create(['user_id' => $honoraireMember->id]);
        $honoraireMember->assignRole('member');

        $this->actingAs($this->admin)->post(route('admin.payments.generate-bulk'), ['season' => '2027']);

        $this->assertFalse(PaymentExpected::where('user_id', $formerMember->id)->exists());
        $this->assertFalse(PaymentExpected::where('user_id', $honoraireMember->id)->exists());
    }

    /**
     * Every /admin/payments/* route sat only behind the generic bureau route
     * wall — bureau_technical (whom PermissionSeeder's matrix never grants
     * "manage payments") could reach bank reconciliation, fee generation,
     * and renewal overrides.
     */
    public function test_bureau_technical_cannot_access_payments(): void
    {
        SpatieRole::findOrCreate('bureau_technical', 'web');
        $technical = User::factory()->create(['email_verified_at' => now()]);
        $technical->assignRole('bureau_technical');

        $this->actingAs($technical)->get(route('admin.payments.index'))->assertStatus(403);
        $this->actingAs($technical)->get(route('admin.payments.reconciliation'))->assertStatus(403);
        $this->actingAs($technical)->post(route('admin.payments.generate-bulk'), ['season' => '2027'])->assertStatus(403);
    }
}
