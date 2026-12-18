<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Document;
use App\Models\EmailLog;
use App\Models\ExternalContact;
use App\Models\MailForwardingRule;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Services\InboundMailFilter;
use App\Services\MailAliasService;
use App\Services\MailBalancer;
use App\Services\MedicalComplianceService;
use App\Services\ScheduleHeartbeat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use IMAP\Connection;

/**
 * Poll for inbound alias emails — two modes:
 *
 * Maildir: INBOUND_MAIL_MODE=maildir  INBOUND_MAILDIR=/home/inbound/Maildir
 * IMAP:    INBOUND_MAIL_MODE=imap     INBOUND_IMAP_HOST/PORT/USER/PASSWORD/ENCRYPTION
 */
class PollInboundMail implements ShouldQueue
{
    use Dispatchable, Queueable;

    private const RATE_LIMIT_MAX_PER_WINDOW = 5;

    private const RATE_LIMIT_WINDOW_MINUTES = 10;

    public function handle(): void
    {
        if (! config('services.inbound_mail.enabled')) {
            ScheduleHeartbeat::beat('inbound-mail', 'Disabled');

            return;
        }

        $mode = config('services.inbound_mail.mode', 'maildir');
        $messages = $mode === 'imap' ? $this->fetchImap() : $this->fetchMaildir();

        if ($messages === []) {
            ScheduleHeartbeat::beat('inbound-mail', '0 messages');

            return;
        }

        $processed = 0;
        foreach ($messages as $msg) {
            try {
                $this->processMessage($msg['from'], $msg['to'], $msg['subject'], $msg['body'], $msg['attachments'] ?? [], $msg['headers'] ?? []);
                $processed++;
            } catch (\Throwable $e) {
                Log::error("Inbound mail error: {$e->getMessage()}");
            }
        }

        ScheduleHeartbeat::beat('inbound-mail', "{$processed} processed");
    }

    // ─── Maildir mode ──────────────────────────────────────

    private function fetchMaildir(): array
    {
        $maildir = config('services.inbound_mail.maildir', '/home/inbound/Maildir');
        $newDir = rtrim($maildir, '/').'/new';
        $curDir = rtrim($maildir, '/').'/cur';

        if (! is_dir($newDir)) {
            return [];
        }

        $messages = [];
        foreach (glob("{$newDir}/*") as $file) {
            $raw = @file_get_contents($file);
            if (! $raw) {
                continue;
            }

            $headers = $this->parseRawHeaders($raw);
            $messages[] = [
                'from' => $this->extractEmail($headers['from'] ?? ''),
                // Postfix local delivery writes one maildir file per envelope
                // recipient, each stamped with its own X-Original-To — the
                // "To:" header is just whatever the sender typed and is
                // identical across copies, so a message sent to two local
                // aliases at once (e.g. one To, one Bcc) would otherwise
                // resolve every copy to the same (visible) alias instead of
                // each copy's actual recipient.
                'to' => $this->extractEmail($headers['x-original-to'] ?? $headers['to'] ?? ''),
                'subject' => $this->decodeMimeHeader($headers['subject'] ?? '(no subject)'),
                'body' => $this->parseRawBody($raw),
                'attachments' => $this->extractAttachments($raw),
                'headers' => $headers,
            ];

            @rename($file, $curDir.'/'.basename($file).':2,S');
        }

        return $messages;
    }

    // ─── IMAP mode ─────────────────────────────────────────

