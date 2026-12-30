<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Jobs\ClassifyDocumentIntake;
use App\Models\BankTransaction;
use App\Models\DocumentIntake;
use App\Models\Federation;
use App\Models\MemberDetail;
use App\Models\MemberLicence;
use App\Models\MembershipFeeComponent;
use App\Models\PaymentExpected;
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
 * Fabricated text, not the real sample bordereaux (the repo is public —
 * never commit real member names/licence numbers), but matching the exact
 * `pdftotext -layout` row shape confirmed on staging: one header line
 * (bordereau number/date/count/total), then one `Date Formule N°licence
 * Licencié(e) Cotisation` line per member, with page-footer noise lines
 * mixed in (as a real multi-page bordereau has between pages).
 */
class DocumentIntakeInsuranceInvoiceTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private Federation $ffessm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->ffessm = Federation::create(['acronym' => 'FFESSM', 'full_name' => 'FFESSM', 'visibility' => 'active']);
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

    private function classify(DocumentIntake $intake, string $text): void
    {
        (new ClassifyDocumentIntake($intake->id, 'insurance_invoice'))->handle(
            $this->fakeExtractor($text),
            app(DocumentClassifierService::class),
            app(BankReconciliationService::class),
            app(LedgerStatementImportService::class),
            app(InsuranceInvoiceImportService::class),
            app(FfessmInvoiceImportService::class),
        );
        $intake->refresh();
    }

    private function makeIntake(): DocumentIntake
    {
        Storage::fake('local');
        Storage::disk('local')->put('document-intake/uploads/bordereau.pdf', '%PDF fake content');

        return DocumentIntake::create(['original_filename' => 'bordereau.pdf', 'file_path' => 'document-intake/uploads/bordereau.pdf', 'status' => 'processing']);
    }

    public function test_classifier_recognises_a_bordereau_over_bank_and_licence_wording(): void
    {
        $text = <<<'TEXT'
            ASSURANCE INDIVIDUELLE ACCIDENT ET ASSISTANCE
            BORDEREAU D'ADHESIONS VALANT FACTURE
            N° FFESSM : 06970240
            IBAN FR76 3000 4024 2700 0101 2722 025
            BIC BNPAFRPPMPL
            Date Formule N° licence Licencié(e) Cotisation
            25/11/2026 Loisir 1 A-99-100001 DUPONT Jean 25,00 €
            TEXT;

        $result = app(DocumentClassifierService::class)->classify($text);

        $this->assertSame('insurance_invoice', $result['type']);
    }

    public function test_matched_rows_reconcile_payment_registration_four_ways(): void
    {
        // Jean Dupont: paid, bank-reconciled, already registered — steady state, no alert.
        $jean = User::factory()->create();
        MemberDetail::create(['user_id' => $jean->id, 'first_name' => 'Jean', 'last_name' => 'Dupont']);
        MemberLicence::create(['user_id' => $jean->id, 'federation_id' => $this->ffessm->id, 'licence_number' => 'A-99-100001']);
        $loisir1 = MembershipFeeComponent::create(['name' => 'Loisir 1', 'slug' => 'ass_loisir1', 'kind' => MembershipFeeComponent::KIND_ASSURANCE, 'is_optional' => true, 'amount' => 25]);
        $jeanTx = BankTransaction::create(['transaction_date' => '2026-11-20', 'amount' => 25, 'status' => 'matched']);
        PaymentExpected::create(['user_id' => $jean->id, 'type' => 'membership', 'season_year' => '2027', 'amount_due' => 25, 'status' => 'paid', 'components' => [$loisir1->slug => true], 'insurance_registered_at' => now()->subDay(), 'bank_transaction_id' => $jeanTx->id]);

        // Claire Martin: paid, bank-reconciled, but not yet registered — caught up + warned.
        $claire = User::factory()->create();
        MemberDetail::create(['user_id' => $claire->id, 'first_name' => 'Claire', 'last_name' => 'Martin']);
        MemberLicence::create(['user_id' => $claire->id, 'federation_id' => $this->ffessm->id, 'licence_number' => 'A-99-100002']);
        $loisir2top = MembershipFeeComponent::create(['name' => 'Loisir 2 Top', 'slug' => 'ass_loisir2top', 'kind' => MembershipFeeComponent::KIND_ASSURANCE, 'is_optional' => true, 'amount' => 59.50]);
        $claireTx = BankTransaction::create(['transaction_date' => '2026-11-20', 'amount' => 59.50, 'status' => 'matched']);
        PaymentExpected::create(['user_id' => $claire->id, 'type' => 'membership', 'season_year' => '2027', 'amount_due' => 59.50, 'status' => 'paid', 'components' => [$loisir2top->slug => true], 'insurance_registered_at' => null, 'bank_transaction_id' => $claireTx->id]);

        // Sophie Bernard: already registered, but "paid" was only ever a manual
        // assertion — never matched to a real bank transaction.
        $sophie = User::factory()->create();
        MemberDetail::create(['user_id' => $sophie->id, 'first_name' => 'Sophie', 'last_name' => 'Bernard']);
        MemberLicence::create(['user_id' => $sophie->id, 'federation_id' => $this->ffessm->id, 'licence_number' => 'A-99-100004']);
        PaymentExpected::create(['user_id' => $sophie->id, 'type' => 'membership', 'season_year' => '2027', 'amount_due' => 25, 'status' => 'paid', 'components' => [$loisir1->slug => true], 'insurance_registered_at' => now()->subDay(), 'bank_transaction_id' => null]);

        // Paul Lambert: no qualifying payment at all — still updated, loudest flag.
        $paul = User::factory()->create();
        MemberDetail::create(['user_id' => $paul->id, 'first_name' => 'Paul', 'last_name' => 'Lambert']);
        MemberLicence::create(['user_id' => $paul->id, 'federation_id' => $this->ffessm->id, 'licence_number' => 'A-99-100003']);

        $text = <<<'TEXT'
            ASSURANCE INDIVIDUELLE ACCIDENT ET ASSISTANCE
            BORDEREAU D'ADHESIONS VALANT FACTURE
            N° FFESSM : 06970240
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00999999 25/11/2026 4 143,00 €
            Date Formule N° licence Licencié(e) Cotisation
            25/11/2026 Loisir 1 A-99-100001 DUPONT Jean 25,00 €
            LAFONT ASSURANCES S.A.S. - 2, rue Jean Lantier – 75001 PARIS
            25/11/2026 Loisir 2 Top A-99-100002 MARTIN Claire 59,50 €
            25/11/2026 Loisir 1 Top A-99-100003 LAMBERT Paul 33,50 €
            25/11/2026 Loisir 1 A-99-100004 BERNARD Sophie 25,00 €
            TEXT;

        $intake = $this->makeIntake();
        $this->classify($intake, $text);

        $this->assertSame('needs_review', $intake->status); // no_payment_found forces this
        $this->assertSame(4, $intake->import_result['updated']);
        $this->assertSame([], $intake->import_result['unmatched']);
        $this->assertSame(['MARTIN Claire'], $intake->import_result['caught_up_registrations']);
        $this->assertSame(['BERNARD Sophie'], $intake->import_result['unreconciled_payments']);
        $this->assertSame(['LAMBERT Paul'], $intake->import_result['no_payment_found']);

        $jeanLicence = $jean->licences()->sole();
        $this->assertSame('Loisir 1', $jeanLicence->insurance_type);
        $this->assertSame('25/11/2026', $jeanLicence->registration_date->format('d/m/Y'));

        $clairePayment = PaymentExpected::where('user_id', $claire->id)->sole();
        $this->assertNotNull($clairePayment->insurance_registered_at);

        $paulLicence = $paul->licences()->sole();
        $this->assertSame('Loisir 1 Top', $paulLicence->insurance_type);
    }

    public function test_unmatched_licence_and_name_land_in_needs_review(): void
    {
        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00999998 25/11/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            25/11/2026 Loisir 1 A-00-999999 NOBODY HERE 25,00 €
            TEXT;

        $intake = $this->makeIntake();
        $this->classify($intake, $text);

        $this->assertSame('needs_review', $intake->status);
        $this->assertSame(['NOBODY HERE'], $intake->import_result['unmatched']);
        $this->assertSame(0, $intake->import_result['updated']);
        $this->assertNotNull($intake->error);
    }

    public function test_an_older_dated_row_is_skipped_and_reported_without_overwriting(): void
    {
        $user = User::factory()->create();
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Marc', 'last_name' => 'Petit']);
        MemberLicence::create([
            'user_id' => $user->id, 'federation_id' => $this->ffessm->id, 'licence_number' => 'A-99-200001',
            'insurance_type' => 'Loisir 2 Top', 'registration_date' => '2026-12-01',
        ]);

        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00999997 15/11/2026 1 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            15/11/2026 Loisir 1 A-99-200001 PETIT Marc 25,00 €
            TEXT;

        $intake = $this->makeIntake();
        $this->classify($intake, $text);

        $this->assertSame(['PETIT Marc'], $intake->import_result['skipped_older']);
        $this->assertSame(0, $intake->import_result['updated']);
        $licence = $user->licences()->sole();
        $this->assertSame('Loisir 2 Top', $licence->insurance_type);
        $this->assertSame('01/12/2026', $licence->registration_date->format('d/m/Y'));
    }

    public function test_a_bordereau_with_no_readable_header_fails_cleanly_without_applying_anything(): void
    {
        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            This line does not match the header pattern at all.
            Date Formule N° licence Licencié(e) Cotisation
            25/11/2026 Loisir 1 A-99-500099 UNTEL Jean 25,00 €
            TEXT;

        $intake = $this->makeIntake();
        $this->classify($intake, $text);

        $this->assertSame('failed', $intake->status);
        $this->assertNotNull($intake->error);
    }

    public function test_registration_date_more_than_a_week_from_the_bordereau_date_is_flagged(): void
    {
        $far = User::factory()->create();
        MemberDetail::create(['user_id' => $far->id, 'first_name' => 'Marc', 'last_name' => 'Petit']);
        MemberLicence::create(['user_id' => $far->id, 'federation_id' => $this->ffessm->id, 'licence_number' => 'A-99-600001']);
        $loisir1 = MembershipFeeComponent::create(['name' => 'Loisir 1', 'slug' => 'ass_loisir1', 'kind' => MembershipFeeComponent::KIND_ASSURANCE, 'is_optional' => true, 'amount' => 25]);
        $farTx = BankTransaction::create(['transaction_date' => '2026-10-01', 'amount' => 25, 'status' => 'matched']);
        PaymentExpected::create(['user_id' => $far->id, 'type' => 'membership', 'season_year' => '2027', 'amount_due' => 25, 'status' => 'paid', 'components' => [$loisir1->slug => true], 'insurance_registered_at' => '2026-11-01', 'bank_transaction_id' => $farTx->id]);

        $close = User::factory()->create();
        MemberDetail::create(['user_id' => $close->id, 'first_name' => 'Alice', 'last_name' => 'Roux']);
        MemberLicence::create(['user_id' => $close->id, 'federation_id' => $this->ffessm->id, 'licence_number' => 'A-99-600002']);
        $loisir2 = MembershipFeeComponent::create(['name' => 'Loisir 2', 'slug' => 'ass_loisir2', 'kind' => MembershipFeeComponent::KIND_ASSURANCE, 'is_optional' => true, 'amount' => 30]);
        $closeTx = BankTransaction::create(['transaction_date' => '2026-11-20', 'amount' => 30, 'status' => 'matched']);
        PaymentExpected::create(['user_id' => $close->id, 'type' => 'membership', 'season_year' => '2027', 'amount_due' => 30, 'status' => 'paid', 'components' => [$loisir2->slug => true], 'insurance_registered_at' => '2026-11-20', 'bank_transaction_id' => $closeTx->id]);

        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00999995 25/11/2026 2 55,00 €
            Date Formule N° licence Licencié(e) Cotisation
            25/11/2026 Loisir 1 A-99-600001 PETIT Marc 25,00 €
            25/11/2026 Loisir 2 A-99-600002 ROUX Alice 30,00 €
            TEXT;

        $intake = $this->makeIntake();
        $this->classify($intake, $text);

        $mismatches = $intake->import_result['registration_date_mismatches'];
        $this->assertCount(1, $mismatches);
        $this->assertSame('PETIT Marc', $mismatches[0]['name']);
        $this->assertSame(24, $mismatches[0]['days']);
    }

    public function test_a_declared_count_mismatch_fails_cleanly_without_applying_anything(): void
    {
        $text = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00999996 25/11/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            25/11/2026 Loisir 1 A-99-300001 ROUX Alice 25,00 €
            TEXT;

        $intake = $this->makeIntake();
        $this->classify($intake, $text);

        $this->assertSame('failed', $intake->status);
        $this->assertNotNull($intake->error);
    }

    public function test_a_row_split_across_a_pdftotext_page_break_still_parses(): void
    {
        // On a real multi-page bordereau, pdftotext -layout glues a raw form
        // feed (\f) to the start of whatever row falls right after a page
        // break, with no repeated header on the next page — found live on a
        // 21-row bordereau that only parsed 20 rows. [ \t]* alone didn't
        // absorb that \f, silently dropping exactly one row.
        $text = <<<TEXT
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00999994 25/11/2026 2 50,00 €
            Date Formule N° licence Licencié(e) Cotisation
            25/11/2026 Loisir 1 A-99-500001 ROUX Alice 25,00 €
            LAFONT ASSURANCES S.A.S. - 2, rue Jean Lantier – 75001 PARIS
            \f25/11/2026 Loisir 1 A-99-500002 ROUX Bernard 25,00 €
            TEXT;

        $intake = $this->makeIntake();
        $this->classify($intake, $text);

        $this->assertNotSame('failed', $intake->status);
        $this->assertCount(2, $intake->import_result['row_details']);
    }

    public function test_upload_rejects_a_non_pdf_file(): void
    {
        Bus::fake();

        $this->actingAs($this->createBureauUser())
            ->post(route('admin.document-intake.store'), [
                'intake_type' => 'insurance_invoice',
                'files' => [UploadedFile::fake()->create('bordereau.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')],
            ])
            ->assertSessionHasErrors('files.0');
    }
}
