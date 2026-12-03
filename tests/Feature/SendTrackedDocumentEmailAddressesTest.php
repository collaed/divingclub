<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendTrackedDocumentEmail;
use App\Models\DocumentDispatch;
use App\Models\DocumentDispatchRecipient;
use App\Models\LibraryFile;
use App\Models\ThemeSetting;
use App\Models\User;
use App\Models\UserEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Concerns\SeedsRoles;
use Tests\TestCase;

/**
 * Exercises SendTrackedDocumentEmail::addressesFor() directly via reflection
 * — the job's real handle() forwards to whatever Mail::default the
 * app-wide MailBalancer listener picks (see AppServiceProvider), which
 * bypasses the test mailer, so asserting on an actual send isn't reliable
 * here. The address-gathering logic is what this test guards.
 */
#[Group('p1')]
class SendTrackedDocumentEmailAddressesTest extends TestCase
{
    use RefreshDatabase;
    use SeedsRoles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_includes_primary_and_verified_receive_mail_addresses_only(): void
    {
        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'primary@x.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1, 'email_verified_at' => now(),
        ]);
        $user->assignRole('member');

        // Opted in: verified + "communicate here as well".
        UserEmail::create(['user_id' => $user->id, 'email' => 'Secondary.Opted-In@x.com', 'is_verified' => true, 'receive_mail' => true]);
        // Verified but opted out of mail.
        UserEmail::create(['user_id' => $user->id, 'email' => 'verified-no-mail@x.com', 'is_verified' => true, 'receive_mail' => false]);
        // Opted in but never verified — must not receive club mail at an unconfirmed address.
        UserEmail::create(['user_id' => $user->id, 'email' => 'unverified-opted-in@x.com', 'is_verified' => false, 'receive_mail' => true]);

        $file = LibraryFile::create([
            'filename' => 'f.pdf', 'original_name' => 'F.pdf', 'path' => 'lib/f.pdf',
            'mime_type' => 'application/pdf', 'size' => 10, 'visibility' => 'members',
            'uploaded_by' => $user->id,
        ]);
        $dispatch = DocumentDispatch::create(['library_file_id' => $file->id, 'subject' => 'x', 'created_by' => null]);
        $recipient = DocumentDispatchRecipient::create([
            'dispatch_id' => $dispatch->id, 'user_id' => $user->id,
            'email' => 'primary@x.com', 'token' => str_repeat('a', 40),
        ])->load('user.emails');

        $job = new SendTrackedDocumentEmail($recipient->id);
        $method = new \ReflectionMethod(SendTrackedDocumentEmail::class, 'addressesFor');
        $method->setAccessible(true);
        $addresses = $method->invoke($job, $recipient);

        sort($addresses);
        $this->assertSame(['primary@x.com', 'secondary.opted-in@x.com'], $addresses);
    }

    /**
     * A tracked document is sent from a real, monitored inbox (CLUB_CONTACT_EMAIL)
     * rather than the app-wide MAIL_FROM_ADDRESS default, which is an alias
     * mailbox meant for inbound routing, not one a recipient's reply would reach.
     */
    public function test_sends_from_the_club_contact_address_not_the_app_default(): void
    {
        config(['club.contact_email' => 'info@clubcep.eu', 'mail.from.name' => 'CEP']);

        $job = new SendTrackedDocumentEmail(1);
        $method = new \ReflectionMethod(SendTrackedDocumentEmail::class, 'fromAddress');
        $method->setAccessible(true);

        $this->assertSame(['info@clubcep.eu', 'CEP'], $method->invoke($job));
    }

    /** An admin-configured override (admin/settings → Club Identity / Email & Forwarding) wins over the .env defaults. */
    public function test_an_admin_configured_override_takes_precedence(): void
    {
        config(['club.contact_email' => 'info@clubcep.eu', 'mail.from.name' => 'CEP']);
        ThemeSetting::set('club_email', 'overridden@clubcep.eu');
        ThemeSetting::set('mail_from_name', 'Overridden Name');

        $job = new SendTrackedDocumentEmail(1);
        $method = new \ReflectionMethod(SendTrackedDocumentEmail::class, 'fromAddress');
        $method->setAccessible(true);

        $this->assertSame(['overridden@clubcep.eu', 'Overridden Name'], $method->invoke($job));
    }

    /**
     * The boilerplate email wording (button label, "personal link" note)
     * must follow the recipient's own profile language, same field
     * outgoing newsletters and the password reset email already key off —
     * not whatever locale the queue worker happened to be in.
     */
    public function test_recipient_locale_follows_the_users_preferred_locale(): void
    {
        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'primary@x.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1, 'email_verified_at' => now(),
            'preferred_locale' => 'es',
        ]);
        $user->assignRole('member');

        $file = LibraryFile::create([
            'filename' => 'f.pdf', 'original_name' => 'F.pdf', 'path' => 'lib/f.pdf',
            'mime_type' => 'application/pdf', 'size' => 10, 'visibility' => 'members',
            'uploaded_by' => $user->id,
        ]);
        $dispatch = DocumentDispatch::create(['library_file_id' => $file->id, 'subject' => 'x', 'created_by' => null]);
        $recipient = DocumentDispatchRecipient::create([
            'dispatch_id' => $dispatch->id, 'user_id' => $user->id,
            'email' => 'primary@x.com', 'token' => str_repeat('a', 40),
        ])->load('user');

        $job = new SendTrackedDocumentEmail($recipient->id);
        $method = new \ReflectionMethod(SendTrackedDocumentEmail::class, 'recipientLocale');
        $method->setAccessible(true);

        $this->assertSame('es', $method->invoke($job, $recipient));
    }

    /** A non-member recipient (no user account at all) has no profile to read a language from. */
    public function test_recipient_locale_falls_back_to_french_with_no_user_account(): void
    {
        $uploader = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'uploader@x.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1, 'email_verified_at' => now(),
        ]);
        $file = LibraryFile::create([
            'filename' => 'f.pdf', 'original_name' => 'F.pdf', 'path' => 'lib/f.pdf',
            'mime_type' => 'application/pdf', 'size' => 10, 'visibility' => 'members',
            'uploaded_by' => $uploader->id,
        ]);
        $dispatch = DocumentDispatch::create(['library_file_id' => $file->id, 'subject' => 'x', 'created_by' => null]);
        $recipient = DocumentDispatchRecipient::create([
            'dispatch_id' => $dispatch->id, 'user_id' => null,
            'email' => 'guest@x.com', 'token' => str_repeat('b', 40),
        ]);

        $job = new SendTrackedDocumentEmail($recipient->id);
        $method = new \ReflectionMethod(SendTrackedDocumentEmail::class, 'recipientLocale');
        $method->setAccessible(true);

        $this->assertSame('fr', $method->invoke($job, $recipient));
    }

    /**
     * The locale switch must not leak past this one job — a queue worker is
     * a long-lived process shared with whatever recipient's job runs next.
     */
    public function test_handle_restores_the_apps_previous_locale_afterwards(): void
    {
        Mail::fake();
        $user = User::create([
            'username' => 'm'.uniqid(), 'primary_email' => 'primary@x.com',
            'password' => 'Password1', 'role_id' => 2, 'status_id' => 1, 'email_verified_at' => now(),
            'preferred_locale' => 'de',
        ]);
        $user->assignRole('member');
        $file = LibraryFile::create([
            'filename' => 'f.pdf', 'original_name' => 'F.pdf', 'path' => 'lib/f.pdf',
            'mime_type' => 'application/pdf', 'size' => 10, 'visibility' => 'members',
            'uploaded_by' => $user->id,
        ]);
        $dispatch = DocumentDispatch::create(['library_file_id' => $file->id, 'subject' => 'x', 'created_by' => null]);
        $recipient = DocumentDispatchRecipient::create([
            'dispatch_id' => $dispatch->id, 'user_id' => $user->id,
            'email' => 'primary@x.com', 'token' => str_repeat('a', 40),
        ]);

        app()->setLocale('pt');
        (new SendTrackedDocumentEmail($recipient->id))->handle();

        $this->assertSame('pt', app()->getLocale());
        $this->assertNotNull($recipient->fresh()->sent_at);
    }
}