    private function fetchImap(): array
    {
        $host = config('services.inbound_mail.imap_host');
        $port = config('services.inbound_mail.imap_port', 993);
        $user = config('services.inbound_mail.imap_user');
        $pass = config('services.inbound_mail.imap_password');
        $enc = config('services.inbound_mail.imap_encryption', 'ssl');

        $flags = match ($enc) {
            'ssl' => '/imap/ssl',
            'notls' => '/imap/notls/novalidate-cert',
            default => '/imap/ssl',
        };

        $imap = @imap_open("{{$host}:{$port}{$flags}}INBOX", $user, $pass);
        if (! $imap) {
            Log::error('Inbound IMAP failed: '.imap_last_error());

            return [];
        }

        $messages = [];
        foreach (imap_search($imap, 'UNSEEN') ?: [] as $num) {
            $hdr = imap_headerinfo($imap, $num);
            $struct = imap_fetchstructure($imap, $num);
            $messages[] = [
                'from' => strtolower($hdr->from[0]->mailbox.'@'.$hdr->from[0]->host),
                'to' => strtolower($hdr->to[0]->mailbox.'@'.$hdr->to[0]->host),
                'subject' => $this->decodeImapSubject($hdr->subject ?? ''),
                'body' => $this->getImapBody($imap, $num),
                'attachments' => isset($struct->parts) ? $this->extractImapAttachments($imap, $num, $struct->parts, '') : [],
                'headers' => $this->parseRawHeaders(imap_fetchheader($imap, $num)),
            ];
            imap_setflag_full($imap, (string) $num, '\\Seen');
        }

        imap_close($imap);

        return $messages;
    }

    private function decodeImapSubject(string $subject): string
    {
        $parts = imap_mime_header_decode($subject);
        $decoded = '';
        foreach ($parts as $part) {
            $decoded .= $part->text;
        }

        return $decoded ?: $subject;
    }

    private function getImapBody(Connection $imap, int $num): string
    {
        $struct = imap_fetchstructure($imap, $num);

        if (! isset($struct->parts)) {
            return $this->decodeImapPart(imap_body($imap, $num), $struct->encoding ?? 0);
        }

        $leaves = $this->collectImapLeaves($struct->parts, '');

        foreach ($leaves as $leaf) {
            if ($leaf['subtype'] === 'HTML') {
                return $this->decodeImapPart(imap_fetchbody($imap, $num, $leaf['section']), $leaf['encoding']);
            }
        }
        foreach ($leaves as $leaf) {
            if ($leaf['subtype'] === 'PLAIN') {
                return '<pre>'.e($this->decodeImapPart(imap_fetchbody($imap, $num, $leaf['section']), $leaf['encoding'])).'</pre>';
            }
        }

        return imap_body($imap, $num);
    }

    /**
     * Walks an IMAP BODYSTRUCTURE tree and returns every leaf (non-MULTIPART)
     * part's section number ("1", "2", or dotted "1.1" for a part nested
     * inside e.g. a MULTIPART/ALTERNATIVE), descending into any nested
     * MULTIPART part instead of stopping at the first level — same fix as
     * collectMultipartLeaves() for maildir mode.
     *
     * @param  array<int, object>  $parts
     * @return list<array{subtype: string, section: string, encoding: int}>
     */
    private function collectImapLeaves(array $parts, string $prefix): array
    {
        $leaves = [];

        foreach ($parts as $i => $part) {
            $section = $prefix !== '' ? "{$prefix}.".($i + 1) : (string) ($i + 1);

            if ($part->type === 1 && isset($part->parts)) { // 1 = TYPEMULTIPART
                $leaves = [...$leaves, ...$this->collectImapLeaves($part->parts, $section)];

                continue;
            }

            $leaves[] = ['subtype' => $part->subtype, 'section' => $section, 'encoding' => $part->encoding ?? 0];
        }

        return $leaves;
    }

    private function decodeImapPart(string $body, int $encoding): string
    {
        return match ($encoding) {
            3 => base64_decode($body),
            4 => quoted_printable_decode($body),
            default => $body,
        };
    }

    /**
     * @param  array<int, object>  $parts
     * @return array<int, array{filename: string, mime: string, content: string}>
     */
    private function extractImapAttachments(Connection $imap, int $num, array $parts, string $prefix): array
    {
        $attachments = [];

        foreach ($parts as $i => $part) {
            $section = $prefix !== '' ? "{$prefix}.".($i + 1) : (string) ($i + 1);

            if ($part->type === 1 && isset($part->parts)) {
                $attachments = [...$attachments, ...$this->extractImapAttachments($imap, $num, $part->parts, $section)];

                continue;
            }

            $filename = $this->imapPartFilename($part);
            if ($filename === null) {
                continue;
            }

            $attachments[] = [
                'filename' => $filename,
                'mime' => $this->imapMimeType($part),
                'content' => $this->decodeImapPart(imap_fetchbody($imap, $num, $section), $part->encoding ?? 0),
            ];
        }

        return $attachments;
    }

