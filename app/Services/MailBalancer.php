<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MailSendStat;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Load-balanced email sending across multiple providers.
 *
 * Tracks daily send counts per provider and round-robins across whichever
 * still have capacity, to stay within limits and spread load evenly.
 * Providers: Resend (primary), Resend (secondary), Mailjet (SMTP via Postfix),
 * Brevo.
 */
class MailBalancer
{
    /**
     * Daily limits per provider, in tie-break order: when two providers
     * have sent the same count today (e.g. at the start of each day),
     * whichever is listed first wins. Mailjet goes first — it's a local
     * Postfix relay needing no API key or domain verification, so it can't
     * fail the way a misconfigured or rate-limited API provider can (e.g.
     * Resend rejecting every send on an environment whose sending domain
     * was never verified on resend.com).
     */
    private const LIMITS = [
        'mailjet' => 200,  // 6000/month ≈ 200/day
        'resend_primary' => 98,
        'resend_secondary' => 98,
        'brevo' => 300,  // Brevo's standard free-tier daily cap
    ];

    /**
     * Pick the next provider: whichever provider under its daily limit has
     * been used least today, ties broken in LIMITS order. This is derived
     * entirely from the durable MailSendStat counts (no cache-held cursor or
     * counter) so a deploy's `artisan optimize:clear` — which runs every
     * time and flushes the cache — can never reset rotation back to the
     * first provider or silently blow past a daily cap.
     *
     * @param  array<int, string>  $exclude  Providers to skip even if they'd
     *                                       otherwise win — e.g. VerifyBrevoDelivery retrying a send Brevo
     *                                       itself rejected excludes 'brevo', so the retry doesn't walk
     *                                       straight back into the same rejection.
     */
    public static function nextProvider(array $exclude = []): string
    {
        $counts = static::todayCounts();

        $available = array_filter(
            self::LIMITS,
            fn ($limit, $provider) => ! in_array($provider, $exclude, true) && ($counts[$provider] ?? 0) < $limit && self::isConfigured($provider),
            ARRAY_FILTER_USE_BOTH
        );

        if ($available === []) {
            // All exhausted (or unconfigured) — use mailjet anyway (local
            // Postfix relay, needs no API key, so always sendable), unless
            // the caller excluded it too, in which case there's genuinely
            // nothing left to pick.
            return in_array('mailjet', $exclude, true) ? '' : 'mailjet';
        }

        uksort($available, fn ($a, $b) => $counts[$a] <=> $counts[$b]);

        return array_key_first($available);
    }

    /**
     * Whether a provider actually has the credentials to send, not just
     * remaining daily capacity — an API-based provider with no key
     * configured would otherwise get picked in rotation and fail every send
     * (including synchronous ones like password reset) with a 401.
     */
    private static function isConfigured(string $provider): bool
    {
        return match ($provider) {
            'resend_primary' => (bool) config('services.resend.key'),
            'resend_secondary' => (bool) config('services.resend.key_secondary'),
            'brevo' => (bool) config('services.brevo.key'),
            default => true, // mailjet: local Postfix relay, no API key needed
        };
    }

    /**
     * The provider chosen for the most recent send in this request/job — set
     * by the same MessageSending listener that calls recordSend(), so a
     * caller can log which relay actually handled a specific send right
     * after Mail::send()/html() returns (see PollInboundMail).
     */
    private static ?string $lastProvider = null;

    /** Record a send for a provider. */
    public static function recordSend(string $provider): void
    {
        self::$lastProvider = $provider;

        $stat = MailSendStat::firstOrCreate(['date' => today(), 'provider' => $provider], ['count' => 0]);
        $stat->increment('count');
    }

    public static function lastProvider(): ?string
    {
        return self::$lastProvider;
    }

    /**
     * The transport-level message id of the most recent send, for providers
     * that assign one (currently just Brevo — see BrevoTransport). Set by
     * the MessageSent listener in AppServiceProvider, right after the send
     * that lastProvider() above already describes, so callers can log a
     * send's provider_message_id the same way they already log its provider.
     */
    private static ?string $lastMessageId = null;

    public static function recordMessageId(?string $id): void
    {
        self::$lastMessageId = $id;
    }

    public static function lastMessageId(): ?string
    {
        return self::$lastMessageId;
    }

    /**
     * Daily send counts per provider for the last $days days, for the
     * dashboard history chart. Days with no sends are included as zero.
     *
     * @return array{dates: list<string>, series: array<string, list<int>>}
     */
    public static function history(int $days = 60): array
    {
        $since = today()->subDays($days - 1);
        $rows = MailSendStat::where('date', '>=', $since)->get()
            ->groupBy(fn (MailSendStat $s) => $s->date->format('Y-m-d'));

        $dates = [];
        $series = array_fill_keys(array_keys(self::LIMITS), []);

        for ($d = $since->copy(); $d->lte(today()); $d->addDay()) {
            $key = $d->format('Y-m-d');
            $dates[] = $key;
            $forDay = $rows->get($key, collect())->keyBy('provider');
            foreach (self::LIMITS as $provider => $limit) {
                $series[$provider][] = $forDay->get($provider)?->count ?? 0;
            }
        }

        return ['dates' => $dates, 'series' => $series];
    }

