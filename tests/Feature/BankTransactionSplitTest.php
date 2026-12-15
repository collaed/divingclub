<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BankTransaction;
use App\Models\MemberDetail;
use App\Models\MemberStatus;
use App\Models\PaymentExpected;
use App\Models\Season;
use App\Models\UnresolvedPaymentShare;
use App\Models\User;
use Database\Seeders\Fee2027Seeder;
use Database\Seeders\MemberStatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * The manual counterpart to the family lump-payment backfill (see
 * FamilyPaymentBackfillTest) — for a transaction covering several people who
 * aren't a registered family_id group, or whose combined fees the auto
 * fee-combination search didn't land on. The bureau picks who and types each
 * share by hand; nothing here is auto-computed.
 */
class BankTransactionSplitTest extends TestCase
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

    public function test_splitting_across_three_unrelated_members_creates_one_paid_row_each(): void
    {
        $bureau = $this->createBureauUser();
        $a = $this->member('Alpha');
        $b = $this->member('Beta');
        $c = $this->member('Gamma');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 300.00, 'communication' => 'lump sum', 'status' => 'unmatched']);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$a->id, $b->id, $c->id],
            'amounts' => [100, 100, 100],
        ])->assertRedirect()->assertSessionHas('success');

        $tx->refresh();
        $this->assertSame('confirmed', $tx->status);
        $this->assertNotNull($tx->matched_payment_id);

        foreach ([$a, $b, $c] as $member) {
            $payment = PaymentExpected::where('user_id', $member->id)->first();
            $this->assertSame('paid', $payment?->status);
            $this->assertEqualsWithDelta(100.0, (float) $payment->amount_paid, 0.001);
            $this->assertContains('2027', $member->fresh()->detail->cotisation_years ?? []);
            // components must never be null — FeeCalculationService::labelComponents()
            // (used by the member-transactions profile partial) requires an array.
            $this->assertSame([], $payment->components);
        }

        $this->actingAs($bureau)->get(route('admin.profile.show', $a).'?tab=renewal')->assertOk();

        // The transaction's own detail page must list every person the
        // split paid, not just the first (matched_payment_id only ever
        // points at one of them).
        $this->actingAs($bureau)->get(route('admin.payments.transactions.show', $tx))
            ->assertOk()->assertSeeInOrder([$a->name, $b->name, $c->name]);
    }

    public function test_shares_that_dont_add_up_to_the_transaction_amount_are_refused(): void
    {
        $bureau = $this->createBureauUser();
        $a = $this->member('Alpha');
        $b = $this->member('Beta');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 300.00, 'communication' => 'x', 'status' => 'unmatched']);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$a->id, $b->id],
            'amounts' => [100, 100],
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('unmatched', $tx->refresh()->status);
        $this->assertSame(0, PaymentExpected::count());
    }

    public function test_a_confirmed_transaction_cannot_be_split(): void
    {
        $bureau = $this->createBureauUser();
        $a = $this->member('Alpha');
        $b = $this->member('Beta');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 200.00, 'communication' => 'x', 'status' => 'confirmed']);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$a->id, $b->id],
            'amounts' => [100, 100],
        ])->assertForbidden();
    }

    public function test_non_bureau_user_cannot_split_a_transaction(): void
    {
        $member = $this->createMemberUser();
        $a = $this->member('Alpha');
        $b = $this->member('Beta');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 200.00, 'communication' => 'x', 'status' => 'unmatched']);

        $this->actingAs($member)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$a->id, $b->id],
            'amounts' => [100, 100],
        ])->assertForbidden();
    }

    public function test_leaving_a_share_pending_for_a_not_yet_existing_member_creates_the_known_rows_and_marks_the_rest_pending(): void
    {
        $bureau = $this->createBureauUser();
        $mother = $this->member('Bacalu');
        $father = $this->member('Chirita');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 529.00, 'communication' => 'family dues', 'status' => 'unmatched']);

        // Amounts as strings, matching a real HTML form post (an earlier bug
        // only surfaced this way: $validated['pending_amount'] came back as
        // a string, which the service's ?float param rejected).
        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$mother->id, $father->id],
            'amounts' => ['215', '215'],
            'pending_amount' => '99',
            'pending_note' => 'Camelia Chirita — no profile yet',
            'pending_confirmed' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $tx->refresh();
        $this->assertSame('partially_assigned', $tx->status);
        $this->assertEqualsWithDelta(99.0, (float) $tx->pending_amount, 0.001);
        $this->assertSame('Camelia Chirita — no profile yet', $tx->pending_note);

        foreach ([$mother, $father] as $member) {
            $payment = PaymentExpected::where('user_id', $member->id)->first();
            $this->assertSame('paid', $payment?->status);
            $this->assertEqualsWithDelta(215.0, (float) $payment->amount_paid, 0.001);
        }
        $this->assertSame(2, PaymentExpected::count());
    }

    public function test_leaving_a_share_pending_without_confirming_awareness_is_refused(): void
    {
        $bureau = $this->createBureauUser();
        $mother = $this->member('Bacalu');
        $father = $this->member('Chirita');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 529.00, 'communication' => 'family dues', 'status' => 'unmatched']);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$mother->id, $father->id],
            'amounts' => [215, 215],
            'pending_amount' => 99,
            'pending_note' => 'Camelia Chirita — no profile yet',
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('unmatched', $tx->refresh()->status);
        $this->assertSame(0, PaymentExpected::count());
    }

    public function test_completing_a_partially_assigned_transaction_once_the_missing_member_exists(): void
    {
        $bureau = $this->createBureauUser();
        $mother = $this->member('Bacalu');
        $father = $this->member('Chirita');
        $tx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 529.00, 'communication' => 'family dues',
            'status' => 'partially_assigned', 'pending_amount' => 99.00, 'pending_note' => 'Camelia Chirita — no profile yet',
        ]);
        PaymentExpected::create([
            'user_id' => $mother->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 215, 'amount_paid' => 215, 'status' => 'paid', 'communication' => 'x',
        ]);

        $child = $this->member('Chirita');
        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$child->id],
            'amounts' => [99],
        ])->assertRedirect()->assertSessionHas('success');

        $tx->refresh();
        $this->assertSame('confirmed', $tx->status);
        $this->assertNull($tx->pending_amount);
        $this->assertNull($tx->pending_note);

        $payment = PaymentExpected::where('user_id', $child->id)->first();
        $this->assertSame('paid', $payment?->status);
        $this->assertEqualsWithDelta(99.0, (float) $payment->amount_paid, 0.001);
    }

    public function test_a_named_row_with_no_matching_profile_is_earmarked_as_an_unresolved_share(): void
    {
        $bureau = $this->createBureauUser();
        $mother = $this->member('Bacalu');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 529.00, 'communication' => 'family dues', 'status' => 'unmatched']);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$mother->id, null],
            'unresolved_names' => [null, 'Camelia Chirita'],
            'amounts' => [430, 99],
        ])->assertRedirect()->assertSessionHas('success');

        $tx->refresh();
        $this->assertSame('partially_assigned', $tx->status);

        $this->assertSame(1, PaymentExpected::count());
        $this->assertDatabaseHas('unresolved_payment_shares', [
            'bank_transaction_id' => $tx->id,
            'name' => 'Camelia Chirita',
            'amount' => '99.00',
        ]);
    }

    public function test_a_split_row_with_no_profile_and_no_typed_name_is_refused(): void
    {
        $bureau = $this->createBureauUser();
        $mother = $this->member('Bacalu');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 529.00, 'communication' => 'family dues', 'status' => 'unmatched']);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$mother->id, null],
            'unresolved_names' => [null, ''],
            'amounts' => [430, 99],
        ])->assertRedirect()->assertSessionHas('error');

        $this->assertSame('unmatched', $tx->refresh()->status);
        $this->assertSame(0, UnresolvedPaymentShare::count());
    }

    public function test_linking_an_unresolved_share_credits_the_member_and_confirms_the_transaction(): void
    {
        $bureau = $this->createBureauUser();
        $mother = $this->member('Bacalu');
        $tx = BankTransaction::create(['transaction_date' => now(), 'amount' => 529.00, 'communication' => 'family dues', 'status' => 'unmatched']);

        $this->actingAs($bureau)->post(route('admin.payments.transactions.split', $tx), [
            'user_ids' => [$mother->id, null],
            'unresolved_names' => [null, 'Camelia Chirita'],
            'amounts' => [430, 99],
        ]);

        $share = UnresolvedPaymentShare::where('bank_transaction_id', $tx->id)->firstOrFail();
        $child = $this->member('Chirita');

        $this->actingAs($bureau)->get(route('admin.payments.unresolved-shares'))->assertOk();
        $this->actingAs($bureau)->post(route('admin.payments.unresolved-shares.link', $share), [
            'user_id' => $child->id,
        ])->assertRedirect()->assertSessionHas('success');

        $share->refresh();
        $this->assertSame($child->id, $share->matched_user_id);
        $this->assertNotNull($share->matched_at);

        $payment = PaymentExpected::where('user_id', $child->id)->first();
        $this->assertSame('paid', $payment?->status);
        $this->assertEqualsWithDelta(99.0, (float) $payment->amount_paid, 0.001);

        $this->assertSame('confirmed', $tx->refresh()->status);
    }
}