    private function imapPartFilename(object $part): ?string
    {
        foreach ([...($part->dparameters ?? []), ...($part->parameters ?? [])] as $p) {
            if (in_array(strtolower($p->attribute), ['filename', 'name'], true)) {
                return $this->decodeMimeHeader($p->value);
            }
        }

        return null;
    }

    private function imapMimeType(object $part): string
    {
        $primary = match ($part->type) {
            0 => 'text', 2 => 'message', 4 => 'audio', 5 => 'image', 6 => 'video', default => 'application',
        };

        return strtolower("{$primary}/{$part->subtype}");
    }

    // ─── Message processing ────────────────────────────────

    private function processMessage(string $from, string $to, string $subject, string $body, array $attachments = [], array $headers = []): void
    {
        // cep+medical@... is a dedicated intake address, not a club alias —
        // it never forwards anywhere and bypasses the rule/alias resolution
        // below entirely.
        $local = strtolower(trim(explode('@', $to)[0]));
        $tag = str_contains($local, '+') ? substr($local, strpos($local, '+') + 1) : $local;
        if ($tag === 'medical') {
            $this->processMedicalIntake($from, $attachments);

            return;
        }

        // sas+...@... is a reusable external-contact reply proxy minted by
        // forwardViaRule() below — distinct from the member-only "sas."
        // dot-prefix personal-alias namespace already handled by
        // MailForwardingRule rows. A reply here must route back to the real
        // external address, not through the normal alias/rule resolution.
        if (str_starts_with($local, 'sas+')) {
            $this->forwardExternalContactReply($from, $to, $subject, $body, $attachments, $headers);

            return;
        }

        $rule = MailForwardingRule::where('enabled', true)
            ->whereRaw('LOWER(from_address) = ?', [strtolower($to)])
            ->first();
        if ($rule) {
            $this->forwardViaRule($from, $to, $subject, $body, $rule, $attachments);

            return;
        }

        $recipientDirective = null;
        $simulate = false;

        if (preg_match('/\(recipients?:\s*([^)]+)\)/i', $subject, $m)) {
            $recipientDirective = $m[1];
            $subject = trim(str_replace($m[0], '', $subject));

            if (str_contains(strtolower($recipientDirective), 'simulate')) {
                $simulate = true;
                $recipientDirective = str_ireplace('simulate', '', $recipientDirective);
            }

            $recipientDirective = str_ireplace(['sortie=', 'moniteurs'], ['members.s', 'instructors'], $recipientDirective);
        }

        $resolved = $recipientDirective
            ? MailAliasService::resolveMultiple($recipientDirective)
            : MailAliasService::resolve($to);

        if (! $resolved || empty($resolved['emails'])) {
            $resolved = MailAliasService::resolve('bureau');
            $subject = "[Unknown: {$to}] {$subject}";
        }

        if (! MailAliasService::authorizedFor($resolved, $from, $to)) {
            EmailLog::create([
                'to_email' => $to, 'from_email' => $from, 'subject' => $subject,
                'body' => substr($this->toDisplayText($body), 0, 5000), 'status' => 'rejected',
                'direction' => 'inbound', 'error' => 'Unauthorized sender',
            ]);

            return;
        }

        if ($simulate) {
            Mail::raw(
                "Simulation for: {$resolved['label']}\n\n".count($resolved['emails'])." recipients:\n".implode("\n", $resolved['emails']),
                fn ($m) => $m->to($from)->subject("[SIMULATE] {$subject}")
            );

            return;
        }

        // Extract event ID from alias for logging
        $eventId = null;
        if (preg_match('/event[.\-](\d+)/', $to, $em)) {
            $eventId = (int) $em[1];
        }

        // Filter inbound content before logging — message-level, so computed
        // once and applied to every recipient's own log row below.
        $filtered = InboundMailFilter::filter($body, $eventId, $from);
        $finalSubject = "[{$resolved['label']}] {$subject}";
        $contactTokens = $resolved['contact_unsubscribe_tokens'] ?? [];

        // One EmailLog row per recipient (not one for the whole batch) so a
        // failure on one address doesn't obscure whether the others went
        // through, and so which relay handled each send is traceable. They
        // all share one batch_id so the Communications panel (and the bulk
        // edit in EmailController::updateLog()) still treats them as a
        // single thread regardless of which wall-clock second each row's
        // own per-recipient send/insert lands in.
        $sent = 0;
        $batchId = (string) Str::uuid();
        $displayBody = substr($this->toDisplayText($filtered['body']), 0, 5000);
        foreach ($resolved['emails'] as $email) {
            $status = 'forwarded';
            $error = null;
            $recipientBody = $body.MailAliasService::footerHtml($contactTokens[$email] ?? null);

            try {
                Mail::html($recipientBody, function ($m) use ($email, $from, $finalSubject, $attachments) {
                    $m->to($email)->replyTo($from)->subject($finalSubject);
                    foreach ($attachments as $attachment) {
                        $m->attachData($attachment['content'], $attachment['filename'], ['mime' => $attachment['mime']]);
                    }
                });
                $sent++;
            } catch (\Throwable $e) {
                $status = 'failed';
                $error = $e->getMessage();
                Log::warning("Inbound forward failed to {$email}: {$e->getMessage()}");
            }

            if ($filtered['needs_review'] && $status !== 'failed') {
                $status = 'pending_review';
                $error = "Needs review: {$filtered['review_reason']}";
            }

            EmailLog::create([
                'event_id' => $eventId,
                'to_email' => $email, 'from_email' => $from, 'subject' => $finalSubject,
                'body' => $displayBody,
                'status' => $status,
                'direction' => 'inbound',
                'authorized' => ! $filtered['needs_review'],
                'error' => $error,
                'provider' => MailBalancer::lastProvider(),
                'provider_message_id' => MailBalancer::lastMessageId(),
                'batch_id' => $batchId,
            ]);
        }

        Mail::raw(
            "Your message '{$subject}' was sent to {$sent} recipients ({$resolved['label']}).",
            fn ($m) => $m->to($from)->subject("[Sent] {$subject} → {$resolved['label']}")
        );
    }

