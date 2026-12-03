<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BankTransaction;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\PaymentExpected;
use App\Models\Season;
use App\Models\User;
use App\Services\MembershipRenewalService;
use Database\Seeders\Fee2027Seeder;
use Database\Seeders\MemberStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Undoing a confirmed match — a mis-click during reconciliation can attribute
 * a real payment to the wrong person's due (reported live: a transaction
 * clearly naming one member, by user id and name, confirmed against a
 * completely unrelated member's cotisation instead).
 */
class BankTransactionUnlinkTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->seed(MemberStatusSeeder::class);
        Season::factory()->create(['year' => '2027', 'start_date' => '2026-09-01', 'fee_taper_tiers' => null]);
        $this->seed(Fee2027Seeder::class);
    }

    private function member(string $last): User
    {
        $status = MemberStatus::where('slug', 'externe')->firstOrFail();
        $user = User::factory()->create(['status_id' => $status->id]);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Test', 'last_name' => $last]);

        return $user->fresh('detail');
    }

    public function test_unlinking_reverts_the_wrongly_credited_payment_to_pending(): void
    {
        $bureau = $this->createBureauUser();
        $wrongPerson = $this->member('WrongPerson');
        $payment = PaymentExpected::create([
            'user_id' => $wrongPerson->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 150.0, 'amount_paid' => 150.0, 'status' => 'paid', 'paid_at' => now(),
            'reconciled_by' => 'Someone', 'reconciled_at' => now(),
        ]);
        app(MembershipRenewalService::class)->recordSeasonPaid($payment->fresh());
        $tx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 150.0, 'communication' => 'actually for someone else',
            'counterparty' => 'x', 'status' => 'confirmed', 'matched_payment_id' => $payment->id, 'confirmed_by' => $bureau->id,
            'match_score' => 100, 'match_reason' => 'exact match of communication and member name',
        ]);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.unlink', $tx))
            ->assertRedirect()->assertSessionHas('success');

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
        $this->assertEqualsWithDelta(0.0, (float) $payment->amount_paid, 0.001);
        $this->assertNull($payment->paid_at);
        $this->assertNull($payment->reconciled_by);

        $tx->refresh();
        $this->assertSame('unmatched', $tx->status);
        $this->assertNull($tx->matched_payment_id);
        $this->assertNull($tx->confirmed_by);

        $this->assertNotContains('2027', $wrongPerson->fresh()->detail->cotisation_years ?? []);
    }

    /**
     * The wrongly-credited person can easily have ALSO paid separately and
     * legitimately for the same season (exactly what happened live: a
     * duplicate PaymentExpected existed for them, the other one correctly
     * matched to their own real transfer) — unlinking one must not strip
     * the season label a different, still-paid row still justifies.
     */
    public function test_unlinking_keeps_the_season_label_if_another_paid_row_for_the_same_season_still_justifies_it(): void
    {
        $bureau = $this->createBureauUser();
        $wrongPerson = $this->member('WrongPerson');
        $wrongPayment = PaymentExpected::create([
            'user_id' => $wrongPerson->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 150.0, 'amount_paid' => 150.0, 'status' => 'paid', 'paid_at' => now(),
        ]);
        $ownPayment = PaymentExpected::create([
            'user_id' => $wrongPerson->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 150.0, 'amount_paid' => 150.0, 'status' => 'paid', 'paid_at' => now(),
        ]);
        app(MembershipRenewalService::class)->recordSeasonPaid($ownPayment->fresh());
        $tx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 150.0, 'communication' => 'x', 'counterparty' => 'x',
            'status' => 'confirmed', 'matched_payment_id' => $wrongPayment->id, 'confirmed_by' => $bureau->id,
        ]);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.unlink', $tx));

        $this->assertContains('2027', $wrongPerson->fresh()->detail->cotisation_years ?? []);
    }

    public function test_an_unmatched_or_ignored_transaction_has_nothing_to_unlink(): void
    {
        $bureau = $this->createBureauUser();
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 100.0, 'communication' => 'x', 'status' => 'unmatched']);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.unlink', $tx))->assertNotFound();
    }

    public function test_non_bureau_user_cannot_unlink_a_match(): void
    {
        $member = $this->createMemberUser();
        $wrongPerson = $this->member('WrongPerson');
        $payment = PaymentExpected::create([
            'user_id' => $wrongPerson->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 150.0, 'amount_paid' => 150.0, 'status' => 'paid',
        ]);
        $tx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 150.0, 'communication' => 'x', 'status' => 'confirmed',
            'matched_payment_id' => $payment->id,
        ]);

        $this->actingAs($member)->post(route('admin.payments.transactions.unlink', $tx))->assertForbidden();
    }
}
