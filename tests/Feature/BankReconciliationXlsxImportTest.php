<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\BankTransaction;
use App\Services\BankReconciliationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Same bank export format as LedgerStatementImportServiceTest, now also
 * accepted by Bank Reconciliation's "Excel Upload" tab — preferred over
 * the PDF Upload tab for the same reason: typed dates/amounts and a real
 * IBAN, no OCR text to parse.
 */
#[Group('p1')]
class BankReconciliationXlsxImportTest extends TestCase
{
    use RefreshDatabase;

    private const HEADER = [
        'Date transaction', 'Description', 'Date valeur', 'Montant en EUR', 'Extrait', 'Solde journalier',
        'Opération', 'Communication 1', 'Communication 2', 'Communication 3', 'Communication 4',
        'Compte bénéficiaire', 'Nom de la contrepartie', 'Adresse de la contrepartie', 'Localité de la contrepartie',
    ];

    /** @param  array<int, array<int, mixed>>  $rows */
    private function makeXlsx(array $rows, array $header = self::HEADER): string
    {
        $path = tempnam(sys_get_temp_dir(), 'bankrecon_').'.xlsx';
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray($header, null, 'A1');
        foreach ($rows as $i => $row) {
            $sheet->fromArray($row, null, 'A'.($i + 2));
            if (array_key_exists(0, $row)) {
                $sheet->setCellValue('A'.($i + 2), Date::PHPToExcel($row[0]));
            }
        }
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }

    public function test_an_incoming_transfer_is_imported_with_iban_and_communication(): void
    {
        $path = $this->makeXlsx([
            [strtotime('2026-03-17'), 'Virement', null, 153.5, '1', 24721.77, 'VIR', 'CLUB-2026-3-DUPONT', 'MARIE', null, null, 'LU680019335575380000', 'DUPONT MARIE', 'RUE CLAIE 95', '6792 HALANZY'],
        ]);

        $result = app(BankReconciliationService::class)->parseXlsxStatement($path, 'EXTRACT-1');

        $this->assertCount(1, $result['transactions']);
        $tx = BankTransaction::firstOrFail();
        $this->assertSame('2026-03-17', $tx->transaction_date->toDateString());
        $this->assertEqualsWithDelta(153.5, (float) $tx->amount, 0.001);
        $this->assertSame('CLUB-2026-3-DUPONT MARIE DUPONT MARIE', $tx->communication);
        $this->assertSame('LU680019335575380000', $tx->counterparty);
        $this->assertSame('EXTRACT-1', $tx->statement_ref);
        @unlink($path);
    }

    public function test_an_outgoing_transfer_is_not_imported(): void
    {
        $path = $this->makeXlsx([
            [strtotime('2026-03-17'), 'Virement', null, -80.91, '1', 24260.27, 'VIR', 'Remboursement', null, null, null, 'LU68', 'COLLART EDDY', null, null],
        ]);

        $result = app(BankReconciliationService::class)->parseXlsxStatement($path);

        $this->assertSame([], $result['transactions']);
        $this->assertSame(0, BankTransaction::count());
        @unlink($path);
    }

    /**
     * The bank's export is always the full account history, not a diff —
     * re-uploading it to pick up the latest few lines re-presents every
     * previously-imported line too. Those must be recognised and skipped,
     * not re-inserted as fresh duplicates (see app/Services/BankReconciliationService.php).
     */
    public function test_reimporting_the_same_statement_does_not_create_duplicates(): void
    {
        $row = [strtotime('2026-03-17'), 'Virement', null, 153.5, '1', 24721.77, 'VIR', 'CLUB-2026-3-DUPONT', 'MARIE', null, null, 'LU680019335575380000', 'DUPONT MARIE', 'RUE CLAIE 95', '6792 HALANZY'];

        $path1 = $this->makeXlsx([$row]);
        $first = app(BankReconciliationService::class)->parseXlsxStatement($path1);
        @unlink($path1);

        $path2 = $this->makeXlsx([$row]);
        $second = app(BankReconciliationService::class)->parseXlsxStatement($path2);
        @unlink($path2);

        $this->assertCount(1, $first['transactions']);
        $this->assertSame(0, $first['duplicates']);
        $this->assertSame([], $second['transactions']);
        $this->assertSame(1, $second['duplicates']);
        $this->assertSame(1, BankTransaction::count());
    }

