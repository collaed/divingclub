<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\PollInboundMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use ReflectionMethod;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * extractAttachments() has existed since the medical-cert intake address was
 * built, but the normal alias-forward loop never accepted or attached its
 * result — a forwarded message's attachments vanished unconditionally. See
 * PollInboundMailNestedMultipartTest for the companion body-parsing bug
 * found at the same time (both surfaced by a real "bordereaux" forward with
 * 10 PDF attachments on 2026-12-17).
 */
class PollInboundMailAttachmentForwardingTest extends TestCase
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

    public function test_the_alias_forward_loop_attaches_the_original_messages_attachments(): void
    {
        $bureau = $this->createBureauUser();
        $bureau->detail->update(['bureau_member' => true]);

        $message = $this->createMock(Message::class);
        $message->method('to')->willReturnSelf();
        $message->method('replyTo')->willReturnSelf();
        $message->method('subject')->willReturnSelf();
        $message->expects($this->once())->method('attachData')
            ->with('PDF-BYTES', 'bordereau.pdf', ['mime' => 'application/pdf'])
            ->willReturnSelf();

        Mail::shouldReceive('html')
            ->once()
            ->withArgs(function ($html, $callback) use ($message): bool {
                $callback($message);

                return true;
            });
        Mail::shouldReceive('raw')->once();

        $this->processMessage($bureau->primary_email, 'bureau@example.com', 'bordereaux', 'See attached', [
            ['filename' => 'bordereau.pdf', 'mime' => 'application/pdf', 'content' => 'PDF-BYTES'],
        ]);
    }
}
