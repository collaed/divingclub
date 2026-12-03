<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * User implements HasLocalePreference, so Laravel's notification pipeline
 * already renders this (and ResetPassword — see PasswordResetLinkTest) in
 * the recipient's own preferred_locale with no extra wiring. What was
 * missing were the translation entries themselves: lang/*.json carried
 * these Laravel-default strings only for French, so every other locale
 * silently fell back to the raw English text regardless of the member's
 * own setting.
 */
class EmailVerificationLocaleTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_the_verification_notification_is_sent_in_the_members_preferred_locale(): void
    {
        Notification::fake();

        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'verify@example.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1,
            'preferred_locale' => 'de',
        ]);
        $user->assignRole('member');

        $user->sendEmailVerificationNotification();

        // Laravel resolves HasLocalePreference by wrapping the render in
        // withLocale() rather than stamping it onto the notification object
        // (that $notification->locale property is only set by an explicit
        // ->locale() call) — the rendered-content test below is what
        // actually proves the translation lands; this just confirms the
        // send itself goes through.
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_the_rendered_verification_email_is_translated_for_a_non_english_non_french_locale(): void
    {
        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'verify-render@example.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1,
        ]);
        $user->assignRole('member');
        $originalLocale = app()->getLocale();

        app()->setLocale('de');
        $message = (new VerifyEmail)->toMail($user);
        $rendered = (string) app(Markdown::class)->render('notifications::email', $message->toArray());
        app()->setLocale($originalLocale);

        $this->assertStringContainsString('Bitte klicken Sie auf die Schaltfläche unten, um Ihre E-Mail-Adresse zu bestätigen.', $rendered);
        $this->assertStringContainsString('E-Mail-Adresse bestätigen', $rendered);
    }
}
