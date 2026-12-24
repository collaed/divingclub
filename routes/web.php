<?php

use App\Helpers\LocaleHelper;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\EquipmentController;
use App\Http\Controllers\Admin\FederationController;
use App\Http\Controllers\Admin\LicenceScanController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\NewsletterController;
use App\Http\Controllers\Admin\PartnershipController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SocialAuthController;
use App\Http\Controllers\BuddyController;
use App\Http\Controllers\CalendarFeedController;
use App\Http\Controllers\ClassifiedController;
use App\Http\Controllers\CommentController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactMemberController;
use App\Http\Controllers\DiveDataController;
use App\Http\Controllers\DiveGroupController;
use App\Http\Controllers\DocumentBrowserController;
use App\Http\Controllers\DuesCalculatorController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\FamilyController;
use App\Http\Controllers\GdprController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\InstructorAvailabilityController;
use App\Http\Controllers\KanbanController;
use App\Http\Controllers\MailListUnsubscribeController;
use App\Http\Controllers\MembersDirectoryController;
use App\Http\Controllers\ProfileAvatarController;
use App\Http\Controllers\ProfileCertificationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileDocumentController;
use App\Http\Controllers\ProfileEmailController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\StagingMailController;
use App\Http\Controllers\TrackedDocumentController;
use App\Http\Controllers\TrialController;
use App\Http\Controllers\TripSettlementController;
use App\Http\Controllers\VoteGroupPublicController;
use App\Http\Controllers\VotePublicController;
use App\Http\Middleware\CheckLicense;
use App\Models\EventPhoto;
use App\Models\User;
use App\Models\UserEmail;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Route;

// Locale switch
Route::get('/locale/{locale}', function (string $locale) {
    if (in_array($locale, LocaleHelper::enabledLocales())) {
        session(['locale' => $locale]);
        if (auth()->check()) {
            auth()->user()->update(['preferred_locale' => $locale]);
            auth()->user()->detail?->update(['preferred_language' => $locale]);
        }
    }

    return back();
})->name('locale.switch');

// Install wizard (only accessible when DB is empty)
Route::get('/install', [InstallController::class, 'index'])->name('install.index');
Route::post('/install', [InstallController::class, 'run'])->name('install.run');

// Public
Route::get('/health', HealthController::class)->name('health');
Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/home2', [HomeController::class, 'index2'])->name('home2');
Route::get('/home3', [HomeController::class, 'index3'])->name('home3');
Route::get('/home4', [HomeController::class, 'index4'])->name('home4');
Route::get('/article/{slug}', [HomeController::class, 'showArticle'])->name('article.show');
Route::view('/legal/privacy', 'legal.privacy')->name('privacy');
Route::view('/legal/terms', 'legal.terms')->name('terms');
Route::get('/trial', [TrialController::class, 'show'])->name('trial.show');
Route::post('/trial', [TrialController::class, 'store'])->middleware('throttle:3,1')->name('trial.store');
Route::get('/dues', [DuesCalculatorController::class, 'show'])->name('dues.show');
Route::post('/dues/calculate', [DuesCalculatorController::class, 'calculate'])->name('dues.calculate');
// The calculate view renders directly on POST (no redirect), so the browser
// stays on this URL; a GET here (back() from the locale switcher, a refresh,
// a bookmark) would otherwise 405 — send it to the calculator instead.
Route::get('/dues/calculate', fn () => redirect()->route('dues.show'));
Route::post('/dues/commit', [DuesCalculatorController::class, 'commit'])->middleware('auth')->name('dues.commit');
Route::get('/cotisation', fn () => redirect()->route('dues.show'))->name('cotisation');
Route::get('/calendar.ics', [CalendarFeedController::class, 'ical'])->name('calendar.ics');
Route::get('/contact', fn () => view('contact'))->name('contact');
Route::post('/contact', [ContactController::class, 'send'])->middleware('throttle:5,1')->name('contact.send');

