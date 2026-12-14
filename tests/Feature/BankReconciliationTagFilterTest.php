<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BankTransaction;
use App\Models\LedgerTag;
use App\Models\LedgerTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * The reconciliation screen's "filter by Ledger tag" control: e.g. show only
 * cotisation lines, only extras, or everything except extras.
 */
#[Group('p1')]
class BankReconciliationTagFilterTest extends TestCase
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

    /** Same date/amount/counterparty_name as the matching bankTx() — the natural join key. */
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

    public function test_filtering_by_tag_shows_only_matching_transactions(): void
    {
        $cotisation = $this->bankTx(['communication' => 'cotisation 2027', 'counterparty' => 'A MEMBER']);
        $this->ledgerTxTaggedAs('cotisation', ['communication_1' => 'cotisation 2027', 'counterparty_name' => 'A MEMBER']);
        $extras = $this->bankTx();
        $this->ledgerTxTaggedAs('extras');

        $response = $this->actingAs($this->createBureauUser())
            ->get(route('admin.payments.reconciliation', ['tag' => 'extras']));

        $response->assertOk();
        $response->assertSee('repas sortie club');
        $response->assertDontSee('cotisation 2027');
    }

    public function test_excluding_a_tag_shows_everything_else(): void
    {
        $this->bankTx(['communication' => 'cotisation 2027', 'counterparty' => 'A MEMBER']);
        $this->ledgerTxTaggedAs('cotisation', ['communication_1' => 'cotisation 2027', 'counterparty_name' => 'A MEMBER']);
        $this->bankTx();
        $this->ledgerTxTaggedAs('extras');

        $response = $this->actingAs($this->createBureauUser())
            ->get(route('admin.payments.reconciliation', ['tag' => 'extras', 'exclude' => '1']));

        $response->assertOk();
        $response->assertSee('cotisation 2027');
        $response->assertDontSee('repas sortie club');
    }

    public function test_untagged_filter_excludes_classified_transactions(): void
    {
        $this->bankTx(['communication' => 'no ledger sibling here', 'counterparty' => 'NOBODY']);
        $this->bankTx();
        $this->ledgerTxTaggedAs('extras');

        $response = $this->actingAs($this->createBureauUser())
            ->get(route('admin.payments.reconciliation', ['tag' => '__untagged']));

        $response->assertOk();
        $response->assertSee('no ledger sibling here');
        $response->assertDontSee('repas sortie club');
    }

    public function test_no_filter_shows_everything(): void
    {
        $this->bankTx(['communication' => 'cotisation 2027']);
        $this->bankTx();
        $this->ledgerTxTaggedAs('extras');

        $response = $this->actingAs($this->createBureauUser())
            ->get(route('admin.payments.reconciliation'));

        $response->assertOk();
        $response->assertSee('cotisation 2027');
        $response->assertSee('repas sortie club');
    }
}
