<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BankTransaction;
use App\Models\LedgerTag;
use App\Models\LedgerTransaction;
use App\Models\PaymentExpected;
use App\Services\BankReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * BankTransaction (reconciliation) and LedgerTransaction (the Ledger's own
 * bookkeeping) are independent tables with no FK, but a bank_statement
 * upload now feeds both from the same export rows. Caught live: a payment
 * already tagged in the Ledger as something other than a membership due
 * (e.g. "extras" for a dinner top-up, or "trip_balance") was still offered
 * to the reconciliation matching passes, which could spuriously match it
 * against an unrelated pending cotisation. The Ledger's own classification
 * must be visible here, and respected by the matching passes.
 */
#[Group('p1')]
class BankReconciliationLedgerLinkTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function bankTx(array $overrides = []): BankTransaction
    {
        return BankTransaction::create(array_merge([
            'transaction_date' => '2026-11-05', 'amount' => 42.00,
            'communication' => 'repas sortie club', 'counterparty' => 'J DUPONT',
            'status' => 'unmatched',
        ], $overrides));
    }

    /** Same date/amount/counterparty_name as bankTx() above — the natural join key. */
    private function ledgerTxTaggedAs(string $tagSlug, array $overrides = []): LedgerTransaction
    {
        $tx = LedgerTransaction::create(array_merge([
            'transaction_date' => '2026-11-05', 'amount' => 42.00,
            'counterparty_name' => 'J DUPONT', 'communication_1' => 'repas sortie club',
            'dedup_hash' => 'hash-'.$tagSlug.'-'.uniqid(), 'state' => LedgerTransaction::STATE_RECOGNISED,
        ], $overrides));

        $tag = LedgerTag::firstOrCreate(['slug' => $tagSlug], ['label' => ucfirst($tagSlug), 'kind' => LedgerTag::KIND_FIXED]);
        $tx->tags()->attach($tag->id);

        return $tx;
    }

    public function test_a_transaction_tagged_extras_in_the_ledger_is_excluded_from_rule_based_matching(): void
    {
        $tx = $this->bankTx();
        $this->ledgerTxTaggedAs('extras');
        $user = $this->createMemberUser();
        PaymentExpected::create([
            'user_id' => $user->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 42.00, 'amount_paid' => 0, 'communication' => 'cotisation 2027',
            'status' => 'pending',
        ]);

        $matches = app(BankReconciliationService::class)->suggestMatches();

        $this->assertCount(0, $matches);
        $this->assertSame('unmatched', $tx->refresh()->status);
    }

    public function test_a_transaction_tagged_cotisation_in_the_ledger_is_still_matched(): void
    {
        $tx = $this->bankTx(['communication' => 'cotisation 2027 CEP']);
        $this->ledgerTxTaggedAs('cotisation', ['communication_1' => 'cotisation 2027 CEP']);
        $user = $this->createMemberUser();
        PaymentExpected::create([
            'user_id' => $user->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 42.00, 'amount_paid' => 0, 'communication' => 'cotisation 2027 CEP',
            'status' => 'pending',
        ]);

        $matches = app(BankReconciliationService::class)->suggestMatches();

        $this->assertCount(1, $matches);
        $this->assertSame('suggested', $tx->refresh()->status);
    }

    public function test_an_untagged_transaction_with_no_ledger_sibling_is_matched_as_before(): void
    {
        $tx = $this->bankTx(['communication' => 'cotisation 2027 CEP']);
        $user = $this->createMemberUser();
        PaymentExpected::create([
            'user_id' => $user->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 42.00, 'amount_paid' => 0, 'communication' => 'cotisation 2027 CEP',
            'status' => 'pending',
        ]);

        $matches = app(BankReconciliationService::class)->suggestMatches();

        $this->assertCount(1, $matches);
        $this->assertSame('suggested', $tx->refresh()->status);
    }

    public function test_a_non_cotisation_tagged_transaction_is_never_sent_to_the_ai_pass_either(): void
    {
        $this->bankTx();
        $this->ledgerTxTaggedAs('trip_balance');
        $user = $this->createMemberUser();
        PaymentExpected::create([
            'user_id' => $user->id, 'type' => 'membership', 'season_year' => '2027',
            'amount_due' => 42.00, 'amount_paid' => 0, 'communication' => 'unrelated',
            'status' => 'pending',
        ]);
        config(['services.cloudflare.account_id' => 'acc', 'services.cloudflare.api_token' => 'tok']);
        Http::fake(['api.cloudflare.com/*' => function (): void {
            $this->fail('Cloudflare should never be called — the only candidate is excluded.');
        }]);

        $matches = app(BankReconciliationService::class)->aiMatchRemaining();

        $this->assertCount(0, $matches);
    }

    public function test_the_reconciliation_screen_shows_the_ledger_tag_and_flags_it_as_not_a_due(): void
    {
        $this->bankTx();
        $this->ledgerTxTaggedAs('extras');

        $response = $this->actingAs($this->createBureauUser())->get(route('admin.payments.reconciliation'));

        $response->assertOk();
        $response->assertSee('Extras');
        $response->assertSee('Not a membership due', false);
    }
}
