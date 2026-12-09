<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\OcrMedicalCert;
use App\Models\Document;
use App\Models\Federation;
use App\Models\MedicalComplianceRule;
use App\Models\MemberDetail;
use App\Services\MedicalComplianceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Whatever creates a medical-cert Document without a known exam date (the
 * cep+medical email intake has no date field at all; a self-upload may
 * leave it blank) runs MedicalComplianceService::evaluateCertificate()
 * immediately, against today's date as a stand-in. FLASSA's rule is
 * calendar-sensitive (a September cutoff, plus an age band), so that
 * stand-in date can land the cert in a different bucket than its real
 * exam date — exactly the "FLASSA rejecting even though FFESSM is fine"
 * symptom this reproduces. Once OCR finds the real date, it must
 * re-evaluate so the federation breakdown bureau reviews reflects the
 * real exam date, not the stand-in.
 */
class OcrMedicalCertTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        Storage::fake('local');
    }

    public function test_detecting_the_real_exam_date_recomputes_a_wrong_provisional_federation_breakdown(): void
    {
        Carbon::setTestNow('2026-10-15');

        $flassa = Federation::create(['acronym' => 'FLASSA', 'full_name' => 'FLASSA', 'visibility' => 'active']);
        MedicalComplianceRule::create(['federation_id' => $flassa->id, 'age_bracket_low' => 18, 'age_bracket_high' => 45, 'validity_months' => 12, 'cert_type' => 'general']);

        $user = $this->createMemberUser();
        MemberDetail::where('user_id', $user->id)->update(['date_of_birth' => '1996-01-01']); // age 30

        $doc = Document::create([
            'user_id' => $user->id, 'category' => 'medical', 'is_current' => true,
            'file_path' => 'documents/'.$user->id.'/cert.pdf', 'original_filename' => 'cert.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => 10,
        ]);
        Storage::disk('local')->put($doc->file_path, 'fake pdf bytes');

        // Simulates the premature evaluation the intake path runs at
        // upload time, before any real date is known — issue date falls
        // back to "now" (15 Oct, after the 1 Sept cutoff), landing a
        // mid-band member in the "after cutoff" bucket: year+2.
        app(MedicalComplianceService::class)->evaluateCertificate($doc);
        $this->assertSame('2028-12-31', $doc->refresh()->expiry_date->toDateString());

        $job = new class($doc->id) extends OcrMedicalCert
        {
            protected function extractText(string $path, ?string $mime): ?string
            {
                return 'Certificat medical etabli le 10/03/2026, apte a la plongee.';
            }
        };
        $job->handle();

        $doc->refresh();
        // The real exam date (10 March) is before the cutoff, so a mid-band
        // member lands in the "before cutoff" bucket instead: year+1 — a
        // different outcome than the provisional guess above, proving the
        // federation rule is now applied against the real date.
        $this->assertSame('2026-03-10', $doc->date_established->toDateString());
        $this->assertSame('2027-12-31', $doc->expiry_date->toDateString());
        $this->assertStringContainsString('FLASSA: 31/12/2027', $doc->compliance_notes);
    }

    public function test_a_failed_ocr_leaves_the_provisional_evaluation_alone(): void
    {
        $user = $this->createMemberUser();
        $doc = Document::create([
            'user_id' => $user->id, 'category' => 'medical', 'is_current' => true,
            'file_path' => 'documents/'.$user->id.'/cert.pdf', 'original_filename' => 'cert.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => 10,
        ]);
        Storage::disk('local')->put($doc->file_path, 'fake pdf bytes');

        $job = new class($doc->id) extends OcrMedicalCert
        {
            protected function extractText(string $path, ?string $mime): ?string
            {
                return 'No date in this text at all.';
            }
        };
        $job->handle();

        $this->assertNull($doc->refresh()->date_established);
    }
}