// Per-recipient tracked document link (records the open, then serves the PDF)
Route::get('/d/{token}', [TrackedDocumentController::class, 'open'])->middleware('throttle:30,1')->name('tracked-doc.open');

// Secondary-email verification link (mailed on add — see ProfileEmailController::add()).
// Public/token-based like the tracked-document link above: whoever holds the
// link proves ownership of the inbox, no active session required.
Route::get('/profile/email/verify/{token}', [ProfileEmailController::class, 'verify'])->middleware('throttle:30,1')->name('profile.email.verify');

// Mail-list contact unsubscribe link (see MailAliasService::unsubscribeFooterHtml()).
// Public/token-based like the two links above: one click, no login.
Route::get('/unsubscribe/{token}', [MailListUnsubscribeController::class, 'show'])->middleware('throttle:30,1')->name('mail-list.unsubscribe');

// Guest auth
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->middleware(CheckLicense::class)->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware([CheckLicense::class, 'throttle:5,1']);
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:5,1');

    // Password reset
    Route::get('/forgot-password', fn () => view('auth.forgot-password'))->name('password.request');
    Route::post('/forgot-password', function (Request $request) {
        $request->validate(['email' => 'required|email']);
        Log::info('Password reset requested', ['email' => $request->email, 'ip' => $request->ip()]);
        DB::table('password_reset_requests')->insert([
            'email' => $request->email,
            'ip_address' => $request->ip(),
            'requested_at' => now(),
        ]);
        Password::sendResetLink(['email' => $request->email]);

        return back()->with('success', __('Reset link sent if the email exists.'));
    })->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', fn ($token) => view('auth.reset-password', ['token' => $token]))->name('password.reset');
    Route::post('/reset-password', function (Request $request) {
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|confirmed|min:8',
        ]);
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill(['password' => $password])->save();
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('success', __('Password reset!'))
            : back()->withErrors(['email' => __($status)]);
    })->middleware('throttle:3,1')->name('password.update');
});

// EU Login (CAS) — must be before the {provider} wildcard

// OAuth
Route::get('/auth/{provider}/redirect', [SocialAuthController::class, 'redirect'])->name('auth.social.redirect');
Route::get('/auth/{provider}/callback', [SocialAuthController::class, 'callback'])->name('auth.social.callback');
Route::post('/auth/social/confirm-link', [SocialAuthController::class, 'confirmLink'])->middleware('auth')->name('auth.social.confirm-link');
Route::post('/auth/social/dismiss-link', [SocialAuthController::class, 'dismissLink'])->middleware('auth')->name('auth.social.dismiss-link');
Route::get('/auth/social/choose', [SocialAuthController::class, 'choose'])->name('auth.social.choose');
Route::post('/auth/social/link-existing', [SocialAuthController::class, 'linkExisting'])->name('auth.social.link-existing');
Route::post('/auth/social/create-new', [SocialAuthController::class, 'createNew'])->name('auth.social.create-new');

// Email verification
Route::middleware('auth')->group(function () {
    Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])->name('push.subscribe');
    Route::post('/push/unsubscribe', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');

    Route::get('/email/verify', fn () => view('auth.verify-email'))->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();
        // Also mark user_emails as verified
        UserEmail::where('user_id', $request->user()->id)
            ->where('email', $request->user()->primary_email)
            ->update(['is_verified' => true]);

        return redirect()->route('profile.show')->with('success', __('Email verified!'));
    })->middleware('signed')->name('verification.verify');
    Route::post('/email/verification-notification', function (Request $request) {
        $request->user()->sendEmailVerificationNotification();

        return back()->with('success', __('Verification link sent!'));
    })->middleware('throttle:6,1')->name('verification.send');
});

// Logout
Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

// Password reset request (works for both guests and authenticated users)
Route::post('/request-password-reset', function (Request $request) {
    $request->validate(['email' => 'required|email']);
    Log::info('Password reset requested', ['email' => $request->email, 'ip' => $request->ip()]);
    DB::table('password_reset_requests')->insert([
        'email' => $request->email,
        'ip_address' => $request->ip(),
        'requested_at' => now(),
    ]);
    Password::sendResetLink(['email' => $request->email]);

    return back()->with('success', __('Reset link sent if the email exists.'));
})->middleware('throttle:5,1')->name('password.request.send');