    /**
     * An admin-configured forwarding rule matched this recipient — it isn't
     * a club-internal alias, so it bypasses alias resolution and the
     * bureau/instructor sender check entirely — just forward it,
     * unconditionally, to every target the rule lists.
     */
    private function forwardViaRule(string $from, string $to, string $subject, string $body, MailForwardingRule $rule, array $attachments = []): void
    {
        [$replyTo, $replyToName] = $this->resolveReplyTo($from);

        // One EmailLog row per target (not one for the whole rule) — same
        // reasoning as processMessage()'s forwarding loop: a failure on one
        // address must not hide whether the others went through, or which
        // relay each one used. They share one batch_id for the same reason
        // the forwarding loop below does — see the comment there.
        $batchId = (string) Str::uuid();
        $displayBody = substr($this->toDisplayText($body), 0, 5000);
        foreach ($rule->targets() as $target) {
            $status = 'forwarded';
            $error = "Redirected to {$target}";

            try {
                Mail::html($body, function ($m) use ($target, $replyTo, $replyToName, $subject, $attachments) {
                    $m->to($target)->replyTo($replyTo, $replyToName)->subject($subject);
                    foreach ($attachments as $attachment) {
                        $m->attachData($attachment['content'], $attachment['filename'], ['mime' => $attachment['mime']]);
                    }
                });
            } catch (\Throwable $e) {
                $status = 'failed';
                $error = "Redirect to {$target} failed: {$e->getMessage()}";
                Log::warning("Inbound forwarding-rule redirect failed: {$e->getMessage()}");
            }

            EmailLog::create([
                'to_email' => $target, 'from_email' => $from, 'subject' => $subject,
                'alias' => $to, 'body' => $displayBody, 'status' => $status,
                'direction' => 'inbound', 'authorized' => true, 'error' => $error,
                'provider' => MailBalancer::lastProvider(),
                'provider_message_id' => MailBalancer::lastMessageId(),
                'batch_id' => $batchId,
            ]);
        }
    }

