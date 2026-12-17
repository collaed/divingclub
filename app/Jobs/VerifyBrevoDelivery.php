<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\EmailLog;
use App\Services\MailBalancer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Brevo's POST /v3/smtp/email accepts a send and returns success
 * immediately, then validates it (e.g. sender domain authentication) and
 * can reject it asynchronously — a failure the synchronous HTTP response
 * never surfaces, so EmailLog ends up recording a rejected send as
 * "forwarded". This re-checks Brevo's own events API a couple of minutes
 * later, by the messageId Brevo assigned (see BrevoTransport), corrects
 * any EmailLog rows that turn out to have actually failed, and retries the
 * send on a different provider so the rejection doesn't just get reported
 * but also fixed.
 *
 * @param  array{address: string, name: ?string}  $to
 * @param  array{address: string, name: ?string}|null  $from
 */
class VerifyBrevoDelivery implements ShouldQueue
{
    use Dispatchable, Queueable;

    public function __construct(
        public string $messageId,
        public array $to = [],
        public ?array $from = null,
        public ?string $replyTo = null,
        public string $subject = '',
        public string $html = ''
    ) {}

    public function handle(): void
    {
        $key = config('services.brevo.key');
        if (! $key || $this->messageId === '') {
            return;
        }

        $response = Http::withHeaders(['api-key' => $key, 'Accept' => 'application/json'])
            ->get('https://api.brevo.com/v3/smtp/statistics/events', [
                'messageId' => $this->messageId,
                'limit' => 50,
            ]);

        if (! $response->successful()) {
            return;
        }

        $error = collect($response->json('events', []))->first(fn (array $e) => ($e['event'] ?? null) === 'error');
        if (! $error) {
            return;
        }

        $reason = $error['reason'] ?? 'Brevo rejected the send';

        $original = EmailLog::where('provider', 'brevo')->where('provider_message_id', $this->messageId)->first();

        EmailLog::where('provider', 'brevo')
            ->where('provider_message_id', $this->messageId)
            ->where('status', '!=', 'failed')
            ->update(['status' => 'failed', 'error' => $reason]);

        Log::warning("Brevo rejected message {$this->messageId}: {$reason}");

        $this->resend($reason, $original);
    }

    /** Retry the send on whichever other provider is next in rotation — never Brevo again, it just rejected this one. */
    private function resend(string $reason, ?EmailLog $original): void
    {
        if ($this->to === [] || $this->html === '') {
            // Nothing captured to resend (shouldn't happen for a real send).
            return;
        }

        $provider = MailBalancer::nextProvider(['brevo']);
        if ($provider === '') {
            Log::warning("No provider available to retry message {$this->messageId} after Brevo rejected it.");

            return;
        }

        config(['mail.default' => MailBalancer::mailerNameFor($provider)]);

        $status = 'forwarded';
        $retryError = null;

        try {
            Mail::html($this->html, function ($m) {
                foreach ($this->to as $recipient) {
                    $m->to($recipient['address'], $recipient['name']);
                }
                if ($this->from) {
                    $m->from($this->from['address'], $this->from['name']);
                }
                if ($this->replyTo) {
                    $m->replyTo($this->replyTo);
                }
                $m->subject($this->subject);
            });
        } catch (Throwable $e) {
            $status = 'failed';
            $retryError = $e->getMessage();
            Log::warning("Auto-resend of message {$this->messageId} via {$provider} also failed: {$e->getMessage()}");
        }

        EmailLog::create([
            'event_id' => $original?->event_id,
            'to_email' => collect($this->to)->pluck('address')->implode(', '),
            'from_email' => $this->from['address'] ?? null,
            'subject' => $this->subject,
            'status' => $status,
            'direction' => 'outbound',
            'error' => $retryError ?? "Auto-resent via {$provider} after Brevo rejected it: {$reason}",
            'provider' => $status === 'forwarded' ? MailBalancer::lastProvider() : null,
            'provider_message_id' => $status === 'forwarded' ? MailBalancer::lastMessageId() : null,
            'batch_id' => $original?->batch_id,
        ]);
    }
}
