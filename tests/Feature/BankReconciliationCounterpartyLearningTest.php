<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BankTransaction;
use App\Models\LedgerCounterparty;
use App\Models\PaymentExpected;
use App\Models\User;
use App\Services\BankReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Once a bureau member confirms a match, the transaction's IBAN/name should
 * be remembered against that member (shared ledger_counterparties table, see
 * BankReconciliationService::learnCounterparty()) so the next transaction
 * from the same account scores a match on its own, without any text/amount
 * coincidence to lean on.
 */
#[Group('p1')]
class BankReconciliationCounterpartyLearningTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function pendingDue(User $user, float $amount = 100.0): PaymentExpected
    {
        return PaymentExpected::create([
            'user_id' => $user->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => $amount, 'amount_paid' => 0,
            'communication' => 'unrelated reference', 'components' => ['membership' => $amount],
            'status' => 'pending',
        ]);
    }

    public function test_confirming_a_match_learns_the_counterparty_iban_for_that_member(): void
    {
        $member = $this->createMemberUser();
        $pe = $this->pendingDue($member);
        $tx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 100.0, 'communication' => 'x',
            'counterparty' => 'LU12 3456 7890 1234 5678', 'matched_payment_id' => $pe->id, 'status' => 'suggested',
        ]);

        app(BankReconciliationService::class)->confirmMatch($tx);

        $counterparty = LedgerCounterparty::where('member_id', $member->id)->first();
        $this->assertNotNull($counterparty);
        $this->assertSame('LU123456789012345678', $counterparty->iban);
        $this->assertSame(LedgerCounterparty::KIND_MEMBER, $counterparty->kind);
    }

    public function test_a_later_unmatched_transaction_from_the_known_account_is_suggested_without_a_text_or_amount_match(): void
    {
        $member = $this->createMemberUser();
        $firstDue = $this->pendingDue($member, 100.0);
        $tx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 100.0, 'communication' => 'x',
            'counterparty' => 'LU12 3456 7890 1234 5678', 'matched_payment_id' => $firstDue->id, 'status' => 'suggested',
        ]);
        app(BankReconciliationService::class)->confirmMatch($tx);

        // A new due, unrelated communication, from the same account but a
        // slightly different (still close) amount — relies purely on the
        // learned counterparty plus the "close amount" sub-score to clear
        // the suggestion threshold.
        $secondDue = $this->pendingDue($member, 103.0);
        $secondTx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 103.0, 'communication' => 'no reference at all',
            'counterparty' => 'LU12 3456 7890 1234 5678', 'status' => 'unmatched',
        ]);

        app(BankReconciliationService::class)->suggestMatches();

        $secondTx->refresh();
        $this->assertSame('suggested', $secondTx->status);
        $this->assertSame($secondDue->id, $secondTx->matched_payment_id);
    }

    /**
     * One bank account commonly pays for more than one family member (a
     * parent paying their own dues and a child's). Before this fix,
     * learnCounterparty() reassigned the shared account's member_id to
     * whoever was linked most recently — the earlier family member then
     * silently lost the "known account" benefit for anything they paid
     * from it afterwards.
     */
    public function test_learning_the_same_account_for_a_second_family_member_does_not_reassign_it(): void
    {
        $parent = $this->createMemberUser();
        $child = $this->createMemberUser();
        $parent->detail->update(['family_id' => $parent->id]);
        $child->detail->update(['family_id' => $parent->id]);

        $parentDue = $this->pendingDue($parent, 100.0);
        $parentTx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 100.0, 'communication' => 'x',
            'counterparty' => 'FAMILY ACCOUNT', 'matched_payment_id' => $parentDue->id, 'status' => 'suggested',
        ]);
        app(BankReconciliationService::class)->confirmMatch($parentTx);

        $childDue = $this->pendingDue($child, 50.0);
        $childTx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 50.0, 'communication' => 'x',
            'counterparty' => 'FAMILY ACCOUNT', 'matched_payment_id' => $childDue->id, 'status' => 'suggested',
        ]);
        app(BankReconciliationService::class)->confirmMatch($childTx);

        $this->assertSame(1, LedgerCounterparty::where('name', 'FAMILY ACCOUNT')->count());
        $this->assertSame($parent->id, LedgerCounterparty::where('name', 'FAMILY ACCOUNT')->first()->member_id);
    }

    /**
     * Companion to the test above: the "known account" scoring bonus must
     * reach every member of the family, not just whoever member_id happens
     * to point at right now.
     */
    public function test_an_unmatched_transaction_is_suggested_for_a_family_member_even_though_the_account_is_known_under_a_sibling(): void
    {
        $parent = $this->createMemberUser();
        $child = $this->createMemberUser();
        $parent->detail->update(['family_id' => $parent->id]);
        $child->detail->update(['family_id' => $parent->id]);

        $parentDue = $this->pendingDue($parent, 100.0);
        $parentTx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 100.0, 'communication' => 'x',
            'counterparty' => 'LU98 7654 3210 9876 5432', 'matched_payment_id' => $parentDue->id, 'status' => 'suggested',
        ]);
        app(BankReconciliationService::class)->confirmMatch($parentTx);

        // The account is now known under the parent's member_id. A new due
        // for the child, unrelated text — an exact amount match alone (20)
        // isn't enough to clear the 60 threshold; needs the family-aware
        // "known account" bonus (50) on top.
        $childDue = $this->pendingDue($child, 53.0);
        $childTx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 53.0, 'communication' => 'no reference at all',
            'counterparty' => 'LU98 7654 3210 9876 5432', 'status' => 'unmatched',
        ]);

        app(BankReconciliationService::class)->suggestMatches();

        $childTx->refresh();
        $this->assertSame('suggested', $childTx->status);
        $this->assertSame($childDue->id, $childTx->matched_payment_id);
    }

    /**
     * If a member's season was already settled through another path (the
     * Renewals page) while a bank-reconciliation suggestion for the same
     * payment sat unconfirmed, confirming it afterwards must not add to the
     * already-paid amount_paid — that would double-count the payment and
     * fabricate an overpayment credit. The transaction itself is left as is
     * so the bureau notices it and resolves it by hand.
     */
    public function test_confirming_a_match_already_settled_elsewhere_is_a_no_op(): void
    {
        $member = $this->createMemberUser();
        $pe = $this->pendingDue($member, 100.0);
        $pe->update(['status' => 'paid', 'amount_paid' => 100.0, 'paid_at' => now()]);
        $tx = BankTransaction::create([
            'transaction_date' => now(), 'amount' => 100.0, 'communication' => 'x',
            'counterparty' => 'x', 'matched_payment_id' => $pe->id, 'status' => 'suggested',
        ]);

        $confirmed = app(BankReconciliationService::class)->confirmMatch($tx);

        $this->assertFalse($confirmed);
        $this->assertSame('suggested', $tx->fresh()->status);
        $this->assertEqualsWithDelta(100.0, $pe->fresh()->amount_paid, 0.001);
    }
}