    /**
     * Decides what forwardViaRule() should put in the outgoing Reply-To —
     * never From, which stays the club's own configured default (see the
     * external-contact-reply-routing plan). A sender who already has a
     * permanent personal alias (sas.{name}@...) replies through that
     * existing, stable address rather than getting a brand-new, temporary
     * ExternalContact proxy minted for the same person.
     *
     * @return array{0: string, 1: string|null}
     */
    private function resolveReplyTo(string $from): array
    {
        $alias = $this->matchingPersonalAlias($from);
        if ($alias) {
            return [$alias->from_address, $alias->label];
        }

        $contact = ExternalContact::findOrCreateFor($from);
        $contact->update(['last_forwarded_at' => now()]);

        return [$contact->proxy_address, $contact->name];
    }

    /**
     * Prefers the personal-alias row on the domain this app's inbound
     * pipeline actually polls today (the "Inbound Alias Base" admin
     * setting) when the same alias also has a mirror on another domain —
     * see the 2026-12-17 mail-routing-sync work.
     */
    private function matchingPersonalAlias(string $from): ?MailForwardingRule
    {
        $matches = MailForwardingRule::whereNotNull('user_id')->where('enabled', true)->get()
            ->filter(fn (MailForwardingRule $rule): bool => strtolower($rule->targets()[0] ?? '') === strtolower($from));

        if ($matches->isEmpty()) {
            return null;
        }

        $base = ThemeSetting::get('mail_inbound_address', config('club.mail_address', 'club@example.com'));
        $preferredDomain = explode('@', $base, 2)[1] ?? null;

        return $matches->first(fn (MailForwardingRule $rule): bool => $preferredDomain && str_ends_with(strtolower($rule->from_address), '@'.strtolower($preferredDomain)))
            ?? $matches->first();
    }

    /**
     * sas+...@...: a reply to a reusable external-contact proxy address
     * minted by forwardViaRule() via resolveReplyTo() above. Guards against
     * auto-replies, a two-system bounce loop, and a runaway forward storm
     * before relaying the reply on to the real external address.
     */
    private function forwardExternalContactReply(string $from, string $to, string $subject, string $body, array $attachments, array $headers): void
    {
        $displayBody = substr($this->toDisplayText($body), 0, 5000);

        $contact = ExternalContact::resolveByProxyAddress($to);
        if (! $contact) {
            EmailLog::create([
                'to_email' => $to, 'from_email' => $from, 'subject' => $subject,
                'body' => $displayBody, 'status' => 'rejected',
                'direction' => 'inbound', 'error' => 'Unknown external-contact proxy address',
            ]);

            return;
        }

        if ($this->looksLikeAutoReply($headers)) {
            EmailLog::create([
                'to_email' => $to, 'from_email' => $from, 'subject' => $subject,
                'alias' => $to, 'body' => $displayBody, 'status' => 'auto_reply_suppressed',
                'direction' => 'inbound', 'authorized' => true,
                'error' => 'Suppressed: auto-reply/auto-submitted header',
            ]);

            return;
        }

        if (ExternalContact::resolveByProxyAddress($from)) {
            EmailLog::create([
                'to_email' => $to, 'from_email' => $from, 'subject' => $subject,
                'alias' => $to, 'body' => $displayBody, 'status' => 'rejected',
                'direction' => 'inbound', 'authorized' => true,
                'error' => 'Self-loop: sender is itself a known proxy address',
            ]);

            return;
        }

        $recentCount = EmailLog::where('alias', $to)->where('created_at', '>=', now()->subMinutes(self::RATE_LIMIT_WINDOW_MINUTES))->count();
        if ($recentCount >= self::RATE_LIMIT_MAX_PER_WINDOW) {
            $this->notifyRateLimited($contact, $to);
            EmailLog::create([
                'to_email' => $to, 'from_email' => $from, 'subject' => $subject,
                'alias' => $to, 'body' => $displayBody, 'status' => 'rate_limited',
                'direction' => 'inbound', 'authorized' => true,
                'error' => 'Rate limit: more than '.self::RATE_LIMIT_MAX_PER_WINDOW.' forwards to this address in '.self::RATE_LIMIT_WINDOW_MINUTES.' minutes',
            ]);

            return;
        }

        $ccAddress = ThemeSetting::get('mail_contact_cc', config('club.contact_email'));
        $targets = array_values(array_unique(array_filter([$contact->email, $ccAddress])));

        $batchId = (string) Str::uuid();
        foreach ($targets as $target) {
            $status = 'forwarded';
            $error = null;

            try {
                Mail::html($body, function ($m) use ($target, $contact, $subject, $attachments) {
                    $m->to($target)->replyTo($contact->proxy_address, $contact->name)->subject($subject);
                    foreach ($attachments as $attachment) {
                        $m->attachData($attachment['content'], $attachment['filename'], ['mime' => $attachment['mime']]);
                    }
                });
            } catch (\Throwable $e) {
                $status = 'failed';
                $error = $e->getMessage();
                Log::warning("External-contact reply forward failed to {$target}: {$e->getMessage()}");
            }

            EmailLog::create([
                'to_email' => $target, 'from_email' => $from, 'subject' => $subject,
                'alias' => $to, 'body' => $displayBody, 'status' => $status,
                'direction' => 'inbound', 'authorized' => true, 'error' => $error,
                'provider' => MailBalancer::lastProvider(),
                'provider_message_id' => MailBalancer::lastMessageId(),
                'batch_id' => $batchId,
            ]);
        }

        $contact->update(['last_forwarded_at' => now()]);
    }

