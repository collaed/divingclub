<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\LedgerTransaction;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * LedgerTransaction::joinCommunicationLines() — the bank hard-wraps a
 * single communication across up to 4 fixed 35-character fields, cutting
 * mid-word when the text overflows one field. Reported on a real line:
 * "REFERENCE NO 5494591/14.10.2026/PAI" (exactly 35 chars) continuing as
 * "EMENT NO.0051059271" — joining with a plain space broke "PAIEMENT" into
 * "PAI EMENT".
 */
#[Group('p1')]
class LedgerTransactionCommunicationTest extends TestCase
{
    public function test_a_line_that_fills_the_full_35_characters_is_joined_with_no_space(): void
    {
        $result = LedgerTransaction::joinCommunicationLines([
            'REFERENCE NO 5494591/14.10.2026/PAI', 'EMENT NO.0051059271',
        ]);

        $this->assertSame('REFERENCE NO 5494591/14.10.2026/PAIEMENT NO.0051059271', $result);
    }

    public function test_a_short_line_that_did_not_hit_the_limit_is_joined_with_a_space(): void
    {
        $result = LedgerTransaction::joinCommunicationLines([
            'GRP Collart 4366013', '5494591 - Cap Vert',
        ]);

        $this->assertSame('GRP Collart 4366013 5494591 - Cap Vert', $result);
    }

    public function test_null_and_empty_lines_are_skipped(): void
    {
        $result = LedgerTransaction::joinCommunicationLines(['Cotisation 2027', null, '', 'Loisir 1']);

        $this->assertSame('Cotisation 2027 Loisir 1', $result);
    }

    public function test_the_communication_accessor_uses_the_same_join(): void
    {
        $tx = new LedgerTransaction([
            'communication_1' => 'REFERENCE NO 5494591/14.10.2026/PAI',
            'communication_2' => 'EMENT NO.0051059271',
        ]);

        $this->assertSame('REFERENCE NO 5494591/14.10.2026/PAIEMENT NO.0051059271', $tx->communication());
    }
}
