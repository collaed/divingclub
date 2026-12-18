<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\PollInboundMail;
use App\Models\EmailLog;
use App\Models\ExternalContact;
use App\Models\MailForwardingRule;
use App\Models\ThemeSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use ReflectionMethod;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

class InboundMailContactRedirectTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    private function processMessage(string $from, string $to, string $subject, string $body, array $attachments = []): void
    {
        $method = new ReflectionMethod(PollInboundMail::class, 'processMessage');
        $method->invoke(new PollInboundMail, $from, $to, $subject, $body, $attachments);
    }

    public function test_mail_to_an_address_with_a_forwarding_rule_is_forwarded_unconditionally(): void
    {
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'club@gmail.example']);

        $message = $this->createMock(Message::class);
        $message->expects($this->once())->method('to')->with('club@gmail.example')->willReturnSelf();
        // Reply-To is rewritten to a reusable external-contact proxy, not
        // the sender's raw address — From stays the club default (untouched
        // by this path) so a reply routes back through our own domain. See
        // the external-contact-reply-routing plan.
        $message->expects($this->once())->method('replyTo')->with('sas+random.stranger-at-external.test@example.com', null)->willReturnSelf();
        $message->expects($this->once())->method('subject')->with('Question about joining')->willReturnSelf();

        Mail::shouldReceive('html')
            ->once()
            ->withArgs(function ($html, $callback) use ($message): bool {
                $callback($message);

                return true;
            });

        // Not a club member — would be rejected by the normal alias path.
        $this->processMessage('random.stranger@external.test', 'info@example.com', 'Question about joining', 'Hi, how do I join?');

        // One row per actual recipient (not the original alias address) so
        // which relay each send used is traceable per address.
        $log = EmailLog::where('to_email', 'club@gmail.example')->first();
        $this->assertNotNull($log);
        $this->assertSame('forwarded', $log->status);
        $this->assertSame('inbound', $log->direction);
        $this->assertTrue((bool) $log->authorized);
        // So a rule's traffic can be traced back to which inbound address
        // triggered it — see MailForwardingRule::lastForwardedAt().
        $this->assertSame('info@example.com', $log->alias);
        // The real sender stays in the audit trail — only the Reply-To
        // header on the wire changes.
        $this->assertSame('random.stranger@external.test', $log->from_email);

        $contact = ExternalContact::where('email', 'random.stranger@external.test')->first();
        $this->assertNotNull($contact);
        $this->assertSame('sas+random.stranger-at-external.test@example.com', $contact->proxy_address);
        $this->assertNotNull($contact->last_forwarded_at);
    }

    public function test_a_sender_with_a_permanent_personal_alias_gets_that_address_as_reply_to_instead_of_a_new_proxy(): void
    {
        $member = User::factory()->create(['primary_email' => 'member.own.address@gmail.example']);
        MailForwardingRule::create([
            'user_id' => $member->id,
            'from_address' => 'sas.member@prod.clubcep.eu',
            'to_addresses' => 'member.own.address@gmail.example,clubcep@gmail.com',
            'label' => 'Member Name',
        ]);
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'club@gmail.example']);

        $message = $this->createMock(Message::class);
        $message->expects($this->once())->method('replyTo')->with('sas.member@prod.clubcep.eu', 'Member Name')->willReturnSelf();
        $message->method('to')->willReturnSelf();
        $message->method('subject')->willReturnSelf();

        Mail::shouldReceive('html')
            ->once()
            ->withArgs(function ($html, $callback) use ($message): bool {
                $callback($message);

                return true;
            });

        $this->processMessage('member.own.address@gmail.example', 'info@example.com', 'Hi', 'Hello there');

        $this->assertSame(0, ExternalContact::count());
    }

    public function test_a_permanent_alias_on_both_domains_prefers_the_inbound_pipelines_own_domain(): void
    {
        ThemeSetting::set('mail_inbound_address', 'club@prod.clubcep.eu');

        $member = User::factory()->create(['primary_email' => 'member.own.address@gmail.example']);
        MailForwardingRule::create([
            'user_id' => $member->id,
            'from_address' => 'sas.member@clubcep.eu',
            'to_addresses' => 'member.own.address@gmail.example,clubcep@gmail.com',
            'label' => 'Member Name',
        ]);
        MailForwardingRule::create([
            'user_id' => $member->id,
            'from_address' => 'sas.member@prod.clubcep.eu',
            'to_addresses' => 'member.own.address@gmail.example,clubcep@gmail.com',
            'label' => 'Member Name',
        ]);
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'club@gmail.example']);

        $message = $this->createMock(Message::class);
        $message->expects($this->once())->method('replyTo')->with('sas.member@prod.clubcep.eu', 'Member Name')->willReturnSelf();
        $message->method('to')->willReturnSelf();
        $message->method('subject')->willReturnSelf();

        Mail::shouldReceive('html')
            ->once()
            ->withArgs(function ($html, $callback) use ($message): bool {
                $callback($message);

                return true;
            });

        $this->processMessage('member.own.address@gmail.example', 'info@example.com', 'Hi', 'Hello there');
    }

    public function test_a_rule_forwards_the_original_messages_attachments(): void
    {
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'club@gmail.example']);

        $message = $this->createMock(Message::class);
        $message->method('to')->willReturnSelf();
        $message->method('replyTo')->willReturnSelf();
        $message->method('subject')->willReturnSelf();
        $message->expects($this->once())->method('attachData')
            ->with('PDF-BYTES', 'invoice.pdf', ['mime' => 'application/pdf'])
            ->willReturnSelf();

        Mail::shouldReceive('html')
            ->once()
            ->withArgs(function ($html, $callback) use ($message): bool {
                $callback($message);

                return true;
            });

        $this->processMessage('random.stranger@external.test', 'info@example.com', 'Invoice', 'See attached', [
            ['filename' => 'invoice.pdf', 'mime' => 'application/pdf', 'content' => 'PDF-BYTES'],
        ]);
    }

    public function test_a_rule_can_forward_to_more_than_one_target(): void
    {
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'a@example.com, b@example.com']);

        Mail::shouldReceive('html')->twice();

        $this->processMessage('random.stranger@external.test', 'info@example.com', 'Hi', 'Hi there');

        $this->assertSame(2, EmailLog::where('status', 'forwarded')->count());
        $logA = EmailLog::where('to_email', 'a@example.com')->first();
        $logB = EmailLog::where('to_email', 'b@example.com')->first();
        $this->assertSame('Redirected to a@example.com', $logA->error);
        $this->assertSame('Redirected to b@example.com', $logB->error);
    }

    public function test_a_disabled_rule_is_ignored(): void
    {
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'club@gmail.example', 'enabled' => false]);

        Mail::shouldReceive('html')->never();

        $this->processMessage('random.stranger@external.test', 'info@example.com', 'Hello', 'Hi there');

        $log = EmailLog::where('to_email', 'info@example.com')->first();
        $this->assertNotNull($log);
        $this->assertSame('rejected', $log->status);
    }

    public function test_other_addresses_are_unaffected_by_a_forwarding_rule(): void
    {
        MailForwardingRule::create(['from_address' => 'info@example.com', 'to_addresses' => 'club@gmail.example']);

        Mail::shouldReceive('html')->never();

        // Unknown alias, unauthorized sender — falls through to the normal
        // "unauthorized sender" rejection path, untouched by the rule above.
        $this->processMessage('random.stranger@external.test', 'bureau@example.com', 'Hello', 'Hi there');

        $log = EmailLog::where('to_email', 'bureau@example.com')->first();
        $this->assertNotNull($log);
        $this->assertSame('rejected', $log->status);
    }

    public function test_forwarding_is_a_noop_when_no_rule_matches(): void
    {
        Mail::shouldReceive('html')->never();

        $this->processMessage('random.stranger@external.test', 'info@example.com', 'Hello', 'Hi there');

        $log = EmailLog::where('to_email', 'info@example.com')->first();
        $this->assertNotNull($log);
        $this->assertSame('rejected', $log->status);
    }
}