    private function looksLikeAutoReply(array $headers): bool
    {
        if (preg_match('/auto-replied|auto-generated/i', $headers['auto-submitted'] ?? '')) {
            return true;
        }
        if (isset($headers['x-autoreply']) || isset($headers['x-autorespond'])) {
            return true;
        }

        return (bool) preg_match('/auto_reply|bulk/i', $headers['precedence'] ?? '');
    }

    /**
     * Only one bureau notification per rate-limit window — otherwise every
     * subsequent suppressed message in the same 10-minute window would also
     * trip its own notification.
     */
    private function notifyRateLimited(ExternalContact $contact, string $to): void
    {
        $alreadyNotified = EmailLog::where('alias', $to)->where('status', 'rate_limited')
            ->where('created_at', '>=', now()->subMinutes(self::RATE_LIMIT_WINDOW_MINUTES))
            ->exists();
        if ($alreadyNotified) {
            return;
        }

        $bureauEmails = User::role(['bureau_master', 'bureau_technical'])->pluck('primary_email');
        Mail::raw(
            "Replies to {$to} (external contact {$contact->email}) are being rate-limited — more than ".self::RATE_LIMIT_MAX_PER_WINDOW.' forwards in '.self::RATE_LIMIT_WINDOW_MINUTES.' minutes. Possible mail loop or spam.',
            fn ($m) => $m->to($bureauEmails->all())->subject('External-contact reply rate limit tripped')
        );
    }

    /**
     * cep+medical@...: every PDF/image attachment from a sender whose
     * address matches a club member becomes a pending-review medical
     * Document, exactly as if they'd self-uploaded it from their profile.
     * The match is only an unauthenticated From: header, so an unmatched
     * sender never gets a file created — bureau is notified instead.
     */
    private function processMedicalIntake(string $from, array $attachments): void
    {
        $user = User::whereRaw('LOWER(primary_email) = ?', [strtolower($from)])
            ->orWhereHas('emails', fn ($q) => $q->whereRaw('LOWER(email) = ?', [strtolower($from)])->where('is_verified', true))
            ->first();

        $bureauEmails = User::role(['bureau_master', 'bureau_technical'])->pluck('primary_email');

        if (! $user) {
            Mail::raw(
                "A medical-certificate email arrived from {$from}, which doesn't match any member's address. Nothing was filed.",
                fn ($m) => $m->to($bureauEmails->all())->subject('Unmatched medical-certificate email')
            );
            EmailLog::create([
                'to_email' => 'cep+medical', 'from_email' => $from, 'subject' => 'Medical certificate email',
                'body' => '', 'status' => 'rejected', 'direction' => 'inbound', 'error' => 'No member matches this sender address',
            ]);

            return;
        }

        $allowedMimes = ['application/pdf', 'image/jpeg', 'image/png'];
        $stored = 0;
        foreach ($attachments as $attachment) {
            if (! in_array($attachment['mime'], $allowedMimes, true) || $attachment['content'] === '') {
                continue;
            }
            $this->storeMedicalCertificate($user, $attachment, $bureauEmails);
            $stored++;
        }

        if ($stored === 0) {
            Mail::raw(
                "A medical-certificate email arrived from {$user->primary_email}, but had no PDF/JPEG/PNG attachment to file.",
                fn ($m) => $m->to($bureauEmails->all())->subject('Medical-certificate email with no usable attachment')
            );
        }
    }

