<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\PollInboundMail;
use App\Models\Document;
use App\Models\EmailLog;
use App\Models\MemberDetail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * cep+medical@... is a dedicated intake address: a PDF/image attachment from
 * a sender whose address matches a club member becomes a pending-review
 * medical Document, exactly as if they'd self-uploaded it from their
 * profile — never forwarded like a regular alias.
 */
class PollInboundMailMedicalIntakeTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    private string $maildir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        $this->maildir = sys_get_temp_dir().'/pollinboundmail-medical-'.Str::random(8);
        mkdir($this->maildir.'/new', 0755, true);
        mkdir($this->maildir.'/cur', 0755, true);
        config([
            'services.inbound_mail.enabled' => true,
            'services.inbound_mail.mode' => 'maildir',
            'services.inbound_mail.maildir' => $this->maildir,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['new', 'cur'] as $dir) {
            foreach (glob("{$this->maildir}/{$dir}/*") ?: [] as $f) {
                unlink($f);
            }
            @rmdir("{$this->maildir}/{$dir}");
        }
        @rmdir($this->maildir);
        parent::tearDown();
    }

    private function writeMedicalMessage(string $from, string $pdfBytes = '%PDF-1.4 fake cert bytes'): void
    {
        $boundary = 'bnd12345';
        $raw = "Return-Path: <{$from}>\r\n"
            ."From: {$from}\r\n"
            ."To: cep+medical@clubcep.eu\r\n"
            ."Subject: Certificat medical\r\n"
            ."Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n"
            ."\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: text/plain\r\n"
            ."\r\n"
            ."Voici mon certificat.\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: application/pdf\r\n"
            ."Content-Disposition: attachment; filename=\"cert.pdf\"\r\n"
            ."Content-Transfer-Encoding: base64\r\n"
            ."\r\n"
            .base64_encode($pdfBytes)."\r\n"
            ."--{$boundary}--\r\n";

        file_put_contents($this->maildir.'/new/'.Str::random(16), $raw);
    }

    public function test_attachment_from_a_matching_member_creates_a_pending_medical_document(): void
    {
        $user = User::factory()->create(['primary_email' => 'diver@example.test']);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Marie', 'last_name' => 'Dupont']);
        $user->assignRole('member');

        $this->writeMedicalMessage('diver@example.test');

        Mail::fake();
        (new PollInboundMail)->handle();

        $doc = Document::where('user_id', $user->id)->where('category', 'medical')->first();
        $this->assertNotNull($doc, 'Expected a medical Document to be created for the matched member.');
        $this->assertSame('cert.pdf', $doc->original_filename);
        $this->assertTrue($doc->is_current);
        $this->assertNull($doc->verified_at, 'A freshly intaken cert must still be pending review, not pre-approved.');
        $this->assertNull($doc->rejected_at);
        $this->assertTrue(Storage::disk('local')->exists($doc->file_path));
    }

    public function test_sender_address_not_matching_any_member_creates_no_document_and_notifies_bureau(): void
    {
        $bureau = User::factory()->create(['primary_email' => 'bureau@example.test']);
        $bureau->assignRole('bureau_master');

        $this->writeMedicalMessage('stranger@example.test');

        Mail::fake();
        (new PollInboundMail)->handle();

        $this->assertSame(0, Document::where('category', 'medical')->count());
        $this->assertTrue(EmailLog::where('from_email', 'stranger@example.test')->where('status', 'rejected')->exists());
    }

    public function test_medical_intake_address_never_forwards_like_a_regular_alias(): void
    {
        $user = User::factory()->create(['primary_email' => 'diver@example.test']);
        MemberDetail::create(['user_id' => $user->id, 'first_name' => 'Marie', 'last_name' => 'Dupont']);
        $user->assignRole('member');

        $this->writeMedicalMessage('diver@example.test');

        Mail::fake();
        (new PollInboundMail)->handle();

        $this->assertFalse(
            EmailLog::where('status', 'forwarded')->exists(),
            'Medical intake must not go through the regular alias-forwarding path.'
        );
    }
}
