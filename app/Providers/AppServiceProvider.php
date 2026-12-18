<?php

declare(strict_types=1);

namespace App\Providers;

use App\Auth\DivingClubUserProvider;
use App\Jobs\ResolveLoginGeo;
use App\Jobs\VerifyBrevoDelivery;
use App\Models\EmailLog;
use App\Models\LoginRecord;
use App\Models\ThemeSetting;
use App\Services\BrevoTransport;
use App\Services\LicenseService;
use App\Services\MailBalancer;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Resend\Laravel\Transport\ResendTransportFactory;
use SocialiteProviders\Manager\SocialiteWasCalled;
use SocialiteProviders\Microsoft\MicrosoftExtendSocialite;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Before the app is installed, the database-backed session/cache/
        // queue drivers this app otherwise runs on (see .env.example)
        // can't work yet — their tables don't exist until the install
        // wizard's own migrate step runs. Must happen during provider
        // registration, before the HTTP kernel's StartSession middleware
        // (which resolves session.driver) runs.
        //
        // Gated on the users table too, not just installed.lock's absence:
        // a dev/CI checkout that was migrated directly (never through the
        // web installer, so it has no installed.lock) must NOT have this
        // kick in — `php artisan test` boots the app once for the whole
        // run, so an overly broad guard here would silently degrade every
        // test's session/cache/queue driver, not just a genuinely
        // pre-migration one.
        if (! file_exists(storage_path('installed.lock')) && ! $this->hasRunMigrations()) {
            config([
                // 'array' would silently break CSRF across the install
                // wizard's own GET-then-POST form flow — it's pure
                // per-request memory, never persisted, so the token the
                // GET response set could never be read back on the POST.
                // 'file' needs no database table and genuinely persists.
                'session.driver' => 'file',
                'cache.default' => 'array',
                'queue.default' => 'sync',
            ]);
        }
    }

    /** Checked by query, guarded by try/catch — the DB connection itself may not even be configured yet. */
    private function hasRunMigrations(): bool
    {
        try {
            return Schema::hasTable('users');
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Bootstrap any application services.
     *
     * Shares license watermark with all views so PDF/HTML output can
     * display "UNLICENSED" when the installation exceeds the free tier
     * without a valid key. This is a second check point independent of
     * the CheckLicense middleware — removing the middleware alone won't
     * remove the watermark from generated documents.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Admin-editable mail sender identity (admin/settings → Technical →
        // Email & Forwarding), falling back to the .env-sourced defaults.
        // Read at boot rather than per-send: Laravel bakes the mailer's
        // default from-address in once when it's first resolved, so this
        // only picks up a saved change on the next request — immediate for
        // web traffic; a long-running Horizon worker needs its next restart.
        // Every app boot runs this, including `artisan package:discover`
        // right after `composer install` — before the database exists at
        // all on a fresh install/CI checkout — so a missing DB/table here
        // must not crash the entire bootstrap, just skip the override.
        try {
            if ($from = ThemeSetting::get('mail_from_address')) {
                config(['mail.from.address' => $from]);
            }
            if ($fromName = ThemeSetting::get('mail_from_name')) {
                config(['mail.from.name' => $fromName]);
            }
        } catch (\Throwable) {
            // Nothing to report — this is expected before the DB is set up.
        }

        Mail::extend('brevo', fn () => new BrevoTransport((string) config('services.brevo.key')));

        // A separate mailer name (not just a swapped 'services.resend.key'
        // config value) because Laravel's MailManager resolves a mailer
        // once per name and caches it — and resend-laravel's own Resend
        // client is bound as an app singleton, built from whichever key was
        // active the first time anything resolved it. Swapping the config
        // key between sends while reusing the name 'resend' silently kept
        // using the first key for the rest of the process; this gives the
        // secondary key its own named mailer so it's resolved fresh.
        Mail::extend('resend_secondary', fn () => new ResendTransportFactory(
            \Resend::client((string) config('services.resend.key_secondary'))
        ));

        // Register Microsoft Socialite provider
        Event::listen(SocialiteWasCalled::class, MicrosoftExtendSocialite::class);

        // Record every successful login (form, social, EU Login) for the
        // bureau_master login-history page. Never let a logging failure block auth.
        Event::listen(Login::class, function (Login $event): void {
            // Not a real member login: a console/tinker auth, an impersonation
            // starting (the session flag is set before auth()->login()), or the
            // admin being restored when impersonation ends.
            if ((app()->runningInConsole() && ! app()->runningUnitTests())
                || session()->has('impersonating')
                || request()->routeIs('admin.stop-impersonation')) {
                return;
            }

            try {
                $record = LoginRecord::create([
                    'user_id' => $event->user->getAuthIdentifier(),
                    'guard' => $event->guard,
                    'remember' => $event->remember,
                    'ip_address' => request()->ip(),
                    'user_agent' => mb_substr((string) request()->userAgent(), 0, 1000),
                ]);
                // Resolve the country off the queue so login isn't slowed.
                ResolveLoginGeo::dispatch($record->id)->afterCommit();
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // Map 'email' → 'primary_email' for password reset and credential lookups
        Auth::provider('divingclub', fn ($app, $config) => new DivingClubUserProvider($app['hash'], $config['model'])
        );

        // Reset links go to every verified address (User::sendPasswordResetNotification),
        // which sends through anonymous notifiables, so the link can't carry a
        // single ?email= hint. The reset form asks for the address anyway and the
        // token is keyed by primary_email regardless of which address was used.
        ResetPassword::createUrlUsing(
            fn ($notifiable, string $token): string => url(route('password.reset', ['token' => $token], false))
        );

        View::composer('*', function ($view) {
            if (! $view->offsetExists('licenseWatermark')) {
                $view->with('licenseWatermark', LicenseService::watermark());
            }
        });

        // Staging mail: whitelist gets real email, everyone else → always_to
        if (config('app.staging_mode') && $fallback = config('mail.always_to')) {
            $whitelist = array_map('strtolower', config('mail.whitelist', []));
            if (empty($whitelist)) {
                Mail::alwaysTo($fallback);
            } else {
                Event::listen(MessageSending::class, function (MessageSending $event) use ($whitelist, $fallback) {
                    $to = $event->message->getTo();
                    $addresses = array_map(fn ($a) => strtolower($a->getAddress()), $to);
                    $allowed = array_filter($addresses, fn ($a) => in_array($a, $whitelist));
                    if (empty($allowed)) {
                        // No whitelisted recipients — redirect to fallback
                        $event->message->to($fallback);
                    }
                    // If any whitelisted, send to original recipients
                });
            }
        }

        // Load-balance outgoing mail across providers. MessageSending fires
        // from inside Mailer::send(), on a mailer instance already resolved
        // (and transport already bound) from whatever config::mail.default
        // was when THIS send started — so recording must read that value
        // first, before configureForNext() changes it for the send after
        // this one. Recording the freshly-picked provider instead (the
        // order this used to run in) mislabeled every send as the next
        // one's provider, one step ahead of what actually carried it.
        Event::listen(MessageSending::class, function () {
            MailBalancer::recordSend(MailBalancer::currentProviderLabel());
            MailBalancer::configureForNext();
        });

        // Brevo's API can accept a send and only reject it later (e.g.
        // unverified sender domain) — invisible to the synchronous response
        // that made every such send log as "forwarded" (see incident of
        // 2026-12-16). Stash the messageId Brevo assigned (so callers can
        // log it on their EmailLog row the same way they already log
        // lastProvider()) and schedule a delayed re-check against Brevo's
        // own events API once it's actually had time to validate the send —
        // carrying along what the message actually said, so a confirmed
        // rejection can be retried on a different provider instead of just
        // reported.
        Event::listen(MessageSent::class, function (MessageSent $event): void {
            if (MailBalancer::lastProvider() !== 'brevo') {
                MailBalancer::recordMessageId(null);

                return;
            }

            $id = $event->sent->getMessageId();
            MailBalancer::recordMessageId($id ?: null);

            if (! $id) {
                return;
            }

            $message = $event->message;
            $to = collect($message->getTo())->map(fn ($a) => ['address' => $a->getAddress(), 'name' => $a->getName() ?: null])->all();
            $from = collect($message->getFrom())->map(fn ($a) => ['address' => $a->getAddress(), 'name' => $a->getName() ?: null])->first();
            $replyTo = collect($message->getReplyTo())->map(fn ($a) => $a->getAddress())->first();

            VerifyBrevoDelivery::dispatch(
                $id,
                $to,
                $from,
                $replyTo,
                $message->getSubject() ?? '',
                $message->getHtmlBody() ?: ''
            )->delay(now()->addMinutes(2));
        });

        // Default Reply-To (admin/settings → Technical → Email & Forwarding)
        // — only when the send didn't already set its own (e.g. inbound
        // forwarding replies to the original sender). Applied per-send via
        // the event, not merged into config at boot, so it takes effect
        // immediately even inside a long-running Horizon worker.
        Event::listen(MessageSending::class, function (MessageSending $event) {
            if (empty($event->message->getReplyTo()) && $replyTo = ThemeSetting::get('mail_reply_to')) {
                $event->message->replyTo($replyTo);
            }
        });

        // Record notification-channel mail (password reset, email verification,
        // …) in email_log so it shows on /admin/email. Feature paths that send
        // bulk / newsletter / vote / contact mail already write their own
        // EmailLog row and carry no __laravel_notification marker, so they are
        // skipped here — otherwise every such send would be logged twice.
        // Staging has its own capture (StagingMailServiceProvider); a logging
        // failure must never break the actual send.
        if (! config('app.staging_mode')) {
            Event::listen(MessageSent::class, function (MessageSent $event): void {
                try {
                    if (! isset($event->data['__laravel_notification'])) {
                        return;
                    }

                    $message = $event->message;
                    $to = collect($message->getTo())->map(fn ($a) => $a->getAddress())->implode(', ');
                    if ($to === '') {
                        return;
                    }

                    EmailLog::create([
                        'to_email' => $to,
                        'subject' => $message->getSubject() ?: '(no subject)',
                        'body' => $message->getHtmlBody() ?: $message->getTextBody() ?: '',
                        'from_email' => collect($message->getFrom())->map(fn ($a) => $a->getAddress())->first(),
                        'from_name' => collect($message->getFrom())->map(fn ($a) => $a->getName())->first() ?: null,
                        'status' => 'sent',
                        'direction' => 'outbound',
                        'provider' => MailBalancer::lastProvider(),
                        'provider_message_id' => MailBalancer::lastMessageId(),
                    ]);
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }

        // @icon('🤿') — outputs emoji only when icons are enabled for current user
        Blade::directive('icon', function (string $expression) {
            return "<?php echo \App\Helpers\IconHelper::render({$expression}); ?>";
        });

        // @money($amount) — the club's LU/FR convention (comma decimal, space
        // thousands), instead of number_format($x, 2, ',', ' ') spelled out
        // in each view.
        Blade::directive('money', function (string $expression) {
            return "<?php echo \App\Helpers\MoneyFormatter::format({$expression}); ?>";
        });

        // @localdate($datetime, $format) — renders in config('club.timezone')
        // instead of a bare ->format() call, which renders in app.timezone
        // (UTC, as stored) and is off by the current UTC offset.
        Blade::directive('localdate', function (string $expression) {
            return "<?php echo \App\Helpers\LocalDateFormatter::format({$expression}); ?>";
        });
    }
}
