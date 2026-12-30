<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Jobs\ClassifyDocumentIntake;
use App\Models\DocumentIntake;
use App\Models\Federation;
use App\Models\LibraryFile;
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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * A bordereau already successfully imported before (same bordereau_number)
 * must not be reprocessed — same convention the DocumentIntakeBonAPayerTest
 * batch tests use for fabricated bordereau text.
 */
class DocumentIntakeDuplicateTest extends TestCase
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

    private function makeIntake(string $filename, ?string $batchId = null): DocumentIntake
    {
        Storage::disk('local')->put('document-intake/uploads/'.$filename, '%PDF fake content');

        return DocumentIntake::create([
            'original_filename' => $filename, 'file_path' => 'document-intake/uploads/'.$filename,
            'status' => 'processing', 'batch_id' => $batchId ?? (string) Str::uuid(), 'uploaded_by' => $this->uploader->id,
        ]);
    }

    private function bordereauText(string $number, string $date, string $licence, string $name, string $amount): string
    {
        return <<<TEXT
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            {$number} {$date} 1 {$amount} €
            Date Formule N° licence Licencié(e) Cotisation
            {$date} Loisir 1 {$licence} {$name} {$amount} €
            TEXT;
    }

    public function test_reuploading_an_already_imported_bordereau_is_marked_duplicate_and_changes_nothing(): void
    {
        $text = $this->bordereauText('F00123456', '20/12/2026', 'A-99-700001', 'UNE Personne', '25,00');

        $first = $this->makeIntake('first.pdf');
        $this->classify($first, $text);
        $this->assertNotSame('duplicate', $first->status);

        $second = $this->makeIntake('second.pdf');
        $this->classify($second, $text);

        $this->assertSame('duplicate', $second->status);
        $this->assertSame('F00123456', $second->bordereau_number);
        $this->assertNull($second->import_result);
        $this->assertNull($second->library_file_id);
    }

    public function test_a_failed_intake_never_blocks_a_retry_with_the_same_bordereau_number(): void
    {
        $ffessm = Federation::sole();
        $user = User::factory()->create();
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Deux', 'last_name' => 'Personne']);
        MemberLicence::create(['user_id' => $user->id, 'federation_id' => $ffessm->id, 'licence_number' => 'A-99-700002']);

        // Declares 2 rows but only has 1 — integrity check fails first time.
        $badText = <<<'TEXT'
            BORDEREAU D'ADHESIONS VALANT FACTURE
            Numéro du bordereau Date de création Nombre d’adhésions Montant à payer
            F00223344 20/12/2026 2 25,00 €
            Date Formule N° licence Licencié(e) Cotisation
            20/12/2026 Loisir 1 A-99-700002 DEUX Personne 25,00 €
            TEXT;
        $goodText = $this->bordereauText('F00223344', '20/12/2026', 'A-99-700002', 'DEUX Personne', '25,00');

        $intake = $this->makeIntake('bad-then-retried.pdf');
        $this->classify($intake, $badText);
        $this->assertSame('failed', $intake->status);

        // Retry, same bordereau number, now parseable. No matching payment
        // exists for this fixture member, so it lands in needs_review, not
        // routed — the point here is only that it is NOT treated as a
        // duplicate of its own earlier failed attempt.
        $intake->update(['status' => 'processing', 'error' => null]);
        $this->classify($intake, $goodText);

        $this->assertNotSame('duplicate', $intake->status);
        $this->assertSame(1, $intake->import_result['updated']);
    }

    public function test_two_copies_of_the_same_bordereau_uploaded_in_one_batch_count_once(): void
    {
        $batchId = (string) Str::uuid();
        $text = $this->bordereauText('F00334455', '20/12/2026', 'A-99-700003', 'TROIS Personne', '25,00');

        $first = $this->makeIntake('copy-a.pdf', $batchId);
        $second = $this->makeIntake('copy-b.pdf', $batchId);

        $this->classify($first, $text);
        $this->classify($second, $text);

        $statuses = collect([$first, $second])->map(fn (DocumentIntake $i) => $i->fresh()->status)->sort()->values();
        $this->assertSame('duplicate', $statuses[0]);
        $this->assertNotSame('duplicate', $statuses[1]);
    }

    public function test_a_duplicate_is_excluded_from_the_bon_a_payer_recap_silently(): void
    {
        $batchOne = (string) Str::uuid();
        $text = $this->bordereauText('F00445566', '20/12/2026', 'A-99-700004', 'QUATRE Personne', '25,00');
        $first = $this->makeIntake('original.pdf', $batchOne);
        $this->classify($first, $text);

        $batchTwo = (string) Str::uuid();
        $otherText = $this->bordereauText('F00556677', '21/12/2026', 'A-99-700005', 'CINQ Personne', '30,00');
        $duplicate = $this->makeIntake('duplicate.pdf', $batchTwo);
        $other = $this->makeIntake('other.pdf', $batchTwo);

        $this->classify($duplicate, $text); // same number as $first, reused across a different batch
        $this->classify($other, $otherText);

        $this->assertSame('duplicate', $duplicate->fresh()->status);
        $this->assertNotNull($other->fresh()->bon_a_payer_file_id);

        $recap = LibraryFile::where('id', $other->fresh()->bon_a_payer_file_id)->sole();
        $this->assertStringContainsString('30,00', $recap->description);
        $this->assertStringNotContainsString('25,00', $recap->description);
    }
}
