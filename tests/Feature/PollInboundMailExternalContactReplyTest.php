<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\PollInboundMail;
use App\Models\EmailLog;
use App\Models\ExternalContact;
use App\Models\ThemeSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use ReflectionMethod;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * A reply to a reusable external-contact proxy address (sas+...@...), minted
 * by PollInboundMail::forwardViaRule() — see the
 * external-contact-reply-routing plan. Covers the inbound relay branch and
 * its loop/auto-reply/rate-limit guards.
 */
class PollInboundMailExternalContactReplyTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
        ThemeSetting::set('mail_inbound_address', 'club@prod.clubcep.eu');
    }

    private function processMessage(string $from, string $to, string $subject, string $body, array $attachments = [], array $headers = []): void
    {
        $method = new ReflectionMethod(PollInboundMail::class, 'processMessage');
        $method->invoke(new PollInboundMail, $from, $to, $subject, $body, $attachments, $headers);
    }

    public function test_a_reply_to_a_known_proxy_address_is_relayed_to_the_real_email(): void
    {
        ThemeSetting::set('mail_contact_cc', 'clubcep@gmail.com');
        $contact = ExternalContact::create([
            'email' => 'real.person@external.test',
            'proxy_address' => 'sas+real.person-at-external.test@prod.clubcep.eu',
            'name' => 'Real Person',
        ]);

        $toReal = $this->createMock(Message::class);
        $toReal->expects($this->once())->method('to')->with('real.person@external.test')->willReturnSelf();
        $toReal->method('replyTo')->with('sas+real.person-at-external.test@prod.clubcep.eu', 'Real Person')->willReturnSelf();
        $toReal->method('subject')->willReturnSelf();

        $toCc = $this->createMock(Message::class);
        $toCc->expects($this->once())->method('to')->with('clubcep@gmail.com')->willReturnSelf();
        $toCc->method('replyTo')->willReturnSelf();
        $toCc->method('subject')->willReturnSelf();

        $calls = 0;
        Mail::shouldReceive('html')->twice()->withArgs(function ($html, $callback) use (&$calls, $toReal, $toCc): bool {
            $callback($calls++ === 0 ? $toReal : $toCc);

            return true;
        });

        $this->processMessage('bureau.member@clubcep.eu', $contact->proxy_address, 'Re: Hello', 'Thanks for reaching out');

        $this->assertSame(2, EmailLog::where('alias', $contact->proxy_address)->count());
        $this->assertSame('forwarded', EmailLog::where('to_email', 'real.person@external.test')->value('status'));
        $this->assertNotNull($contact->fresh()->last_forwarded_at);
    }

    public function test_a_reply_to_an_unknown_proxy_address_is_rejected(): void
    {
        Mail::shouldReceive('html')->never();

        $this->processMessage('someone@clubcep.eu', 'sas+nobody-at-nowhere.test@prod.clubcep.eu', 'Re: Hello', 'Body');

        $log = EmailLog::where('to_email', 'sas+nobody-at-nowhere.test@prod.clubcep.eu')->first();
        $this->assertNotNull($log);
        $this->assertSame('rejected', $log->status);
    }

    public function test_an_auto_reply_header_suppresses_forwarding(): void
    {
        $contact = ExternalContact::create([
            'email' => 'real.person@external.test',
            'proxy_address' => 'sas+real.person-at-external.test@prod.clubcep.eu',
        ]);

        Mail::shouldReceive('html')->never();

        $this->processMessage(
            'bureau.member@clubcep.eu',
            $contact->proxy_address,
            'Out of office',
            'I am away',
            [],
            ['auto-submitted' => 'auto-replied']
        );

        $log = EmailLog::where('alias', $contact->proxy_address)->first();
        $this->assertNotNull($log);
        $this->assertSame('auto_reply_suppressed', $log->status);
    }

    public function test_a_message_from_a_known_proxy_address_is_dropped_as_a_self_loop(): void
    {
        $contact = ExternalContact::create([
            'email' => 'real.person@external.test',
            'proxy_address' => 'sas+real.person-at-external.test@prod.clubcep.eu',
        ]);
        $otherContact = ExternalContact::create([
            'email' => 'other@external.test',
            'proxy_address' => 'sas+other-at-external.test@prod.clubcep.eu',
        ]);

        Mail::shouldReceive('html')->never();

        // "From" is itself a known proxy address — a two-system bounce loop.
        $this->processMessage($otherContact->proxy_address, $contact->proxy_address, 'Loop', 'Body');

        $log = EmailLog::where('alias', $contact->proxy_address)->first();
        $this->assertNotNull($log);
        $this->assertSame('rejected', $log->status);
    }

    public function test_more_than_five_forwards_in_ten_minutes_trips_the_rate_limit(): void
    {
        $contact = ExternalContact::create([
            'email' => 'real.person@external.test',
            'proxy_address' => 'sas+real.person-at-external.test@prod.clubcep.eu',
        ]);

        for ($i = 0; $i < 5; $i++) {
            EmailLog::create([
                'to_email' => $contact->email, 'from_email' => 'bureau.member@clubcep.eu', 'subject' => "Msg {$i}",
                'alias' => $contact->proxy_address, 'status' => 'forwarded', 'direction' => 'inbound',
            ]);
        }

        Mail::shouldReceive('html')->never();
        Mail::shouldReceive('raw')->once(); // bureau notification

        $this->processMessage('bureau.member@clubcep.eu', $contact->proxy_address, 'One more', 'Body');

        $log = EmailLog::where('alias', $contact->proxy_address)->where('status', 'rate_limited')->first();
        $this->assertNotNull($log);
    }

    public function test_bureau_is_notified_only_once_per_rate_limit_window(): void
    {
        $contact = ExternalContact::create([
            'email' => 'real.person@external.test',
            'proxy_address' => 'sas+real.person-at-external.test@prod.clubcep.eu',
        ]);

        for ($i = 0; $i < 5; $i++) {
            EmailLog::create([
                'to_email' => $contact->email, 'from_email' => 'bureau.member@clubcep.eu', 'subject' => "Msg {$i}",
                'alias' => $contact->proxy_address, 'status' => 'forwarded', 'direction' => 'inbound',
            ]);
        }
        EmailLog::create([
            'to_email' => $contact->proxy_address, 'from_email' => 'bureau.member@clubcep.eu', 'subject' => 'Already tripped',
            'alias' => $contact->proxy_address, 'status' => 'rate_limited', 'direction' => 'inbound',
        ]);

        Mail::shouldReceive('html')->never();
        Mail::shouldReceive('raw')->never();

        $this->processMessage('bureau.member@clubcep.eu', $contact->proxy_address, 'Another one', 'Body');
    }
}
