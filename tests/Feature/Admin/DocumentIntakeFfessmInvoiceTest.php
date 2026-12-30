<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Jobs\ClassifyDocumentIntake;
use App\Models\DocumentIntake;
use App\Models\Federation;
use App\Models\MemberDetail;
use App\Models\MemberLicence;
use App\Models\User;
use App\Services\BankReconciliationService;
use App\Services\DocumentClassifierService;
use App\Services\FfessmInvoiceImportService;
use App\Services\InsuranceInvoiceImportService;
use App\Services\LedgerStatementImportService;
use App\Services\PdfTextExtractionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Text taken from real `pdftotext -layout` output of real FFESSM
 * "licence/brevet" invoices (confirmed on staging, poppler-utils isn't
 * installed in the dev sandbox) — invoice numbers/dates/amounts match the
 * actual samples, no member names appear anywhere in this document type.
 */
class DocumentIntakeFfessmInvoiceTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private Federation $ffessm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->ffessm = Federation::create(['acronym' => 'FFESSM', 'full_name' => 'FFESSM', 'visibility' => 'active']);
        Storage::fake('local');
    }

    private const FIVE_LINE_INVOICE = <<<'TEXT'
                                                                                                                 Facture
        FFESSM COMITE REGIONAL                                                                                       Date :                              15/11/2026
        GRAND EST
                                                                                                                 N° de facture :                     2027149
        ACADEMOS                                                                                                     Échéance :                          30/11/2026

                Qté      Article                     Description                                                                               Prix unitaire                           Total

                  18     01 ADULTE 2027              LICENCE ADULTE 2027                                                                               50,00€                        900,00€

                   1     02 JEUNE 2027               LICENCE JEUNE (12-16 ANS) 2027                                                                    31,50€                         31,50€

                   2     03 LICENCE                  LICENCE ENFANT (-12 ANS) 2027                                                                     14,50€                         29,00€
                         ENFANT (-12
                         ANS) 2027

                   1     05 FFESSM 2027              AFFILIATION FFESSM NATIONALE 2027                                                                 70,00€                         70,00€

                   1     06 CREST 2027               COTISATION CREST 2027                                                                             25,00€                         25,00€


                                                                                                                                                 Montant total          1 055,50€

         PERIODE DU 01/09/2026 AU 30/10/2026
        TEXT;

    private const TWO_LINE_INVOICE_WRAPPED_ARTICLE = <<<'TEXT'
                                                                                                                 Facture
        FFESSM COMITE REGIONAL                                                                                       Date :                              28/07/2025
        GRAND EST
                                                                                                                 N° de facture :                     20250675
        ACADEMOS                                                                                                     Échéance :                          12/08/2025

                Qté      Article                     Description                                                                               Prix unitaire                           Total

                   2     01 ADULTE 2025              LICENCE ADULTE 2025                                                                               48,00€                         96,00€

                  28     04 CARTE                    CARTE BREVET 2025                                                                                 16,00€                        448,00€
                         BREVET 2025


                                                                                                                                                    Montant total            544,00€

         PERIODE DU 01/05/2025 AU 30/06/2025
        TEXT;

    private const TYPO_PERIOD_INVOICE = <<<'TEXT'
                                                                                                                 Facture
        FFESSM COMITE REGIONAL                                                                                       Date :                              03/06/2025
        GRAND EST
                                                                                                                 N° de facture :                     20250541
        ACADEMOS                                                                                                     Échéance :                          18/06/2025

                Qté      Article                     Description                                                                               Prix unitaire                           Total

                   4     01 ADULTE 2025              LICENCE ADULTE 2025                                                                               48,00€                        192,00€

                   2     04 CARTE                    CARTE BREVET 2025                                                                                 16,00€                         32,00€
                         BREVET 2025


                                                                                                                                                    Montant total            224,00€

         PERIODE DU 01/03/2025 AU 230/04/2025
        TEXT;

    private function fakeExtractor(string $text): PdfTextExtractionService
    {
        return new class($text) extends PdfTextExtractionService
        {
            public function __construct(private string $text) {}

            public function extract(string $pdfPath): string
            {
                return $this->text;
            }
        };
    }

    private function classify(DocumentIntake $intake, string $text): void
    {
        (new ClassifyDocumentIntake($intake->id, 'ffessm_invoice'))->handle(
            $this->fakeExtractor($text),
            app(DocumentClassifierService::class),
            app(BankReconciliationService::class),
            app(LedgerStatementImportService::class),
            app(InsuranceInvoiceImportService::class),
            app(FfessmInvoiceImportService::class),
        );
        $intake->refresh();
    }

    private function makeIntake(string $filename = 'invoice.pdf'): DocumentIntake
    {
        Storage::disk('local')->put("document-intake/uploads/{$filename}", '%PDF fake content');
        $uploader = User::factory()->create();

        return DocumentIntake::create([
            'original_filename' => $filename,
            'file_path' => "document-intake/uploads/{$filename}",
            'status' => 'processing',
            'uploaded_by' => $uploader->id,
        ]);
    }

    public function test_happy_path_parses_all_lines_and_totals(): void
    {
        $intake = $this->makeIntake();
        $this->classify($intake, self::FIVE_LINE_INVOICE);

        $this->assertSame('routed', $intake->status);
        $result = $intake->import_result;
        $this->assertSame('2027149', $result['invoice_number']);
        $this->assertSame('15/11/2026', $result['invoice_date']);
        $this->assertSame('01/09/2026', $result['period_start']);
        $this->assertSame('30/10/2026', $result['period_end']);
        $this->assertCount(5, $result['lines']);
        $this->assertSame(1055.50, $result['grand_total']);
        $this->assertSame(21, $result['licence_expected']); // 18 + 1 + 2
        $this->assertSame(0, $result['brevet_expected']);
        $this->assertEquals(95.0, $result['club_fee_total']); // 70 + 25
    }

    public function test_wrapped_article_column_still_parses_as_one_row(): void
    {
        $intake = $this->makeIntake();
        $this->classify($intake, self::TWO_LINE_INVOICE_WRAPPED_ARTICLE);

        $this->assertSame('routed', $intake->status);
        $brevetLine = collect($intake->import_result['lines'])->firstWhere('code', '04');
        $this->assertNotNull($brevetLine);
        $this->assertSame(28, $brevetLine['qty']);
        $this->assertEquals(448.0, $brevetLine['total']);
        $this->assertSame(28, $intake->import_result['brevet_expected']);
    }

    public function test_a_malformed_period_is_flagged_but_does_not_block(): void
    {
        $intake = $this->makeIntake();
        $this->classify($intake, self::TYPO_PERIOD_INVOICE);

        $this->assertSame('routed', $intake->status);
        $this->assertNull($intake->import_result['period_start']);
        $this->assertNull($intake->import_result['period_end']);
        $this->assertTrue($intake->import_result['period_unparseable']);
    }

    public function test_a_licence_count_mismatch_is_surfaced_but_does_not_block(): void
    {
        $intake = $this->makeIntake();
        // No MemberLicence rows created at all — invoice expects 21, actual is 0.
        $this->classify($intake, self::FIVE_LINE_INVOICE);

        $this->assertSame('routed', $intake->status);
        $this->assertSame(21, $intake->import_result['licence_expected']);
        $this->assertSame(0, $intake->import_result['licence_actual']);
    }

    public function test_a_matching_licence_count_is_not_flagged(): void
    {
        $intake = $this->makeIntake();
        for ($i = 0; $i < 21; $i++) {
            $user = User::factory()->create();
            MemberLicence::create([
                'user_id' => $user->id,
                'federation_id' => $this->ffessm->id,
                'licence_request_date' => '2026-09-15',
            ]);
        }

        $this->classify($intake, self::FIVE_LINE_INVOICE);

        $this->assertSame(21, $intake->import_result['licence_expected']);
        $this->assertSame(21, $intake->import_result['licence_actual']);
    }

    public function test_a_brevet_count_match_against_member_detail_brevet_date(): void
    {
        $intake = $this->makeIntake();
        for ($i = 0; $i < 28; $i++) {
            $user = User::factory()->create();
            MemberDetail::create(['user_id' => $user->id, 'brevet_date' => '2025-05-20']);
        }

        $this->classify($intake, self::TWO_LINE_INVOICE_WRAPPED_ARTICLE);

        $this->assertSame(28, $intake->import_result['brevet_expected']);
        $this->assertSame(28, $intake->import_result['brevet_actual']);
    }

    private const OVERLAPPING_INVOICE = <<<'TEXT'
                                                                                                             Facture
        FFESSM COMITE REGIONAL                                                                                       Date :                              20/10/2026
        GRAND EST
                                                                                                             N° de facture :                     2027999
        ACADEMOS                                                                                                     Échéance :                          05/11/2026

                Qté      Article                     Description                                                                               Prix unitaire                           Total

                   1     05 FFESSM 2027              AFFILIATION FFESSM NATIONALE 2027                                                                 70,00€                         70,00€


                                                                                                                                                    Montant total           70,00€

         PERIODE DU 15/10/2026 AU 15/12/2026
        TEXT;

    /**
     * Overlap detection is computed fresh on every index() render (not
     * stamped once at import time) — so it must show on both invoices
     * without ever reclassifying the one that was imported first.
     */
    public function test_two_invoices_with_overlapping_periods_flag_each_other_on_the_index_page(): void
    {
        $first = $this->makeIntake('first.pdf');
        $this->classify($first, self::FIVE_LINE_INVOICE); // 01/09/2026 - 30/10/2026

        $second = $this->makeIntake('second.pdf');
        $this->classify($second, self::OVERLAPPING_INVOICE); // 15/10/2026 - 15/12/2026

        $bureau = $this->createBureauUser();
        $response = $this->actingAs($bureau)->get(route('admin.document-intake.index'));

        $response->assertOk();
        $response->assertSeeText('2027999', false);
        $response->assertSeeText('2027149', false);
        $response->assertSee(__('Period overlaps invoice :number (:start to :end) already on file — check whether one of them was retracted.', [
            'number' => '2027999', 'start' => '15/10/2026', 'end' => '15/12/2026',
        ]));
    }

    public function test_a_reupload_of_the_same_invoice_number_is_marked_duplicate_not_reimported(): void
    {
        $first = $this->makeIntake('first.pdf');
        $this->classify($first, self::FIVE_LINE_INVOICE);
        $this->assertSame('routed', $first->status);

        $retry = $this->makeIntake('retry.pdf');
        $this->classify($retry, self::FIVE_LINE_INVOICE);

        $this->assertSame('duplicate', $retry->status);
        $this->assertNull($retry->library_file_id);
        $this->assertSame(1, DocumentIntake::whereNotNull('library_file_id')->where('detected_type', 'ffessm_invoice')->count());
    }

    public function test_the_index_page_renders_a_routed_a_failed_and_an_unparseable_period_intake(): void
    {
        $routed = $this->makeIntake('routed.pdf');
        $this->classify($routed, self::FIVE_LINE_INVOICE);

        $unparseable = $this->makeIntake('unparseable.pdf');
        $this->classify($unparseable, self::TYPO_PERIOD_INVOICE);

        $failed = $this->makeIntake('failed.pdf');
        $this->classify($failed, 'not a recognisable invoice at all');
        $this->assertSame('failed', $failed->status);

        $bureau = $this->createBureauUser();
        $response = $this->actingAs($bureau)->get(route('admin.document-intake.index'));

        $response->assertOk();
        $response->assertSeeText(__('FFESSM invoice'), false);
        $response->assertSeeText(__('Could not read the billing period — check manually.'), false);
    }

    public function test_store_accepts_an_ffessm_invoice_upload(): void
    {
        $bureau = $this->createBureauUser();
        $file = UploadedFile::fake()->create('invoice.pdf', 100, 'application/pdf');

        Bus::fake();

        $response = $this->actingAs($bureau)->post(route('admin.document-intake.store'), [
            'intake_type' => 'ffessm_invoice',
            'files' => [$file],
        ]);

        $response->assertRedirect();
        $this->assertSame(1, DocumentIntake::where('status', 'processing')->count());
    }

    public function test_filing_into_the_library_is_idempotent_on_retry(): void
    {
        $intake = $this->makeIntake();
        $this->classify($intake, self::FIVE_LINE_INVOICE);

        $this->assertNotNull($intake->library_file_id);
        $firstLibraryFileId = $intake->library_file_id;

        $intake->update(['status' => 'processing']);
        $this->classify($intake, self::FIVE_LINE_INVOICE);

        $this->assertSame($firstLibraryFileId, $intake->library_file_id);
    }
}