    /** Get today's send counts per provider. */
    public static function todayCounts(): array
    {
        $rows = MailSendStat::where('date', today())->pluck('count', 'provider');

        $counts = [];
        foreach (array_keys(self::LIMITS) as $provider) {
            $counts[$provider] = (int) ($rows[$provider] ?? 0);
        }

        return $counts;
    }

    /** Get status for dashboard display, including live Mailjet stats. */
    public static function status(): array
    {
        $counts = static::todayCounts();
        $resendQuotas = static::resendQuotas();
        $status = [];

        foreach (self::LIMITS as $provider => $limit) {
            $used = $counts[$provider] ?? 0;

            // Override with live Resend quota if available
            if ($provider === 'resend_primary' && isset($resendQuotas['primary'])) {
                $used = $resendQuotas['primary']['daily'];
                $limit = 100;
            } elseif ($provider === 'resend_secondary' && isset($resendQuotas['secondary'])) {
                $used = $resendQuotas['secondary']['daily'];
                $limit = 100;
            }

            $status[] = [
                'provider' => $provider,
                'used' => $used,
                'limit' => $limit,
                'remaining' => max(0, $limit - $used),
                'pct' => $limit > 0 ? round(min(100, $used / $limit * 100)) : 0,
            ];
        }

        return $status;
    }

    /** Query Resend API for live daily/monthly quotas (cached 5 min). */
    public static function resendQuotas(): array
    {
        return Cache::remember('resend_quotas', 300, function (): array {
            $quotas = [];

            foreach (['primary' => config('services.resend.key'), 'secondary' => config('services.resend.key_secondary')] as $label => $key) {
                if (! $key) {
                    continue;
                }
                try {
                    // Send a minimal request to get quota headers
                    // Use the batch endpoint with empty array — returns 400 but still includes headers
                    $ch = curl_init('https://api.resend.com/emails/batch');
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_HEADER => true,
                        CURLOPT_POST => true,
                        CURLOPT_POSTFIELDS => '[]',
                        CURLOPT_HTTPHEADER => [
                            "Authorization: Bearer {$key}",
                            'Content-Type: application/json',
                        ],
                        CURLOPT_TIMEOUT => 5,
                    ]);
                    $response = curl_exec($ch);
                    curl_close($ch);

                    if (preg_match('/x-resend-daily-quota:\s*(\d+)/i', $response, $d) &&
                        preg_match('/x-resend-monthly-quota:\s*(\d+)/i', $response, $m)) {
                        $quotas[$label] = [
                            'daily' => (int) $d[1],
                            'monthly' => (int) $m[1],
                        ];
                    }
                } catch (\Throwable) {
                    // Skip
                }
            }

            return $quotas;
        });
    }

    /** Total remaining sends across all providers. */
    public static function totalRemaining(): int
    {
        return collect(static::status())->sum('remaining');
    }

    /** Query Mailjet API for this month's usage (cached 15 min). */
    public static function mailjetMonthlyUsage(): ?array
    {
        return Cache::remember('mailjet_monthly_usage', 900, function () {
            $key = config('services.mailjet.key', config('services.resend.key', ''));
            $secret = config('services.mailjet.secret', '');

            // Use the credentials from config if available
            if (! $key || ! $secret) {
                return;
            }

            try {
                $from = now()->startOfMonth()->format('Y-m-d\TH:i:s');
                $response = Http::withBasicAuth($key, $secret)
                    ->timeout(5)
                    ->get('https://api.mailjet.com/v3/REST/statcounters', [
                        'CounterSource' => 'APIKey',
                        'CounterResolution' => 'Month',
                        'CounterTiming' => 'Message',
                        'FromTS' => $from,
                        'Limit' => 1,
                    ]);

                if (! $response->ok()) {
                    return;
                }

                $data = $response->json('Data.0');

                return $data ? [
                    'sent' => $data['MessageSentCount'] ?? 0,
                    'month_limit' => 6000,
                    'remaining' => max(0, 6000 - ($data['MessageSentCount'] ?? 0)),
                    'opened' => $data['MessageOpenedCount'] ?? 0,
                    'blocked' => $data['MessageBlockedCount'] ?? 0,
                ] : null;
            } catch (\Throwable) {
                return;
            }
        });
    }

    /**
     * Send an email using the best available provider.
     * Switches Resend API key or falls back to Mailjet (local sendmail/Postfix).
     */
    public static function configureForNext(): string
    {
        $provider = static::nextProvider();

        config(['mail.default' => self::mailerNameFor($provider)]);

        return $provider;
    }

    /**
     * The provider actually carrying the send that's currently in flight —
     * i.e. whatever config::mail.default was set to the last time
     * configureForNext() ran (or the app's baseline mailer, before that has
     * ever run). Used to record each send against the provider that really
     * handled it; see the MessageSending listener in AppServiceProvider.
     */
    public static function currentProviderLabel(): string
    {
        return match (config('mail.default')) {
            'resend' => 'resend_primary',
            'resend_secondary' => 'resend_secondary',
            'brevo' => 'brevo',
            'sendmail' => 'mailjet',
            default => 'mailjet',
        };
    }

    /** The Laravel mailer name (config('mail.mailers') key) for a provider. */
    public static function mailerNameFor(string $provider): string
    {
        return match ($provider) {
            'resend_primary' => 'resend',
            'resend_secondary' => 'resend_secondary',
            'brevo' => 'brevo',
            default => 'sendmail',
        };
    }
}