    public function test_a_line_with_no_iban_still_records_the_counterpartys_name(): void
    {
        // Real export lines very commonly leave "Compte bénéficiaire" (IBAN)
        // blank while "Nom de la contrepartie" is always filled — the name
        // must not be silently discarded in that case (it's what
        // learnCounterparty() needs to remember this payer for next time).
        $path = $this->makeXlsx([
            [strtotime('2026-11-17'), 'Virement', null, 205.0, '11', 16140.05, 'VIR', 'DIANA VAZQUEZ - Cotisation 2027 Ass', 'imile Loisir 1', null, null, null, 'M. DRANCA FLORIAN', '47 RUE ANTOINE MEYER', 'LUXEMBOURG-2153'],
        ]);

        $result = app(BankReconciliationService::class)->parseXlsxStatement($path);

        $this->assertCount(1, $result['transactions']);
        $this->assertSame('M. DRANCA FLORIAN', BankTransaction::sole()->counterparty);
    }

    public function test_reimporting_a_line_whose_iban_was_blank_is_still_recognised_as_a_duplicate(): void
    {
        // Before this fix, a blank-IBAN line was stored with counterparty ''
        // — re-uploading the bank's cumulative history (which always
        // re-presents every past line) must not treat that already-known
        // row as new just because it's now read with the name instead.
        $row = [strtotime('2026-11-17'), 'Virement', null, 205.0, '11', 16140.05, 'VIR', 'DIANA VAZQUEZ - Cotisation 2027 Ass', 'imile Loisir 1', null, null, null, 'M. DRANCA FLORIAN', '47 RUE ANTOINE MEYER', 'LUXEMBOURG-2153'];
        BankTransaction::create([
            'transaction_date' => '2026-11-17', 'amount' => 205.0,
            'communication' => 'DIANA VAZQUEZ - Cotisation 2027 Assimile Loisir 1 M. DRANCA FLORIAN',
            'counterparty' => '',
        ]);

        $path = $this->makeXlsx([$row]);
        $result = app(BankReconciliationService::class)->parseXlsxStatement($path);

        $this->assertSame([], $result['transactions']);
        $this->assertSame(1, $result['duplicates']);
        $this->assertSame(1, BankTransaction::count());
    }

    /**
     * Real line reported from production: "Communication 1" fills the full
     * 35-character field and cuts off mid-word; joining it to "Communication
     * 2" with a space broke "PAIEMENT" into "PAI EMENT".
     */
    public function test_a_communication_line_that_hits_the_35_character_limit_is_not_split_mid_word(): void
    {
        $path = $this->makeXlsx([
            [strtotime('2026-10-14'), 'Virement', null, 50.0, '10', 20000.0, 'VIR', 'REFERENCE NO 5494591/14.10.2026/PAI', 'EMENT NO.0051059271', null, null, null, 'LUXAIR S A', null, null],
        ]);

        app(BankReconciliationService::class)->parseXlsxStatement($path);

        $this->assertSame('REFERENCE NO 5494591/14.10.2026/PAIEMENT NO.0051059271 LUXAIR S A', BankTransaction::sole()->communication);
    }

    public function test_an_unrecognised_header_is_refused(): void
    {
        $path = $this->makeXlsx([['x']], ['Not', 'The', 'Right', 'Header']);

        $this->expectException(\RuntimeException::class);
        app(BankReconciliationService::class)->parseXlsxStatement($path);
        @unlink($path);
    }
}
