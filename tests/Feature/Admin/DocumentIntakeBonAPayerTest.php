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
use App\Services\InsuranceInvoiceImportService;
use App\Services\LedgerStatementImportService;
use App\Services\PdfTextExtractionService;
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
        $this->assertNull($badIntake->bon_a_payer_file_id); // batch not finalized yet — good one still processing

        $this->classify($goodIntake, $goodText);

        $this->assertNotNull($goodIntake->bon_a_payer_file_id);
        $badIntake->refresh();
        $this->assertSame($goodIntake->bon_a_payer_file_id, $badIntake->bon_a_payer_file_id);

        $file = LibraryFile::find($goodIntake->bon_a_payer_file_id);
        $this->assertStringContainsString('33,50', $file->description);
        $this->assertStringNotContainsString('25,00', $file->description); // the failed one's amount is never counted
    }

    public function test_retrying_a_previously_failed_sibling_regenerates_the_stale_recap(): void
    {
        // Confirmed live on production: a batch's recap is only ever built
        // once — every member gets stamped with its file id, even one
        // excluded for having failed, so the UI can always point back to
        // the batch's recap. That stale stamp must not block a fresh
        // regeneration once the failed sibling is retried and succeeds,
        // or its amount never makes it into the payment authorization.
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

        $staleFileId = $goodIntake->bon_a_payer_file_id;
        $this->assertNotNull($staleFileId);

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
        $this->assertNotSame($staleFileId, $badIntake->bon_a_payer_file_id);

        $goodIntake->refresh();
        $this->assertSame($badIntake->bon_a_payer_file_id, $goodIntake->bon_a_payer_file_id);

        $file = LibraryFile::find($badIntake->bon_a_payer_file_id);
        $this->assertStringContainsString('F00444444', $file->description);
        $this->assertStringContainsString('83,50', $file->description); // 50,00 + 33,50 — the retried sibling's amount is now counted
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
        $this->assertSame($bordereauIntake->bon_a_payer_file_id, $bankIntake->bon_a_payer_file_id);
        $this->assertSame(2, LibraryFile::count()); // the bordereau filed + 1 "Bon à payer" recap — nothing for the bank statement
    }
}