    private function storeMedicalCertificate(User $user, array $attachment, Collection $bureauEmails): void
    {
        $detail = $user->detail;
        $ext = pathinfo($attachment['filename'], PATHINFO_EXTENSION) ?: 'pdf';
        $dir = 'documents/'.$user->id;
        $base = Str::slug(trim(($detail?->last_name ?? '').' '.($detail?->first_name ?? '').' medical '.now()->format('Y-m-d')));
        $storedName = "{$base}.{$ext}";
        for ($i = 2; Storage::disk('local')->exists("{$dir}/{$storedName}"); $i++) {
            $storedName = "{$base}-{$i}.{$ext}";
        }

        Storage::disk('local')->put("{$dir}/{$storedName}", $attachment['content']);

        $doc = Document::create([
            'user_id' => $user->id,
            'category' => 'medical',
            'file_path' => "{$dir}/{$storedName}",
            'original_filename' => $attachment['filename'],
            'mime_type' => $attachment['mime'],
            'size_bytes' => strlen($attachment['content']),
            'is_current' => true,
        ]);

        app(MedicalComplianceService::class)->evaluateCertificate($doc);

        if (! $doc->date_established) {
            OcrMedicalCert::dispatch($doc->id);
        }

        $memberName = trim(($detail?->first_name ?? '').' '.($detail?->last_name ?? ''));
        Mail::raw(
            __(':name emailed a medical certificate (:date).', [
                'name' => $memberName,
                'date' => $doc->date_established?->format('Y-m-d') ?? '—',
            ]),
            fn ($m) => $m->to($bureauEmails->all())->subject(__('Medical certificate uploaded'))
        );
    }

    // ─── Raw email parsing (Maildir mode) ──────────────────

    private function parseRawHeaders(string $raw): array
    {
        $headerBlock = strstr($raw, "\r\n\r\n", true) ?: strstr($raw, "\n\n", true) ?: '';
        $headerBlock = preg_replace('/\r?\n\s+/', ' ', $headerBlock);

        $headers = [];
        foreach (explode("\n", $headerBlock) as $line) {
            if (preg_match('/^([A-Za-z-]+):\s*(.+)$/', trim($line), $m)) {
                $headers[strtolower($m[1])] = trim($m[2]);
            }
        }

        return $headers;
    }

    private function parseRawBody(string $raw): string
    {
        $parts = preg_split('/\r?\n\r?\n/', $raw, 2);
        $headers = $parts[0] ?? '';
        $body = $parts[1] ?? '';

        $leaves = preg_match('/boundary="?([^"\s;]+)"?/i', $headers, $m)
            ? $this->collectMultipartLeaves($body, $m[1])
            : [['headers' => $headers, 'body' => $body]];

        foreach ($leaves as $leaf) {
            if (stripos($leaf['headers'], 'text/html') !== false) {
                return $this->decodeRawPart($leaf['body'], $leaf['headers']);
            }
        }
        foreach ($leaves as $leaf) {
            if (stripos($leaf['headers'], 'text/plain') !== false) {
                return '<pre>'.e($this->decodeRawPart($leaf['body'], $leaf['headers'])).'</pre>';
            }
        }

        return stripos($headers, 'text/html') !== false
            ? $this->decodeRawPart($body, $headers)
            : '<pre>'.e($this->decodeRawPart($body, $headers)).'</pre>';
    }

