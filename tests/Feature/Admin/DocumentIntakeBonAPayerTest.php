<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Jobs\ClassifyDocumentIntake;
use App\Models\DocumentIntake;
use App\Models\Federation;
use App\Models\LibraryFile;
use App\Models\MemberDetail;
use App\Models\MemberLicence;
use App\Models\Season;
use App\Models\User;
use App\Services\BankReconciliationService;
use App\Services\DocumentClassifierService;
use App\Services\FfessmInvoiceImportService;
use App\Services\InsuranceBonAPayerService;
use App\Services\InsuranceInvoiceImportService;
use App\Services\LedgerStatementImportService;
use App\Services\PdfTextExtractionService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Covers the "Bon à payer" recap generated once every file in an upload
 * batch (DocumentIntake.batch_id) has finished processing — one PDF filed
 * into the Library (/Bureau/Compta) per batch of insurance bordereaux.
 * Fabricated bordereau text, same convention as DocumentIntakeInsuranceInvoiceTest.
 */
class DocumentIntakeBonAPayerTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private User $uploader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Federation::create(['acronym' => 'FFESSM', 'full_name' => 'FFESSM', 'visibility' => 'active']);
        Storage::fake('local');
        $this->uploader = $this->createBureauUser();
    }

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

    private function classify(DocumentIntake $intake, string $text, ?string $forcedType = 'insurance_invoice'): void
    {
        (new ClassifyDocumentIntake($intake->id, $forcedType))->handle(
            $this->fakeExtractor($text),
            app(DocumentClassifierService::class),
            app(BankReconciliationService::class),
            app(LedgerStatementImportService::class),
            app(InsuranceInvoiceImportService::class),
            app(FfessmInvoiceImportService::class),
        );
        $intake->refresh();
    }

    private function makeIntake(string $filename, string $batchId): DocumentIntake
    {
        Storage::disk('local')->put('document-intake/uploads/'.$filename, '%PDF fake content');

        return DocumentIntake::create([
            'original_filename' => $filename, 'file_path' => 'document-intake/uploads/'.$filename,
            'status' => 'processing', 'batch_id' => $batchId, 'uploaded_by' => $this->uploader->id,
        ]);
    }

    /** Same dues-year rollover rule the service uses, so the expected folder isn't hardcoded to "today". */
    private function currentSeasonFolder(): string
    {
        $duesYear = (int) Season::currentDuesYear();

        return '/Bureau/Compta/'.($duesYear - 1).'-'.$duesYear;
    }

    public function test_two_bordereaux_uploaded_together_recap_into_one_bon_a_payer(): void
    {
        $batchId = (string) Str::uuid();

        $textA = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00111111 20/12/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            20/12/2026 Loisir 1 A-99-500001 ALPHA Anna 25,00 €
            TEXT;
        $textB = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00222222 21/12/2026 1 59,50 €
            Date Formule N° licence Licencié(e) Cotisation
            21/12/2026 Loisir 2 Top A-99-500002 BETA Bob 59,50 €
            TEXT;

        $intakeA = $this->makeIntake('bordereau-a.pdf', $batchId);
        $intakeB = $this->makeIntake('bordereau-b.pdf', $batchId);

        $this->classify($intakeA, $textA);
        $this->classify($intakeB, $textB);
        $intakeA->refresh(); // finalized by B's run, after A's own classify() already returned

        $this->assertNotNull($intakeA->bon_a_payer_file_id);
        $this->assertSame($intakeA->bon_a_payer_file_id, $intakeB->bon_a_payer_file_id);
        $this->assertSame(3, LibraryFile::count()); // 2 bordereaux filed + 1 "Bon à payer" recap

        $file = LibraryFile::find($intakeA->bon_a_payer_file_id);
        $this->assertSame($this->currentSeasonFolder(), $file->folder);
        $this->assertSame('bureau', $file->visibility);
        $this->assertStringContainsString('84,50', $file->description); // 25,00 + 59,50
        $this->assertStringStartsWith('Bap assurances optionnelles ', $file->original_name);
    }

    public function test_the_appendix_renders_every_page_of_a_multi_page_bordereau(): void
    {
        if (trim((string) shell_exec('which pdftoppm')) === '') {
            $this->markTestSkipped('pdftoppm (poppler-utils) is not available in this environment.');
        }

        Storage::disk('local')->put('document-intake/uploads/multipage.pdf', Pdf::loadHTML(
            '<html><body><div>Page 1</div><div style="page-break-before: always;">Page 2</div><div style="page-break-before: always;">Page 3</div></body></html>'
        )->output());

        $method = new \ReflectionMethod(InsuranceBonAPayerService::class, 'renderThumbnails');
        $thumbnails = $method->invoke(app(InsuranceBonAPayerService::class), 'document-intake/uploads/multipage.pdf');

        $this->assertCount(3, $thumbnails);
        $this->assertStringStartsWith('data:image/png;base64,', $thumbnails[0]);
    }

    public function test_a_matched_bordereau_is_filed_into_the_library_and_linked_from_the_licence(): void
    {
        $batchId = (string) Str::uuid();
        $ffessm = Federation::sole();
        $user = User::factory()->create();
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Anna', 'last_name' => 'Alpha']);
        $licence = MemberLicence::create(['user_id' => $user->id, 'federation_id' => $ffessm->id, 'licence_number' => 'A-99-500001']);

        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00888888 20/12/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            20/12/2026 Loisir 1 A-99-500001 ALPHA Anna 25,00 €
            TEXT;

        $intake = $this->makeIntake('bordereau.pdf', $batchId);
        $this->classify($intake, $text);

        $this->assertNotNull($intake->library_file_id);
        $filedBordereau = LibraryFile::find($intake->library_file_id);
        $this->assertSame($this->currentSeasonFolder(), $filedBordereau->folder);
        $this->assertStringContainsString('F00888888', $filedBordereau->original_name);
        $this->assertStringStartsWith('Facture assurances optionnelles ', $filedBordereau->original_name);

        $licence->refresh();
        $this->assertSame($intake->library_file_id, $licence->bordereau_library_file_id);
    }

    public function test_reclassifying_an_already_filed_intake_does_not_file_a_second_copy(): void
    {
        $batchId = (string) Str::uuid();
        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00123123 20/12/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            20/12/2026 Loisir 1 A-99-500010 KAPPA Kim 25,00 €
            TEXT;

        $intake = $this->makeIntake('reclassified.pdf', $batchId);
        $this->classify($intake, $text);
        $firstFileId = $intake->library_file_id;
        $this->assertNotNull($firstFileId);

        $intake->update(['status' => 'processing']);
        $this->classify($intake, $text);

        $this->assertSame($firstFileId, $intake->library_file_id);
        $this->assertSame(2, LibraryFile::count()); // the one invoice filed once + 1 recap — not 2 invoices
    }

    public function test_the_filed_invoice_is_named_and_filed_by_the_bordereaus_own_date_not_todays(): void
    {
        // A document processed well after the bordereau's own date (e.g. a
        // retry days later) must still be named and filed by when it was
        // actually issued — not by whatever day it happened to be uploaded
        // or retried.
        $this->travel(45)->days();

        $batchId = (string) Str::uuid();
        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00999999 29/10/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            29/10/2026 Loisir 1 A-99-500009 IOTA Ida 25,00 €
            TEXT;

        $intake = $this->makeIntake('late.pdf', $batchId);
        $this->classify($intake, $text);

        $filedBordereau = LibraryFile::find($intake->library_file_id);
        $this->assertSame('Facture assurances optionnelles 29-10-2026 - F00999999.pdf', $filedBordereau->original_name);
        $duesYear = (int) Season::currentDuesYear(Carbon::createFromFormat('d/m/Y', '29/10/2026'));
        $this->assertSame('/Bureau/Compta/'.($duesYear - 1).'-'.$duesYear, $filedBordereau->folder);
    }

    public function test_a_single_file_batch_still_generates_its_own_recap(): void
    {
        $batchId = (string) Str::uuid();
        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00333333 22/12/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            22/12/2026 Loisir 1 A-99-500003 GAMMA Gilles 25,00 €
            TEXT;

        $intake = $this->makeIntake('solo.pdf', $batchId);
        $this->classify($intake, $text);

        $this->assertNotNull($intake->bon_a_payer_file_id);
        $this->assertSame(2, LibraryFile::count()); // the bordereau filed + 1 "Bon à payer" recap
    }

    public function test_a_failed_document_in_the_batch_is_excluded_but_does_not_block_the_recap(): void
    {
        $batchId = (string) Str::uuid();

        // Declares 2 rows but only has 1 — integrity check fails, status 'failed'.
        $badText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00444444 23/12/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            23/12/2026 Loisir 1 A-99-500004 DELTA Denise 25,00 €
            TEXT;
        $goodText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00555555 24/12/2026 1 33,50 €
            Date Formule N° licence Licencié(e) Cotisation
            24/12/2026 Loisir 1 Top A-99-500005 EPSILON Eric 33,50 €
            TEXT;

        $badIntake = $this->makeIntake('bad.pdf', $batchId);
        $goodIntake = $this->makeIntake('good.pdf', $batchId);

        $this->classify($badIntake, $badText);
        $this->assertSame('failed', $badIntake->status);
        $this->assertNull($badIntake->bon_a_payer_file_id);

        $this->classify($goodIntake, $goodText);

        // A mix of failed + eligible needs a human decision before anything
        // is generated — nothing yet, for either sibling.
        $goodIntake->refresh();
        $this->assertNull($goodIntake->bon_a_payer_file_id);

        DocumentIntake::where('batch_id', $batchId)->update(['batch_decision' => 'generate_partial']);
        app(InsuranceBonAPayerService::class)->finalizeBatch(DocumentIntake::where('batch_id', $batchId)->get());
        $goodIntake->refresh();
        $badIntake->refresh();

        $this->assertNotNull($goodIntake->bon_a_payer_file_id);
        $this->assertNull($badIntake->bon_a_payer_file_id); // excluded — never shares the stamp (only actually-included invoices do)

        $file = LibraryFile::find($goodIntake->bon_a_payer_file_id);
        $this->assertStringContainsString('33,50', $file->description);
        $this->assertStringNotContainsString('25,00', $file->description); // the failed one's amount is never counted
    }

    public function test_a_mixed_batch_with_no_decision_yet_generates_nothing(): void
    {
        $batchId = (string) Str::uuid();
        $badText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00111112 23/12/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            23/12/2026 Loisir 1 A-99-500011 LAMBDA Luc 25,00 €
            TEXT;
        $goodText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00111113 24/12/2026 1 33,50 €
            Date Formule N° licence Licencié(e) Cotisation
            24/12/2026 Loisir 1 Top A-99-500012 MU Marc 33,50 €
            TEXT;

        $badIntake = $this->makeIntake('bad.pdf', $batchId);
        $goodIntake = $this->makeIntake('good.pdf', $batchId);

        $this->classify($badIntake, $badText);
        $this->classify($goodIntake, $goodText);

        $this->assertNull($goodIntake->bon_a_payer_file_id);
        $this->assertNull(DocumentIntake::find($badIntake->id)->batch_decision);
        $this->assertSame(1, LibraryFile::count()); // the succeeded one's own invoice gets filed regardless — no Bon à payer yet
    }

    public function test_a_hold_all_decision_waits_until_the_last_failed_sibling_is_retried(): void
    {
        $batchId = (string) Str::uuid();
        $badText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00111114 23/12/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            23/12/2026 Loisir 1 A-99-500013 NU Nadia 25,00 €
            TEXT;
        $goodText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00111115 24/12/2026 1 33,50 €
            Date Formule N° licence Licencié(e) Cotisation
            24/12/2026 Loisir 1 Top A-99-500014 XI Xavier 33,50 €
            TEXT;

        $badIntake = $this->makeIntake('bad.pdf', $batchId);
        $goodIntake = $this->makeIntake('good.pdf', $batchId);

        $this->classify($badIntake, $badText);
        $this->classify($goodIntake, $goodText);

        DocumentIntake::where('batch_id', $batchId)->update(['batch_decision' => 'hold_all']);
        app(InsuranceBonAPayerService::class)->finalizeBatch(DocumentIntake::where('batch_id', $batchId)->get());
        $this->assertNull($goodIntake->refresh()->bon_a_payer_file_id); // still waiting on the failed one
        $this->assertSame(1, LibraryFile::count()); // the succeeded one's own invoice only — no Bon à payer yet

        $retryText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00111114 23/12/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            23/12/2026 Loisir 1 A-99-500013 NU Nadia 25,00 €
            TEXT;
        $badIntake->update(['status' => 'processing', 'error' => null]);
        $this->classify($badIntake, $retryText);

        $badIntake->refresh();
        $goodIntake->refresh();
        $this->assertNotNull($badIntake->bon_a_payer_file_id);
        $this->assertSame($badIntake->bon_a_payer_file_id, $goodIntake->bon_a_payer_file_id); // one full-batch recap, not an addendum — nothing was ever issued
        $this->assertSame(3, LibraryFile::count()); // 2 invoices filed + 1 recap

        $file = LibraryFile::find($badIntake->bon_a_payer_file_id);
        $this->assertStringContainsString('58,50', $file->description); // 25,00 + 33,50 — both in the one recap
    }

    public function test_retrying_a_previously_failed_sibling_of_an_already_recapped_batch_produces_an_addendum(): void
    {
        // A batch's first recap may already have been acted on (paid) — a
        // later success from a previously-failed sibling must never change
        // that total. It gets its own small recap instead.
        $batchId = (string) Str::uuid();
        $badText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00444444 23/12/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            23/12/2026 Loisir 1 A-99-500004 DELTA Denise 25,00 €
            TEXT;
        $goodText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00555555 24/12/2026 1 33,50 €
            Date Formule N° licence Licencié(e) Cotisation
            24/12/2026 Loisir 1 Top A-99-500005 EPSILON Eric 33,50 €
            TEXT;

        $badIntake = $this->makeIntake('bad.pdf', $batchId);
        $goodIntake = $this->makeIntake('good.pdf', $batchId);

        $this->classify($badIntake, $badText);
        $this->classify($goodIntake, $goodText);

        DocumentIntake::where('batch_id', $batchId)->update(['batch_decision' => 'generate_partial']);
        app(InsuranceBonAPayerService::class)->finalizeBatch(DocumentIntake::where('batch_id', $batchId)->get());
        $goodIntake->refresh();
        $originalFileId = $goodIntake->bon_a_payer_file_id;
        $this->assertNotNull($originalFileId);
        $originalDescriptionBefore = LibraryFile::find($originalFileId)->description;

        $this->travel(1)->day();

        $retryText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00444444 23/12/2026 2 50,00 €
            Date Formule N° licence Licencié(e) Cotisation
            23/12/2026 Loisir 1 A-99-500004 DELTA Denise 25,00 €
            23/12/2026 Loisir 1 A-99-500008 THETA Theo 25,00 €
            TEXT;
        $badIntake->update(['status' => 'processing', 'error' => null]);
        $this->classify($badIntake, $retryText);

        $this->assertNotSame('failed', $badIntake->status);
        $this->assertNotNull($badIntake->bon_a_payer_file_id);
        $this->assertNotSame($originalFileId, $badIntake->bon_a_payer_file_id); // a new addendum, not the original

        $goodIntake->refresh();
        $this->assertSame($originalFileId, $goodIntake->bon_a_payer_file_id); // original untouched

        $original = LibraryFile::find($originalFileId);
        $this->assertSame($originalDescriptionBefore, $original->description); // byte-for-byte untouched

        $addendum = LibraryFile::find($badIntake->bon_a_payer_file_id);
        $this->assertStringContainsString('F00444444', $addendum->description);
        $this->assertStringContainsString('50,00', $addendum->description);
        $this->assertStringContainsString($original->original_name, $addendum->description); // names the original it supplements
    }

    public function test_a_hold_all_decision_can_be_upgraded_to_generate_partial(): void
    {
        $batchId = (string) Str::uuid();
        $badText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00111116 23/12/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            23/12/2026 Loisir 1 A-99-500015 OMICRON Oscar 25,00 €
            TEXT;
        $goodText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00111117 24/12/2026 1 33,50 €
            Date Formule N° licence Licencié(e) Cotisation
            24/12/2026 Loisir 1 Top A-99-500016 PI Paul 33,50 €
            TEXT;

        $badIntake = $this->makeIntake('bad.pdf', $batchId);
        $goodIntake = $this->makeIntake('good.pdf', $batchId);

        $this->classify($badIntake, $badText);
        $this->classify($goodIntake, $goodText);

        DocumentIntake::where('batch_id', $batchId)->update(['batch_decision' => 'hold_all']);
        app(InsuranceBonAPayerService::class)->finalizeBatch(DocumentIntake::where('batch_id', $batchId)->get());
        $this->assertNull($goodIntake->refresh()->bon_a_payer_file_id);

        // The failed one turns out unfixable — upgrade to pay for what's ready.
        DocumentIntake::where('batch_id', $batchId)->update(['batch_decision' => 'generate_partial']);
        app(InsuranceBonAPayerService::class)->finalizeBatch(DocumentIntake::where('batch_id', $batchId)->get());

        $goodIntake->refresh();
        $this->assertNotNull($goodIntake->bon_a_payer_file_id);
        $this->assertSame(2, LibraryFile::count()); // the succeeded one's own invoice + the recap
    }

    public function test_a_batch_where_every_document_fails_generates_no_recap(): void
    {
        $batchId = (string) Str::uuid();
        $badText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00666666 25/12/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            25/12/2026 Loisir 1 A-99-500006 ZETA Zoe 25,00 €
            TEXT;

        $intake = $this->makeIntake('all-bad.pdf', $batchId);
        $this->classify($intake, $badText);

        $this->assertSame('failed', $intake->status);
        $this->assertNull($intake->bon_a_payer_file_id);
        $this->assertSame(0, LibraryFile::count());
    }

    public function test_a_mixed_batch_only_recaps_the_insurance_document(): void
    {
        $batchId = (string) Str::uuid();
        $bordereauText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00777777 26/12/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            26/12/2026 Loisir 1 A-99-500007 ETA Henri 25,00 €
            TEXT;
        $bankText = "01/12/2026;100,00;SOME REF;Someone\n";

        $bordereauIntake = $this->makeIntake('bordereau.pdf', $batchId);
        $bankIntake = $this->makeIntake('bank.pdf', $batchId);

        $this->classify($bankIntake, $bankText, 'bank_statement');
        $this->classify($bordereauIntake, $bordereauText, 'insurance_invoice');

        $this->assertNotNull($bordereauIntake->bon_a_payer_file_id);
        $bankIntake->refresh();
        $this->assertNull($bankIntake->bon_a_payer_file_id); // not an insurance invoice — never shares the stamp
        $this->assertSame(2, LibraryFile::count()); // the bordereau filed + 1 "Bon à payer" recap — nothing for the bank statement
    }

    public function test_a_batch_awaiting_decision_is_visible_to_any_bureau_user_and_the_decision_endpoint_generates(): void
    {
        $batchId = (string) Str::uuid();
        $badText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00222221 23/12/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            23/12/2026 Loisir 1 A-99-500021 RHO Rita 25,00 €
            TEXT;
        $goodText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00222222 24/12/2026 1 33,50 €
            Date Formule N° licence Licencié(e) Cotisation
            24/12/2026 Loisir 1 Top A-99-500022 SIGMA Simon 33,50 €
            TEXT;

        $badIntake = $this->makeIntake('bad.pdf', $batchId);
        $goodIntake = $this->makeIntake('good.pdf', $batchId);

        $this->classify($badIntake, $badText);
        $this->classify($goodIntake, $goodText);

        $otherBureauUser = $this->createBureauUser();
        $this->actingAs($otherBureauUser)
            ->get(route('admin.document-intake.index'))
            ->assertOk()
            ->assertSee(__('A batch needs a decision'));

        $this->actingAs($otherBureauUser)
            ->post(route('admin.document-intake.batch-decision', $batchId), ['decision' => 'generate_partial'])
            ->assertRedirect();

        $goodIntake->refresh();
        $this->assertNotNull($goodIntake->bon_a_payer_file_id);
    }
}
