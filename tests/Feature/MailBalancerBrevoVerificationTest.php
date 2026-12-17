<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\VerifyBrevoDelivery;
use App\Services\MailBalancer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * Brevo's API accepts a send and can reject it asynchronously, invisible to
 * the synchronous response (see incident of 2026-12-16). The AppServiceProvider
 * MessageSent listener is what schedules the delayed re-check — this
 * confirms it only does so for sends that actually went via Brevo, and
 * makes the messageId available via MailBalancer::lastMessageId() the same
 * way lastProvider() already works.
 */
#[Group('p1')]
class MailBalancerBrevoVerificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.brevo.key' => 'test-brevo-key']);
    }

    public function test_schedules_a_delivery_check_after_a_brevo_send(): void
    {
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'abc123'], 201)]);
        Queue::fake();
        config(['mail.default' => 'brevo']);

        Mail::html('<p>Hello</p>', fn ($m) => $m->to('member@example.com')->from('club@clubcep.eu')->subject('Test'));

        $this->assertSame('brevo', MailBalancer::lastProvider());
        $this->assertSame('abc123', MailBalancer::lastMessageId());

        Queue::assertPushed(VerifyBrevoDelivery::class, function (VerifyBrevoDelivery $job) {
            return $job->messageId === 'abc123'
                && $job->to[0]['address'] === 'member@example.com'
                && $job->from['address'] === 'club@clubcep.eu'
                && $job->subject === 'Test'
                && str_contains($job->html, 'Hello');
        });
    }

    public function test_does_not_schedule_a_check_for_a_non_brevo_send(): void
    {
        Queue::fake();
        config(['mail.default' => 'log']);

        Mail::html('<p>Hello</p>', fn ($m) => $m->to('member@example.com')->from('club@clubcep.eu')->subject('Test'));

        $this->assertNull(MailBalancer::lastMessageId());
        Queue::assertNotPushed(VerifyBrevoDelivery::class);
    }
}