    /**
     * Splits a multipart body on its boundary and returns every leaf
     * (non-multipart) part's [headers, body], descending into any nested
     * multipart/* part — e.g. a multipart/alternative text+html pair
     * sitting inside an outer multipart/mixed alongside attachments —
     * instead of treating that nested part's own raw, still-undecoded
     * content (boundary markers and all) as if it were already a leaf.
     *
     * @return list<array{headers: string, body: string}>
     */
    private function collectMultipartLeaves(string $body, string $boundary): array
    {
        $leaves = [];

        foreach (explode("--{$boundary}", $body) as $section) {
            $sp = preg_split('/\r?\n\r?\n/', $section, 2);
            $partHeaders = $sp[0] ?? '';
            $partBody = $sp[1] ?? '';

            if (preg_match('/Content-Type:\s*multipart\/[^;]+;.*?boundary="?([^"\s;]+)"?/is', $partHeaders, $nm)) {
                $leaves = [...$leaves, ...$this->collectMultipartLeaves($partBody, $nm[1])];

                continue;
            }

            if (trim($partHeaders) !== '') {
                $leaves[] = ['headers' => $partHeaders, 'body' => $partBody];
            }
        }

        return $leaves;
    }

    private function decodeRawPart(string $body, string $headers): string
    {
        if (stripos($headers, 'base64') !== false) {
            return base64_decode(trim($body));
        }
        if (stripos($headers, 'quoted-printable') !== false) {
            return quoted_printable_decode($body);
        }

        return $body;
    }

    /**
     * Pull file attachments (parts carrying a filename) out of a raw
     * multipart message — only the medical-cert intake address uses these;
     * every other inbound path ignores attachments entirely. Only looks at
     * the outer boundary, same simplifying assumption parseRawBody() makes:
     * a genuine attachment is a sibling of the text part, not nested inside
     * a multipart/alternative sub-part.
     *
     * @return array<int, array{filename: string, mime: string, content: string}>
     */
    private function extractAttachments(string $raw): array
    {
        $parts = preg_split('/\r?\n\r?\n/', $raw, 2);
        $headerBlock = $parts[0] ?? '';
        $body = $parts[1] ?? '';

        if (! preg_match('/boundary="?([^"\s;]+)"?/i', $headerBlock, $m)) {
            return [];
        }

        $attachments = [];
        foreach (explode('--'.$m[1], $body) as $section) {
            if (! preg_match('/filename="?([^"\r\n;]+)"?/i', $section, $fm)) {
                continue; // inline text/plain or text/html parts have no filename
            }

            $sp = preg_split('/\r?\n\r?\n/', trim($section, "-\r\n"), 2);
            $partHeaders = $sp[0] ?? '';
            $partBody = $sp[1] ?? '';

            $attachments[] = [
                'filename' => $this->decodeMimeHeader($fm[1]),
                'mime' => preg_match('/Content-Type:\s*([^;\r\n]+)/i', $partHeaders, $tm) ? trim($tm[1]) : 'application/octet-stream',
                'content' => $this->decodeRawPart($partBody, $partHeaders),
            ];
        }

        return $attachments;
    }

    /**
     * The body stored for display (Communications panel, EmailLog) must be
     * plain, human-readable text — but parseRawBody()/getImapBody() hand
     * back the chosen MIME part's *source* (HTML markup when an HTML part
     * exists, otherwise a `<pre>`-wrapped, already-entity-escaped plain-text
     * part), because that's what Mail::html() needs to forward it looking
     * right in the recipient's own mail client. Blade's `{{ }}` then
     * escapes that source a second time, so an HTML part shows as literal
     * tag soup and a plain-text part shows its entities twice-escaped.
     * Converting to text here (not in the extraction methods themselves)
     * keeps the forwarded email untouched while fixing what gets logged.
     */
    private function toDisplayText(string $html): string
    {
        $text = preg_replace('/<(br|\/p|\/div|\/li|\/tr)\s*\/?>/i', "\n", $html);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", $text);

        return trim($text);
    }

    private function extractEmail(string $header): string
    {
        return strtolower(preg_match('/<([^>]+)>/', $header, $m) ? $m[1] : trim($header));
    }

    private function decodeMimeHeader(string $header): string
    {
        if (preg_match_all('/=\?([^?]+)\?([BQ])\?([^?]+)\?=/i', $header, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $decoded = strtoupper($m[2]) === 'B' ? base64_decode($m[3]) : quoted_printable_decode(str_replace('_', ' ', $m[3]));
                $header = str_replace($m[0], $decoded, $header);
            }
        }

        return $header;
    }
}