// Authenticated + verified routes
Route::middleware(['auth', 'verified.email'])->group(function () {
    // Profile
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::post('/profile/info', [ProfileController::class, 'updateInfo'])->name('profile.update.info');
    Route::post('/profile/private', [ProfileController::class, 'updatePrivate'])->name('profile.update.private');
    Route::post('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.update.password');
    Route::post('/profile/diving', [ProfileController::class, 'updateDiving'])->name('profile.update.diving');
    Route::post('/profile/federation-key/{licence}', [ProfileController::class, 'updateFederationKey'])->name('profile.update.federation-key');
    Route::post('/profile/licence/{licence}', [ProfileController::class, 'updateLicence'])->name('profile.update.licence');
    Route::post('/profile/{user}/licence', [ProfileController::class, 'storeLicence'])->name('profile.store.licence');
    Route::get('/profile/licence/{licence}/scan', [ProfileController::class, 'licenceScanImage'])->name('profile.licence.scan');
    Route::post('/profile/language', [ProfileController::class, 'updateLanguage'])->name('profile.update.language');
    Route::post('/profile/{user}/equipment-sizing', [ProfileController::class, 'updateEquipmentSizing'])->name('profile.update-equipment');
    Route::post('/profile/document', [ProfileDocumentController::class, 'upload'])->name('profile.document.upload');
    Route::get('/profile/document/{document}', [ProfileDocumentController::class, 'download'])->name('profile.document.download');
    Route::get('/profile/document/{document}/view', [ProfileDocumentController::class, 'view'])->name('profile.document.view');
    Route::post('/profile/document/{document}/verify', [ProfileDocumentController::class, 'verify'])->name('profile.document.verify');
    Route::delete('/profile/document/{document}', [ProfileDocumentController::class, 'destroy'])->name('profile.document.destroy');

    Route::post('/profile/avatar', [ProfileAvatarController::class, 'upload'])->name('profile.avatar.upload');
    Route::delete('/profile/avatar', [ProfileAvatarController::class, 'delete'])->name('profile.avatar.delete');

    // Family grouping (self-service)
    Route::post('/family/propose', [FamilyController::class, 'propose'])->name('family.propose');
    Route::post('/family/invites/{invite}/confirm', [FamilyController::class, 'confirm'])->name('family.confirm');
    Route::post('/family/invites/{invite}/decline', [FamilyController::class, 'decline'])->name('family.decline');
    Route::post('/family/leave', [FamilyController::class, 'leave'])->name('family.leave');

    // Certification levels
    Route::post('/profile/cert', [ProfileCertificationController::class, 'add'])->name('profile.cert.add');
    Route::put('/profile/cert/{certLevel}', [ProfileCertificationController::class, 'update'])->name('profile.cert.update');
    Route::post('/profile/cert/{certLevel}/primary', [ProfileCertificationController::class, 'setPrimary'])->name('profile.cert.primary');
    Route::delete('/profile/cert/{certLevel}', [ProfileCertificationController::class, 'remove'])->name('profile.cert.remove');

    // Members directory (visible to all authenticated users)
    Route::get('/members', [MembersDirectoryController::class, 'directory'])->name('members.directory');
    Route::get('/members/trombinoscope', [MembersDirectoryController::class, 'trombinoscope'])->name('members.trombinoscope');
    Route::get('/members/{user}/profile', [ProfileController::class, 'show'])->name('members.profile');

    // Contact member (no email exposed)
    Route::get('/members/{user}/contact', [ContactMemberController::class, 'create'])->name('contact.member');
    Route::post('/members/{user}/contact', [ContactMemberController::class, 'store'])->middleware('throttle:10,1')->name('contact.member.send');

    // Document browser (role-based visibility, upload for instructors/bureau)
    Route::get('/gallery', [DocumentBrowserController::class, 'gallery'])->name('gallery');
    Route::get('/photos/browse', function (Request $request) {
        // JSON feed for the landing-page mosaic. A browser that navigates here
        // directly (stale/shared link) gets the real gallery, not raw JSON.
        if ($request->header('Sec-Fetch-Dest') === 'document'
            || ($request->acceptsHtml() && ! $request->ajax() && ! $request->hasHeader('X-Requested-With'))) {
            return redirect()->route('gallery');
        }

        $user = auth()->user();
        $query = EventPhoto::where('approved', true)->where('gdpr_consent', true);

        if (! $user) {
            // Public: no faces only
            $query->where(fn ($q) => $q->where('has_faces', false)->orWhereNull('has_faces'));
        } else {
            // Authenticated: include own photos regardless of face detection
            $query->where(fn ($q) => $q
                ->where(fn ($q2) => $q2->where('has_faces', false)->orWhereNull('has_faces'))
                ->orWhere('uploaded_by', $user->id)
            );
        }

        $photos = $query->orderByDesc('quality_score')->limit(100)
            ->get()->map(fn ($p) => asset('storage/'.$p->path));

        return response()->json($photos);
    })->name('photos.browse');
    Route::get('/gallery/{event}', [DocumentBrowserController::class, 'galleryEvent'])->name('gallery.event');
    Route::post('/gallery/{event}/upload', [DocumentBrowserController::class, 'galleryUpload'])->name('gallery.upload');
    Route::get('/documents', [DocumentBrowserController::class, 'index'])->name('documents.index');
    Route::get('/documents/{file}/download', [DocumentBrowserController::class, 'download'])->name('documents.download');
    Route::get('/documents/{file}/thumb', [DocumentBrowserController::class, 'thumb'])->name('documents.thumb');
    Route::post('/documents/upload', [DocumentBrowserController::class, 'upload'])->name('documents.upload');
    Route::post('/documents/folder', [DocumentBrowserController::class, 'createFolder'])->name('documents.create-folder');
    Route::put('/documents/{file}', [DocumentBrowserController::class, 'updateFile'])->name('documents.update');
    Route::delete('/documents/{file}', [DocumentBrowserController::class, 'destroy'])->name('documents.destroy');

    // GDPR
    Route::get('/privacy', [GdprController::class, 'consents'])->name('gdpr.consents');
    Route::post('/privacy/consent', [GdprController::class, 'updateConsent'])->name('gdpr.consent');
    Route::get('/privacy/export', [GdprController::class, 'exportData'])->name('gdpr.export');
    Route::get('/privacy/erasure', [GdprController::class, 'requestErasure'])->name('gdpr.erasure');
    Route::post('/privacy/erasure', [GdprController::class, 'confirmErasure'])->name('gdpr.erasure.confirm');

    // QR Codes
    Route::get('/qr/vcard', [QrCodeController::class, 'vcard'])->name('qr.vcard');
    Route::get('/qr/federation/{licence}', [QrCodeController::class, 'federation'])->name('qr.federation');

    // Email management
    Route::post('/profile/email', [ProfileEmailController::class, 'add'])->name('profile.email.add');
    Route::post('/profile/email/{email}/resend', [ProfileEmailController::class, 'resend'])->name('profile.email.resend');
    Route::post('/profile/email/{email}/primary', [ProfileEmailController::class, 'setPrimary'])->name('profile.email.primary');
    Route::delete('/profile/email/{email}', [ProfileEmailController::class, 'delete'])->name('profile.email.delete');
    Route::post('/profile/email/{email}/toggle-mail', [ProfileEmailController::class, 'toggleReceiveMail'])->name('profile.email.toggle-mail');

    // Events (calendar visible to all authenticated users)
    Route::get('/events', [EventController::class, 'index'])->name('events.index');

    // Classifieds (any member can post)
    Route::get('/classifieds', [ClassifiedController::class, 'index'])->name('classifieds.index');

    // Looking for Buddies
    Route::get('/buddies', [BuddyController::class, 'index'])->name('buddies.index');
    Route::post('/buddies', [BuddyController::class, 'store'])->name('buddies.store');
    Route::post('/buddies/{buddyRequest}/respond', [BuddyController::class, 'respond'])->name('buddies.respond');
    Route::post('/buddies/{buddyRequest}/close', [BuddyController::class, 'close'])->name('buddies.close');

    // Dive data import/export (UDDF + DAN DL7)
    Route::post('/dive-data/import-uddf', [DiveDataController::class, 'importUddf'])->name('dive-data.import-uddf');
    Route::get('/dive-data/export-uddf', [DiveDataController::class, 'exportUddf'])->name('dive-data.export-uddf');

    // Kanban board of actions extracted from compte-rendus — any bureau role.
    Route::middleware('role:bureau_master,bureau_finance,bureau_technical')->group(function () {
        Route::get('/kanban', [KanbanController::class, 'index'])->name('kanban.index');
        Route::post('/kanban', [KanbanController::class, 'store'])->name('kanban.store');
        Route::post('/kanban/{card}/status', [KanbanController::class, 'updateStatus'])->name('kanban.status');
        Route::post('/kanban/{card}/discard', [KanbanController::class, 'discard'])->name('kanban.discard');
        Route::post('/kanban/{card}/comments', [KanbanController::class, 'storeComment'])->name('kanban.comments.store');
    });

    // Instructor Availability (read-only for all members, editable for instructors/bureau)
    Route::get('/availability', [InstructorAvailabilityController::class, 'index'])->name('availability.index');
    Route::middleware('role:bureau_master,bureau_finance,bureau_technical,instructor,instructor_apnea')->group(function () {
        Route::post('/availability/toggle', [InstructorAvailabilityController::class, 'toggle'])->name('availability.toggle');
    });
    // Bureau-only: stamp another instructor onto sessions (bulk registration UI)
    Route::middleware('role:bureau_master,bureau_finance,bureau_technical')->group(function () {
        Route::post('/availability/toggle-for', [InstructorAvailabilityController::class, 'toggleFor'])->name('availability.toggle-for');
    });

    // Newsletter approval (all bureau roles)
    Route::middleware('role:bureau_master,bureau_finance,bureau_technical')->prefix('admin')->name('admin.')->group(function () {
        Route::get('newsletters/{newsletter}/review', [NewsletterController::class, 'show'])->name('newsletters.review');
        Route::post('newsletters/{newsletter}/approve', [NewsletterController::class, 'approve'])->name('newsletters.approve');
    });
    Route::get('/classifieds/create', [ClassifiedController::class, 'create'])->name('classifieds.create');
    Route::post('/classifieds', [ClassifiedController::class, 'store'])->name('classifieds.store');
    Route::get('/classifieds/{article}/edit', [ClassifiedController::class, 'edit'])->name('classifieds.edit');
    Route::put('/classifieds/{article}', [ClassifiedController::class, 'update'])->name('classifieds.update');
    Route::post('/classifieds/{article}/extend', [ClassifiedController::class, 'extend'])->name('classifieds.extend');
    Route::delete('/classifieds/{article}', [ClassifiedController::class, 'destroy'])->name('classifieds.destroy');

    // Article comments
    Route::post('/articles/{article}/comments', [CommentController::class, 'store'])->name('comments.store');
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy'])->name('comments.destroy');
    Route::get('/events/create', [EventController::class, 'create'])->name('events.create');
    Route::post('/events', [EventController::class, 'store'])->name('events.store');
    Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
    Route::get('/events/{event}/edit', [EventController::class, 'edit'])->name('events.edit');
    Route::put('/events/{event}', [EventController::class, 'update'])->name('events.update');
    Route::post('/events/{event}/disable-payment', [EventController::class, 'disablePayment'])->name('events.disable-payment');
    Route::get('/events/{event}/participants/export', [EventController::class, 'exportParticipants'])->name('events.participants.export');
    Route::post('/events/{event}/register', [EventController::class, 'register'])->middleware('throttle:10,1')->name('events.register');
    Route::post('/events/{event}/cancel-registration', [EventController::class, 'cancelRegistration'])->middleware('throttle:10,1')->name('events.cancel-registration');
    Route::post('/events/{event}/update-comment', [EventController::class, 'updateComment'])->name('events.update-comment');
    Route::post('/events/{event}/recheck-licence', [EventController::class, 'recheckLicence'])->name('events.recheck-licence');
    Route::post('/events/{event}/gear', [EventController::class, 'updateGear'])->name('events.gear');
    Route::post('/events/{event}/cancel', [EventController::class, 'cancel'])->name('events.cancel');
    Route::post('/events/{event}/uncancel', [EventController::class, 'uncancel'])->name('events.uncancel');
    Route::post('/events/{event}/photos', [EventController::class, 'uploadPhoto'])->name('events.photo.upload');
    Route::delete('/events/{event}/photos/{photo}', [EventController::class, 'deletePhoto'])->name('events.photo.delete');

    // Dive groups (palanquées) — Dive Group Planner, still being built, its own
    // permission so it isn't visible to everyone yet.
    Route::middleware('can:manage dive groups')->group(function () {
        Route::get('/events/{event}/dive-groups', [DiveGroupController::class, 'index'])->name('events.dive-groups');
        Route::post('/events/{event}/dive-groups', [DiveGroupController::class, 'store'])->name('events.dive-groups.store');
        Route::post('/dive-groups/{group}/members', [DiveGroupController::class, 'addMember'])->name('dive-groups.add-member');
        Route::delete('/dive-group-members/{member}', [DiveGroupController::class, 'removeMember'])->name('dive-groups.remove-member');
        Route::post('/dive-group-members/{member}/toggle-leader', [DiveGroupController::class, 'toggleLeader'])->name('dive-groups.toggle-leader');
        Route::delete('/dive-groups/{group}', [DiveGroupController::class, 'destroy'])->name('dive-groups.destroy');
        Route::get('/events/{event}/dive-groups/validate', [DiveGroupController::class, 'validateGroups'])->name('events.dive-groups.validate');
        Route::get('/events/{event}/dive-groups/propose', [DiveGroupController::class, 'propose'])->name('events.dive-groups.propose');
        Route::post('/events/{event}/dive-groups/apply-proposal', [DiveGroupController::class, 'applyProposal'])->name('events.dive-groups.apply-proposal');
        Route::get('/events/{event}/dive-groups/suggest-swaps', [DiveGroupController::class, 'suggestSwaps'])->name('events.dive-groups.suggest-swaps');
        Route::get('/events/{event}/dive-groups/print', [DiveGroupController::class, 'printFiche'])->name('events.dive-groups.print');
        Route::get('/events/{event}/dive-groups/print.xlsx', [DiveGroupController::class, 'printFicheExcel'])->name('events.dive-groups.print-excel');
    });

    // Trip settlement
    Route::get('/events/{event}/settlement', [TripSettlementController::class, 'show'])->name('events.settlement');
    Route::post('/events/{event}/settlement/receipts', [TripSettlementController::class, 'storeReceipt'])->name('events.settlement.store-receipt');
    Route::delete('/events/{event}/settlement/receipts/{receipt}', [TripSettlementController::class, 'deleteReceipt'])->name('events.settlement.delete-receipt');
    Route::get('/events/{event}/settlement/receipts/{receipt}/image', [TripSettlementController::class, 'receiptImage'])->name('events.settlement.receipt-image');
    Route::get('/events/{event}/settlement/manage', [TripSettlementController::class, 'manage'])->name('events.settlement.manage');
    Route::post('/events/{event}/settlement/receipts/{receipt}/approve', [TripSettlementController::class, 'approveReceipt'])->name('events.settlement.approve');
    Route::post('/events/{event}/settlement/receipts/{receipt}/reject', [TripSettlementController::class, 'rejectReceipt'])->name('events.settlement.reject');
    Route::post('/events/{event}/settlement/bureau-receipt', [TripSettlementController::class, 'bureauReceipt'])->name('events.settlement.bureau-receipt');
    Route::post('/events/{event}/settlement/update-vans', [TripSettlementController::class, 'updateVans'])->name('events.settlement.update-vans');
    Route::post('/events/{event}/settlement/participants/{participant}', [TripSettlementController::class, 'updateParticipant'])->name('events.settlement.update-participant');
    Route::post('/events/{event}/settlement/update-day-rate', [TripSettlementController::class, 'updateDayRate'])->name('events.settlement.update-day-rate');
    Route::put('/events/{event}/settlement/receipts/{receipt}', [TripSettlementController::class, 'updateReceipt'])->name('events.settlement.update-receipt');
    Route::delete('/events/{event}/settlement/receipts/{receipt}/destroy', [TripSettlementController::class, 'destroyReceipt'])->name('events.settlement.destroy-receipt');
    Route::post('/events/{event}/settlement/close', [TripSettlementController::class, 'closeLedger'])->name('events.settlement.close');
    Route::post('/events/{event}/settlement/reopen', [TripSettlementController::class, 'reopenLedger'])->name('events.settlement.reopen');
    Route::get('/events/{event}/settlement/export', [TripSettlementController::class, 'export'])->name('events.settlement.export');
    Route::post('/events/{event}/settlement/update-dive-pricing', [TripSettlementController::class, 'updateDivePricing'])->name('events.settlement.update-dive-pricing');
    Route::post('/events/{event}/settlement/prepayment', [TripSettlementController::class, 'recordPrepayment'])->name('events.settlement.prepayment');
    Route::get('/events/{event}/settlement/breakdown', [TripSettlementController::class, 'breakdown'])->name('events.settlement.breakdown');

    // Stop impersonation (must be outside bureau_master group — user is impersonated)
    Route::get('/admin/stop-impersonation', [MemberController::class, 'stopImpersonation'])->name('admin.stop-impersonation');

    // Federations & certification levels — delegated area, permission-gated
    // (technical_dir + bureau_master), so it is NOT behind the bureau-role wall.
    Route::middleware('can:manage federations')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/federations', [FederationController::class, 'index'])->name('federations.index');
        Route::post('/federations', [FederationController::class, 'store'])->name('federations.store');
        Route::put('/federations', [FederationController::class, 'bulkUpdate'])->name('federations.bulk-update');
        Route::delete('/federations/{federation}', [FederationController::class, 'destroy'])->name('federations.destroy');
        Route::get('/federations/{federation}', [FederationController::class, 'show'])->name('federations.show');
        Route::post('/federations/{federation}/levels', [FederationController::class, 'storeLevel'])->name('federations.levels.store');
        Route::put('/federations/{federation}/levels', [FederationController::class, 'bulkUpdateLevels'])->name('federations.levels.bulk-update');
        Route::delete('/federations/{federation}/levels/{level}', [FederationController::class, 'destroyLevel'])->name('federations.levels.destroy');

        Route::get('/licence-scans', [LicenceScanController::class, 'index'])->name('licence-scans.index');
        Route::post('/licence-scans', [LicenceScanController::class, 'store'])->name('licence-scans.store');
        Route::get('/licence-scans/{licenceScan}/image', [LicenceScanController::class, 'image'])->name('licence-scans.image');
        Route::post('/licence-scans/{licenceScan}/assign', [LicenceScanController::class, 'assign'])->name('licence-scans.assign');
        Route::delete('/licence-scans/{licenceScan}', [LicenceScanController::class, 'destroy'])->name('licence-scans.destroy');
    });

    // Equipment / gear — delegated area (technical_dir + bureau), permission-gated.
    Route::middleware('can:manage equipment')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/equipment', [EquipmentController::class, 'index'])->name('equipment.index');
        Route::get('/equipment/create', [EquipmentController::class, 'create'])->name('equipment.create');
        Route::post('/equipment', [EquipmentController::class, 'store'])->name('equipment.store');
        Route::get('/equipment/{equipment}', [EquipmentController::class, 'show'])->name('equipment.show');
        Route::put('/equipment/{equipment}', [EquipmentController::class, 'update'])->name('equipment.update');
        Route::post('/equipment/{equipment}/loan', [EquipmentController::class, 'loan'])->name('equipment.loan');
        Route::post('/equipment/quick-loan', [EquipmentController::class, 'quickLoan'])->name('equipment.quick-loan');
        Route::post('/equipment/return/{loan}', [EquipmentController::class, 'returnLoan'])->name('equipment.return');
        Route::post('/equipment/batch-return', [EquipmentController::class, 'batchReturn'])->name('equipment.batch-return');
        Route::post('/equipment/maintenance/{maintenance}/complete', [EquipmentController::class, 'completeMaintenance'])->name('equipment.maintenance.complete');
    });

    // Site traffic analytics (built from the Caddy access log) — its own permission so it can be delegated.
    Route::middleware('can:view analytics')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
        Route::get('/analytics/ip/{ip}', [AnalyticsController::class, 'ip'])->name('analytics.ip');
        Route::get('/analytics/referrer/{host}', [AnalyticsController::class, 'referrer'])->name('analytics.referrer');
        Route::get('/analytics/uri', [AnalyticsController::class, 'uri'])->name('analytics.uri');
        Route::get('/analytics/menu-usage', [AnalyticsController::class, 'menuUsage'])->name('analytics.menu-usage');
    });

    // Club Partnerships — not open to the whole bureau yet, its own permission
    // so it can be delegated once the feature is ready.
    Route::middleware('can:manage partnerships')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/partnerships', [PartnershipController::class, 'index'])->name('partnerships.index');
        Route::get('/partnerships/create', [PartnershipController::class, 'create'])->name('partnerships.create');
        Route::post('/partnerships', [PartnershipController::class, 'store'])->name('partnerships.store');
        Route::delete('/partnerships/{partnership}', [PartnershipController::class, 'destroy'])->name('partnerships.destroy');
        Route::get('/partnerships/{partnership}/remote-events', [PartnershipController::class, 'remoteEvents'])->name('partnerships.remote-events');
        Route::get('/partnerships/registrations', [PartnershipController::class, 'registrations'])->name('partnerships.registrations');
        Route::post('/partnerships/registrations/{registration}/approve', [PartnershipController::class, 'approveRegistration'])->name('partnerships.registrations.approve');
        Route::post('/partnerships/registrations/{registration}/reject', [PartnershipController::class, 'rejectRegistration'])->name('partnerships.registrations.reject');
    });

    // Admin routes (all bureau roles)
    Route::middleware('role:bureau_master,bureau_finance,bureau_technical')->prefix('admin')->name('admin.')->group(
        base_path('routes/admin.php')
    );
});

// Offline page for PWA
Route::get('/offline', fn () => view('offline'))->name('offline');

// Staging mail viewer (only active when APP_ENV is not production)
if (app()->environment('local', 'staging', 'acceptance', 'testing')) {
    Route::prefix('staging-mail')->middleware('auth')->group(function () {
        Route::get('/', [StagingMailController::class, 'index'])->name('staging.mail.index');
        Route::get('/{mail}', [StagingMailController::class, 'show'])->name('staging.mail.show');
        Route::get('/{mail}/raw', [StagingMailController::class, 'raw'])->name('staging.mail.raw');
        Route::delete('/', [StagingMailController::class, 'clear'])->name('staging.mail.clear');
    });
}

// Public voting (token-based, no login required)
Route::get('/vote/{token}', [VotePublicController::class, 'show'])->name('vote.show');
Route::post('/vote/{token}', [VotePublicController::class, 'cast'])->middleware('throttle:10,1')->name('vote.cast');
Route::get('/vote-group/{token}', [VoteGroupPublicController::class, 'show'])->name('vote-group.show');
Route::post('/vote-group/{token}', [VoteGroupPublicController::class, 'cast'])->middleware('throttle:10,1')->name('vote-group.cast');
