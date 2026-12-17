<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\VerifyBrevoDelivery;
use App\Models\EmailLog;
use App\Models\MailSendStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Brevo's POST /v3/smtp/email accepts a send and only validates/rejects it
 * (e.g. unverified sender domain) asynchronously — a rejection the
 * synchronous response never surfaces. This job re-checks Brevo's own
 * events API a couple of minutes later, corrects EmailLog if the send
 * actually failed, and retries it on a different provider.
 */
class VerifyBrevoDeliveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.brevo.key' => 'test-brevo-key']);
        // Deterministic provider pick in the resend tests below: no Resend
        // keys configured, so with Brevo excluded, mailjet is the only
        // provider nextProvider() can choose.
        config(['services.resend.key' => null, 'services.resend.key_secondary' => null]);
    }

    public function test_marks_email_log_failed_when_brevo_rejected_the_send(): void
    {
        $log = EmailLog::create([
            'to_email' => 'member@example.com', 'subject' => 'Test', 'from_email' => 'club@clubcep.eu',
            'status' => 'forwarded',
            'provider' => 'brevo',
            'provider_message_id' => 'msg-123',
        ]);

        Http::fake(['api.brevo.com/*' => Http::response([
            'events' => [
                ['event' => 'requests', 'messageId' => 'msg-123'],
                ['event' => 'error', 'messageId' => 'msg-123', 'reason' => 'Sending has been rejected because the sender you used club@clubcep.eu is not valid. Validate your sender or authenticate your domain'],
            ],
        ], 200)]);

        (new VerifyBrevoDelivery('msg-123'))->handle();

        $log->refresh();
        $this->assertSame('failed', $log->status);
        $this->assertStringContainsString('not valid', $log->error);

        Http::assertSent(fn ($request) => $request['messageId'] === 'msg-123');
    }

    public function test_leaves_email_log_untouched_when_brevo_reports_no_error(): void
    {
        $log = EmailLog::create([
            'to_email' => 'member@example.com', 'subject' => 'Test', 'from_email' => 'club@clubcep.eu',
            'status' => 'forwarded',
            'provider' => 'brevo',
            'provider_message_id' => 'msg-456',
        ]);

        Http::fake(['api.brevo.com/*' => Http::response([
            'events' => [
                ['event' => 'requests', 'messageId' => 'msg-456'],
                ['event' => 'delivered', 'messageId' => 'msg-456'],
            ],
        ], 200)]);

        (new VerifyBrevoDelivery('msg-456'))->handle();

        $log->refresh();
        $this->assertSame('forwarded', $log->status);
        $this->assertNull($log->error);
    }

    public function test_does_nothing_without_a_configured_brevo_key(): void
    {
        config(['services.brevo.key' => null]);
        Http::fake();

        (new VerifyBrevoDelivery('msg-789'))->handle();

        Http::assertNothingSent();
    }

    public function test_retries_the_send_on_a_different_provider_when_brevo_rejected_it(): void
    {
        $original = EmailLog::create([
            'to_email' => 'member@example.com', 'subject' => 'Test', 'from_email' => 'club@clubcep.eu',
            'status' => 'forwarded', 'provider' => 'brevo', 'provider_message_id' => 'msg-321',
            'batch_id' => 'batch-abc',
        ]);

        Http::fake(['api.brevo.com/*' => Http::response([
            'events' => [
                ['event' => 'error', 'messageId' => 'msg-321', 'reason' => 'Sending has been rejected because the sender you used club@clubcep.eu is not valid. Validate your sender or authenticate your domain'],
            ],
        ], 200)]);

        (new VerifyBrevoDelivery(
            messageId: 'msg-321',
            to: [['address' => 'member@example.com', 'name' => null]],
            from: ['address' => 'club@clubcep.eu', 'name' => 'Club CEP'],
            replyTo: null,
            subject: 'Test subject',
            html: '<p>Hello</p>'
        ))->handle();

        $original->refresh();
        $this->assertSame('failed', $original->status);

        $retry = EmailLog::where('batch_id', 'batch-abc')->where('id', '!=', $original->id)->first();
        $this->assertNotNull($retry, 'expected a second EmailLog row recording the retry attempt');
        $this->assertNotSame('brevo', $retry->provider);
        $this->assertStringContainsString('member@example.com', $retry->to_email);
    }

    /**
     * Mailjet (local Postfix relay, no API key) is always the rotation's
     * floor fallback regardless of its daily count — see nextProvider()'s
     * own comment — so a real resend() call always finds a provider in
     * practice. nextProvider()'s own exclude-mailjet-too behavior is
     * covered directly in MailBalancerHistoryTest.
     */
    public function test_still_retries_via_mailjet_when_it_looks_exhausted(): void
    {
        MailSendStat::create(['date' => today(), 'provider' => 'mailjet', 'count' => 200]);

        $original = EmailLog::create([
            'to_email' => 'member@example.com', 'subject' => 'Test', 'from_email' => 'club@clubcep.eu',
            'status' => 'forwarded', 'provider' => 'brevo', 'provider_message_id' => 'msg-654',
            'batch_id' => 'batch-xyz',
        ]);

        Http::fake(['api.brevo.com/*' => Http::response([
            'events' => [['event' => 'error', 'messageId' => 'msg-654', 'reason' => 'rejected']],
        ], 200)]);

        (new VerifyBrevoDelivery(
            messageId: 'msg-654',
            to: [['address' => 'member@example.com', 'name' => null]],
            from: ['address' => 'club@clubcep.eu', 'name' => null],
            replyTo: null,
            subject: 'Test subject',
            html: '<p>Hello</p>'
        ))->handle();

        $original->refresh();
        $this->assertSame('failed', $original->status);
        $this->assertNotNull(EmailLog::where('batch_id', 'batch-xyz')->where('id', '!=', $original->id)->first());
    }
}
