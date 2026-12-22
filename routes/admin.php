<?php

use App\Http\Controllers\Admin\AnnualReportController;
use App\Http\Controllers\Admin\ArticleController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuditorController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DiveGroupRuleController;
use App\Http\Controllers\Admin\DiveSiteController;
use App\Http\Controllers\Admin\DocumentDispatchController;
use App\Http\Controllers\Admin\DocumentIntakeController;
use App\Http\Controllers\Admin\EmailController;
use App\Http\Controllers\Admin\EmailStatsController;
use App\Http\Controllers\Admin\EventAutomationRuleController;
use App\Http\Controllers\Admin\GuardianController;
use App\Http\Controllers\Admin\GuideController;
use App\Http\Controllers\Admin\LedgerController;
use App\Http\Controllers\Admin\LibraryController;
use App\Http\Controllers\Admin\LinkController;
use App\Http\Controllers\Admin\LoginHistoryController;
use App\Http\Controllers\Admin\MailAliasController;
use App\Http\Controllers\Admin\MailListContactController;
use App\Http\Controllers\Admin\MailRoutingController;
use App\Http\Controllers\Admin\MedicalExportController;
use App\Http\Controllers\Admin\MedicalReviewController;
use App\Http\Controllers\Admin\MemberController;
use App\Http\Controllers\Admin\MemberExportController;
use App\Http\Controllers\Admin\MenuItemController;
use App\Http\Controllers\Admin\NewsletterController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\RenewalController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\SeasonController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\ThumbnailController;
use App\Http\Controllers\Admin\TrashController;
use App\Http\Controllers\Admin\TrialRequestController;
use App\Http\Controllers\Admin\VoteController;
use App\Http\Controllers\Admin\VoteGroupController;
use App\Http\Controllers\DiveDataController;
use App\Http\Controllers\HomepageLayoutController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// Members management
Route::post('/homepage-layout', [HomepageLayoutController::class, 'saveLayout'])->name('homepage-layout.save');
Route::get('/export-dan', [DiveDataController::class, 'exportDan'])->name('export-dan');
Route::get('/members', [MemberController::class, 'index'])->name('members.index');
Route::get('/members/create', [MemberController::class, 'create'])->name('members.create');
Route::post('/members', [MemberController::class, 'store'])->name('members.store');
Route::get('/members/export', [MemberExportController::class, 'index'])->name('members.export');
Route::get('/members/export/download', [MemberExportController::class, 'download'])->name('members.export.download');

// Event automation rules — headcount / lifeguard checks evaluated when
// registrations close (see EventAutomationService, events:evaluate-automation)
Route::get('/event-automation-rules', [EventAutomationRuleController::class, 'index'])->name('event-automation-rules.index');
Route::post('/event-automation-rules', [EventAutomationRuleController::class, 'store'])->name('event-automation-rules.store');
Route::delete('/event-automation-rules/{eventAutomationRule}', [EventAutomationRuleController::class, 'destroy'])->name('event-automation-rules.destroy');

// Medical certificate review — actionable worklist (see admin dashboard link)
Route::get('/medical-review', [MedicalReviewController::class, 'index'])->name('medical-review.index');
Route::post('/medical-review/{document}/validate', [MedicalReviewController::class, 'validateCert'])->name('medical-review.validate');
Route::post('/medical-review/{document}/reject', [MedicalReviewController::class, 'reject'])->name('medical-review.reject');
Route::post('/medical-review-comments', [MedicalReviewController::class, 'storeComment'])->name('medical-review-comments.store');
Route::delete('/medical-review-comments/{medicalReviewComment}', [MedicalReviewController::class, 'destroyComment'])->name('medical-review-comments.destroy');
Route::match(['put', 'patch'], '/members/{user}/status', [MemberController::class, 'updateStatus'])->name('members.status.update');
Route::get('/members/{user}/profile', [ProfileController::class, 'show'])->name('profile.show');
Route::post('/members/{user}/info', [ProfileController::class, 'updateInfo'])->name('profile.update.info');
Route::post('/members/{user}/private', [ProfileController::class, 'updatePrivate'])->name('profile.update.private');
Route::post('/members/{user}/impersonate', [MemberController::class, 'impersonate'])->name('impersonate');
Route::post('/members/{user}/send-reset', [MemberController::class, 'sendReset'])->name('send-reset');
Route::post('/members/{user}/personal-alias', [MemberController::class, 'activatePersonalAlias'])->name('members.personal-alias.activate');
Route::delete('/members/{user}', [MemberController::class, 'archive'])->name('members.archive');

// Articles — "manage articles" only, narrower than the bureau wall this file
// is already wrapped in.
Route::middleware('can:manage articles')->group(function (): void {
    Route::resource('articles', ArticleController::class)->except('show');
    Route::post('articles/{article}/translate', [ArticleController::class, 'translate'])->name('articles.translate');
    Route::patch('articles/{article}/toggle-publish', [ArticleController::class, 'togglePublish'])->name('articles.toggle-publish');
    Route::post('articles/{article}/upload-image', [ArticleController::class, 'uploadImage'])->name('articles.upload-image');

    // Per-locale translation editing — {locale} is constrained (via a
    // route-local ->where(), NOT the global Route::pattern() — routes/web.php
    // already has its own unrelated /locale/{locale} language switcher, and a
    // global pattern would silently constrain that one too) to the codes
    // config/languages.php actually defines, so a bogus locale 404s instead
    // of reaching the controller.
    Route::get('articles/{article}/translations', [ArticleController::class, 'translations'])->name('articles.translations');
    $localePattern = implode('|', array_keys(config('languages', [])));
    Route::get('articles/{article}/translations/{locale}', [ArticleController::class, 'editTranslation'])->name('articles.translations.edit')->where('locale', $localePattern);
    Route::put('articles/{article}/translations/{locale}', [ArticleController::class, 'updateTranslation'])->name('articles.translations.update')->where('locale', $localePattern);
    Route::post('articles/{article}/translations/{locale}/regenerate', [ArticleController::class, 'regenerateTranslation'])->name('articles.translations.regenerate')->where('locale', $localePattern);
});
Route::resource('links', LinkController::class)->only(['index', 'store', 'destroy']);

// Navigation (main navbar dropdowns) — create/edit/delete all happen
// in-place on the index page via AJAX, so only these four actions exist.
Route::resource('menu-items', MenuItemController::class)->only(['index', 'store', 'update', 'destroy']);

// Newsletters — "send newsletters" only (bureau_master/bureau_technical),
// narrower than the bureau wall this file is already wrapped in. Does NOT
// cover newsletters.review/newsletters.approve (routes/web.php) — reviewing
// and approving a newsletter is deliberately open to the whole bureau as a
// 3-approval quorum check, separate from who may compose/send one.
Route::middleware('can:send newsletters')->group(function (): void {
    Route::resource('newsletters', NewsletterController::class)->except('show');
    Route::get('newsletters/{newsletter}', [NewsletterController::class, 'show'])->name('newsletters.show');
    Route::post('newsletters/{newsletter}/submit', [NewsletterController::class, 'submit'])->name('newsletters.submit');
    Route::post('newsletters/{newsletter}/withdraw', [NewsletterController::class, 'withdraw'])->name('newsletters.withdraw');
    Route::post('newsletters/{newsletter}/send', [NewsletterController::class, 'send'])->name('newsletters.send');
    Route::get('newsletters/{newsletter}/preview-email', [NewsletterController::class, 'preview'])->name('newsletters.preview-email');
    Route::get('newsletters/{newsletter}/test-send', [NewsletterController::class, 'testSend'])->name('newsletters.test-send');
});
Route::get('email-stats', [EmailStatsController::class, 'index'])->name('email-stats');

// Document Library
// The two /library/folder/... routes below must stay ABOVE the generic
// /library/{file}/... ones — Laravel matches in declaration order, and
// "folder" would otherwise implicitly bind as {file}'s ID, 404ing before
// ever reaching the intended folder-level action.
Route::get('/library', [LibraryController::class, 'index'])->name('library.index');
Route::post('/library/upload', [LibraryController::class, 'upload'])->name('library.upload');
Route::post('/library/folder/rename', [LibraryController::class, 'renameFolder'])->name('library.folder.rename');
Route::delete('/library/folder', [LibraryController::class, 'deleteFolder'])->name('library.folder.delete');
Route::put('/library/{file}', [LibraryController::class, 'update'])->name('library.update');
Route::delete('/library/{file}', [LibraryController::class, 'destroy'])->name('library.destroy');
Route::post('/library/bulk-delete', [LibraryController::class, 'bulkDelete'])->name('library.bulk-delete');
Route::get('/library/{file}/download', [LibraryController::class, 'download'])->name('library.download');
Route::get('/library/download-zip', [LibraryController::class, 'downloadZip'])->name('library.download-zip');
Route::get('/library/{file}/thumb', [ThumbnailController::class, 'show'])->name('library.thumb');
Route::post('/library/folder', [LibraryController::class, 'createFolder'])->name('library.create-folder');

// Audit Logs
Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
Route::get('/audit-logs/export', [AuditLogController::class, 'export'])->name('audit-logs.export');
Route::get('/audit-logs/{auditLog}', [AuditLogController::class, 'show'])->name('audit-logs.show');
Route::post('/audit-logs/purge', [AuditLogController::class, 'purge'])->name('audit-logs.purge');
Route::post('/audit-logs/retention', [AuditLogController::class, 'updateRetention'])->name('audit-logs.retention');

// Recycle bin (soft-deleted records + cancelled events)
Route::get('/trash', [TrashController::class, 'index'])->name('trash.index');
// Specific cancelled-event routes first — the generic {kind}/{id} routes below
// would otherwise swallow /trash/cancelled-event/{id}.
Route::post('/trash/cancelled-event/{event}/restore', [TrashController::class, 'restoreCancelledEvent'])->name('trash.cancelled-event.restore');
Route::delete('/trash/cancelled-event/{event}', [TrashController::class, 'trashCancelledEvent'])->name('trash.cancelled-event.trash');
Route::post('/trash/{kind}/{id}/restore', [TrashController::class, 'restore'])->name('trash.restore');
Route::delete('/trash/{kind}/{id}', [TrashController::class, 'forceDelete'])->name('trash.force-delete');

// Backups
Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
Route::post('/backups', [BackupController::class, 'create'])->name('backups.create');
Route::get('/backups/{filename}', [BackupController::class, 'show'])->name('backups.show')->where('filename', '.*\.(tar.gz|zip)');
Route::get('/backups/{filename}/download', [BackupController::class, 'download'])->name('backups.download')->where('filename', '.*\.(tar.gz|zip)');
Route::delete('/backups/{filename}', [BackupController::class, 'destroy'])->name('backups.destroy')->where('filename', '.*\.(tar.gz|zip)');

// Trial requests
Route::get('/trial-requests', [TrialRequestController::class, 'index'])->name('trial-requests.index');
Route::put('/trial-requests/{trialRequest}', [TrialRequestController::class, 'update'])->name('trial-requests.update');

// Guardians & Parental Consent
Route::get('/guardians', [GuardianController::class, 'index'])->name('guardians.index');
Route::post('/guardians/link', [GuardianController::class, 'linkGuardian'])->name('guardians.link');
Route::delete('/guardians/{link}', [GuardianController::class, 'unlinkGuardian'])->name('guardians.unlink');
Route::post('/guardians/consent', [GuardianController::class, 'storeConsent'])->name('guardians.consent');
Route::delete('/guardians/consent/{consent}', [GuardianController::class, 'revokeConsent'])->name('guardians.consent.revoke');
Route::get('/guardians/consent/{consent}/download', [GuardianController::class, 'downloadConsent'])->name('guardians.consent.download');

// Dive Sites + Dive Group Rules — "manage dive sites" only, narrower than
// the bureau wall this file is already wrapped in.
Route::middleware('can:manage dive sites')->group(function (): void {
    Route::get('/dive-sites', [DiveSiteController::class, 'index'])->name('dive-sites.index');
    Route::get('/dive-sites/create', [DiveSiteController::class, 'create'])->name('dive-sites.create');
    Route::post('/dive-sites', [DiveSiteController::class, 'store'])->name('dive-sites.store');
    Route::get('/dive-sites/{diveSite}/edit', [DiveSiteController::class, 'edit'])->name('dive-sites.edit');
    Route::put('/dive-sites/{diveSite}', [DiveSiteController::class, 'update'])->name('dive-sites.update');
    Route::delete('/dive-sites/{diveSite}', [DiveSiteController::class, 'destroy'])->name('dive-sites.destroy');

    Route::get('/dive-group-rules', [DiveGroupRuleController::class, 'index'])->name('dive-group-rules.index');
    Route::post('/dive-group-rules', [DiveGroupRuleController::class, 'store'])->name('dive-group-rules.store');
    Route::put('/dive-group-rules/{rule}', [DiveGroupRuleController::class, 'update'])->name('dive-group-rules.update');
    Route::delete('/dive-group-rules/{rule}', [DiveGroupRuleController::class, 'destroy'])->name('dive-group-rules.destroy');
});

// Annual Report
Route::get('/annual-report', [AnnualReportController::class, 'show'])->name('annual-report');

// Medical exports
Route::get('/medical-export', [MedicalExportController::class, 'exportList'])->name('medical-export');
Route::get('/medical-certificates', [MedicalExportController::class, 'downloadCertificates'])->name('medical-certificates');

// Seasons
// Seasons — "manage seasons" only, narrower than the bureau wall this file
// is already wrapped in.
Route::middleware('can:manage seasons')->group(function (): void {
    Route::get('/seasons', [SeasonController::class, 'index'])->name('seasons.index');
    Route::get('/seasons/create', [SeasonController::class, 'create'])->name('seasons.create');
    Route::post('/seasons', [SeasonController::class, 'store'])->name('seasons.store');
    Route::get('/seasons/{season}', [SeasonController::class, 'show'])->name('seasons.show');
    Route::delete('/seasons/{season}', [SeasonController::class, 'destroy'])->name('seasons.destroy');
    Route::post('/seasons/{season}/activate', [SeasonController::class, 'activate'])->name('seasons.activate');
    Route::post('/seasons/{season}/taper', [SeasonController::class, 'updateTaper'])->name('seasons.taper.update');
    Route::post('/seasons/{season}/minor-fee', [SeasonController::class, 'updateMinorFee'])->name('seasons.minor-fee.update');
    Route::post('/seasons/{season}/holidays', [SeasonController::class, 'storeHoliday'])->name('seasons.holiday.store');
    Route::delete('/seasons/holidays/{holiday}', [SeasonController::class, 'destroyHoliday'])->name('seasons.holiday.destroy');
    Route::post('/seasons/{season}/patterns', [SeasonController::class, 'storePattern'])->name('seasons.pattern.store');
    Route::delete('/seasons/patterns/{pattern}', [SeasonController::class, 'destroyPattern'])->name('seasons.pattern.destroy');
    Route::put('/seasons/patterns/{pattern}', [SeasonController::class, 'updatePattern'])->name('seasons.pattern.update');
    Route::get('/seasons/{season}/preview', [SeasonController::class, 'previewGeneration'])->name('seasons.preview');
    Route::post('/seasons/{season}/generate', [SeasonController::class, 'generateEvents'])->name('seasons.generate');
});

// Federations & their certification levels live in routes/web.php, gated by
// `can:manage federations` (delegated to the technical_dir role) instead of a
// bureau role.

// Settings
Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
Route::post('/settings/status', [SettingsController::class, 'storeStatus'])->name('settings.status.store');
Route::put('/settings/status/{status}', [SettingsController::class, 'updateStatus'])->name('settings.status.update');
Route::delete('/settings/status/{status}', [SettingsController::class, 'destroyStatus'])->name('settings.status.destroy');
Route::post('/settings/status-set', [SettingsController::class, 'storeStatusSet'])->name('settings.status-set.store');
Route::match(['put', 'patch'], '/settings/status-set/{statusSet}', [SettingsController::class, 'updateStatusSet'])->name('settings.status-set.update');
Route::delete('/settings/status-set/{statusSet}', [SettingsController::class, 'destroyStatusSet'])->name('settings.status-set.destroy');
Route::post('/settings/medical-rule', [SettingsController::class, 'storeMedicalRule'])->name('settings.medical-rule.store');
Route::put('/settings/medical-rules', [SettingsController::class, 'bulkUpdateMedicalRules'])->name('settings.medical-rules.bulk-update');
Route::delete('/settings/medical-rule/{rule}', [SettingsController::class, 'destroyMedicalRule'])->name('settings.medical-rule.destroy');
Route::post('/settings/maintenance-rule', [SettingsController::class, 'storeMaintenanceRule'])->name('settings.maintenance-rule.store');
Route::put('/settings/maintenance-rules', [SettingsController::class, 'bulkUpdateMaintenanceRules'])->name('settings.maintenance-rules.bulk-update');
Route::delete('/settings/maintenance-rule/{rule}', [SettingsController::class, 'destroyMaintenanceRule'])->name('settings.maintenance-rule.destroy');
Route::post('/settings/theme', [SettingsController::class, 'updateTheme'])->name('settings.theme.update');
Route::post('/settings/theme/preset', [SettingsController::class, 'applyPreset'])->name('settings.theme.preset');
Route::post('/settings/theme/logo', [SettingsController::class, 'uploadLogo'])->name('settings.theme.logo');
Route::post('/settings/membership-fee', [SettingsController::class, 'storeMembershipFee'])->name('settings.membership-fee.store');
Route::delete('/settings/membership-fee/{fee}', [SettingsController::class, 'destroyMembershipFee'])->name('settings.membership-fee.destroy');
Route::post('/settings/forwarding-rule', [SettingsController::class, 'storeForwardingRule'])->name('settings.forwarding-rule.store');
Route::put('/settings/forwarding-rule/{rule}', [SettingsController::class, 'updateForwardingRule'])->name('settings.forwarding-rule.update');
Route::delete('/settings/forwarding-rule/{rule}', [SettingsController::class, 'destroyForwardingRule'])->name('settings.forwarding-rule.destroy');
Route::post('/settings/external-contact', [SettingsController::class, 'storeExternalContact'])->name('settings.external-contact.store');
Route::put('/settings/external-contact/{contact}', [SettingsController::class, 'updateExternalContact'])->name('settings.external-contact.update');
Route::delete('/settings/external-contact/{contact}', [SettingsController::class, 'destroyExternalContact'])->name('settings.external-contact.destroy');

// Mail Routing — Forwarding Rules, Personal Aliases, and External Contacts
// each get their own page instead of sharing one Settings accordion row;
// mutations still go through SettingsController's existing routes above.
Route::get('/mail-routing', [MailRoutingController::class, 'index'])->name('mail-routing.index');
Route::get('/mail-routing/forwarding-rules', [MailRoutingController::class, 'forwardingRules'])->name('mail-routing.forwarding-rules');
Route::get('/mail-routing/personal-aliases', [MailRoutingController::class, 'personalAliases'])->name('mail-routing.personal-aliases');
Route::get('/mail-routing/external-contacts', [MailRoutingController::class, 'externalContacts'])->name('mail-routing.external-contacts');

Route::get('/mail-aliases', [MailAliasController::class, 'index'])->name('mail-aliases.index');
Route::post('/mail-aliases/preview', [MailAliasController::class, 'preview'])->name('mail-aliases.preview');
Route::post('/mail-aliases', [MailAliasController::class, 'store'])->name('mail-aliases.store');
Route::put('/mail-aliases/{mailAliasDefinition}', [MailAliasController::class, 'update'])->name('mail-aliases.update');
Route::delete('/mail-aliases/{mailAliasDefinition}', [MailAliasController::class, 'destroy'])->name('mail-aliases.destroy');

Route::get('/mail-list-contacts', [MailListContactController::class, 'index'])->name('mail-list-contacts.index');
Route::post('/mail-list-contacts', [MailListContactController::class, 'store'])->name('mail-list-contacts.store');
Route::patch('/mail-list-contacts/{mailListContact}/toggle', [MailListContactController::class, 'toggle'])->name('mail-list-contacts.toggle');
Route::delete('/mail-list-contacts/{mailListContact}', [MailListContactController::class, 'destroy'])->name('mail-list-contacts.destroy');

// Dashboard
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index');
Route::get('/dashboard/export', [DashboardController::class, 'exportCsv'])->name('dashboard.export');
Route::post('/system/update', [DashboardController::class, 'systemUpdate'])->name('system.update');

// Admin Guide
Route::get('/guide', [GuideController::class, 'index'])->name('guide.index');
Route::get('/guide/{section}', [GuideController::class, 'show'])->name('guide.show');

// Payments — bureau_master/bureau_finance only (manage payments), narrower
// than the bureau_master/bureau_finance/bureau_technical group this file is
// already wrapped in (see routes/web.php) — bureau_technical has no
// business matching bank statements or overriding what a member owes.
Route::middleware('can:manage payments')->group(function (): void {
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/renewals', [RenewalController::class, 'index'])->name('payments.renewals');
    Route::get('/payments/insurance', [RenewalController::class, 'insurance'])->name('payments.insurance');
    Route::post('/payments/insurance/{payment}/registered', [RenewalController::class, 'insuranceRegistered'])->name('payments.insurance.registered');
    Route::get('/payments/licence-renewals', [RenewalController::class, 'licences'])->name('payments.licence-renewals');
    Route::post('/payments/licence-renewals/clear', [RenewalController::class, 'clearLicencePending'])->name('payments.licence-renewals.clear');
    Route::post('/payments/renewals/{user}/received', [RenewalController::class, 'received'])->name('payments.renewals.received');
    Route::post('/payments/renewals/{user}/override', [RenewalController::class, 'override'])->name('payments.renewals.override');
    Route::get('/payments/components', [PaymentController::class, 'components'])->name('payments.components');
    Route::post('/payments/components', [PaymentController::class, 'storeComponent'])->name('payments.component.store');
    Route::match(['put', 'patch'], '/payments/components/{component}', [PaymentController::class, 'updateComponent'])->name('payments.component.update');
    Route::delete('/payments/components/{component}', [PaymentController::class, 'destroyComponent'])->name('payments.component.destroy');
    Route::post('/payments/{user}/calculate', [PaymentController::class, 'calculateFee'])->name('payments.calculate');
    Route::post('/payments/{user}/generate', [PaymentController::class, 'generateFee'])->name('payments.generate');
    Route::post('/payments/generate-bulk', [PaymentController::class, 'generateBulkFees'])->name('payments.generate-bulk');
    Route::put('/payments/{payment}/adjust', [PaymentController::class, 'adjustComponents'])->name('payments.adjust');
    Route::get('/payments/reconciliation', [PaymentController::class, 'reconciliation'])->name('payments.reconciliation');
    Route::post('/payments/import-statement', [PaymentController::class, 'importStatement'])->name('payments.import-statement');
    Route::post('/payments/suggest-matches', [PaymentController::class, 'suggestMatches'])->name('payments.suggest-matches');
    Route::post('/payments/confirm/{transaction}', [PaymentController::class, 'confirmMatch'])->name('payments.confirm-match');
    Route::post('/payments/ignore/{transaction}', [PaymentController::class, 'ignoreTransaction'])->name('payments.ignore');
    Route::get('/payments/transactions/{transaction}', [PaymentController::class, 'showTransaction'])->name('payments.transactions.show');
    Route::post('/payments/transactions/{transaction}/match', [PaymentController::class, 'manualMatchTransaction'])->name('payments.transactions.match');
    Route::post('/payments/transactions/{transaction}/backfill', [PaymentController::class, 'backfillFromTransaction'])->name('payments.backfill-match');
    Route::post('/payments/transactions/{transaction}/backfill-family', [PaymentController::class, 'backfillFamilyMatch'])->name('payments.backfill-family-match');
    Route::post('/payments/transactions/{transaction}/identify', [PaymentController::class, 'identifyCounterparty'])->name('payments.transactions.identify');
    Route::post('/payments/transactions/{transaction}/link-settled', [PaymentController::class, 'linkToSettledPayment'])->name('payments.transactions.link-settled');
    Route::post('/payments/transactions/{transaction}/split', [PaymentController::class, 'splitPayment'])->name('payments.transactions.split');
    Route::post('/payments/transactions/{transaction}/unlink', [PaymentController::class, 'unlinkMatch'])->name('payments.transactions.unlink');
    Route::get('/payments/unresolved-shares', [PaymentController::class, 'unresolvedShares'])->name('payments.unresolved-shares');
    Route::post('/payments/unresolved-shares/{share}/link', [PaymentController::class, 'linkUnresolvedShare'])->name('payments.unresolved-shares.link');
    Route::get('/payments/checklist', [RenewalController::class, 'checklist'])->name('payments.checklist');
});

// Ledger (bank movements): import, classify, tag, group — bureau_master only,
// narrower than the bureau_master/bureau_finance/bureau_technical group this
// file is already wrapped in (see routes/web.php).
Route::middleware('role:bureau_master')->group(function (): void {
    Route::get('/ledger', [LedgerController::class, 'index'])->name('ledger.index');
    Route::get('/ledger/operations', [LedgerController::class, 'operations'])->name('ledger.operations');
    Route::get('/ledger/review', [LedgerController::class, 'review'])->name('ledger.review');
    Route::post('/ledger/import', [LedgerController::class, 'import'])->name('ledger.import');
    Route::post('/ledger/{transaction}/confirm', [LedgerController::class, 'confirm'])->name('ledger.confirm');
    Route::post('/ledger/{transaction}/unconfirm', [LedgerController::class, 'unconfirm'])->name('ledger.unconfirm');
    Route::post('/ledger/bulk-confirm', [LedgerController::class, 'bulkConfirm'])->name('ledger.bulk-confirm');
    Route::post('/ledger/{transaction}/tag', [LedgerController::class, 'tag'])->name('ledger.tag');
    Route::post('/ledger/{transaction}/tag/new', [LedgerController::class, 'createTag'])->name('ledger.tag.create');
    Route::delete('/ledger/{transaction}/tag/{tag}', [LedgerController::class, 'untag'])->name('ledger.tag.remove');
    Route::post('/ledger/bulk-tag', [LedgerController::class, 'bulkTag'])->name('ledger.bulk-tag');
    Route::post('/ledger/{transaction}/operation', [LedgerController::class, 'assignOperation'])->name('ledger.assign-operation');
    Route::delete('/ledger/{transaction}/operation/{operation}', [LedgerController::class, 'removeOperation'])->name('ledger.operation.remove');

    // Same boundary as the rest of the ledger — linking a bank transaction to a
    // member from their own profile screen is still raw ledger data underneath.
    Route::post('/members/{user}/cotisation/{transaction}', [ProfileController::class, 'linkCotisation'])->name('profile.cotisation.link');
    Route::delete('/members/{user}/cotisation/{transaction}', [ProfileController::class, 'unlinkCotisation'])->name('profile.cotisation.unlink');

    Route::post('/members/{user}/account-entries', [ProfileController::class, 'addAccountEntry'])->name('profile.account.add');
});

// Document Intake — shared upload point for licence scans and bank
// statements; classifies and routes to whichever existing pipeline/review
// screen handles that type (licence-scans, payments.reconciliation).
Route::get('/document-intake', [DocumentIntakeController::class, 'index'])->name('document-intake.index');
Route::post('/document-intake', [DocumentIntakeController::class, 'store'])->name('document-intake.store');
Route::post('/document-intake/{intake}/reclassify', [DocumentIntakeController::class, 'reclassify'])->name('document-intake.reclassify');

// Equipment lives in routes/web.php, gated by `can:manage equipment`
// (delegated to technical_dir) rather than a bureau role.

// Tracked document dispatch — bureau_master only (tracking data is sensitive)
Route::middleware('role:bureau_master')->group(function () {
    Route::get('/document-dispatch', [DocumentDispatchController::class, 'index'])->name('document-dispatch.index');
    Route::get('/document-dispatch/create', [DocumentDispatchController::class, 'create'])->name('document-dispatch.create');
    Route::post('/document-dispatch', [DocumentDispatchController::class, 'store'])->name('document-dispatch.store');
    Route::get('/document-dispatch/{documentDispatch}', [DocumentDispatchController::class, 'show'])->name('document-dispatch.show');
});

// Email
Route::get('/email', [EmailController::class, 'index'])->name('email.index');
Route::post('/email/template', [EmailController::class, 'storeTemplate'])->name('email.template.store');
Route::put('/email/template/{template}', [EmailController::class, 'updateTemplate'])->name('email.template.update');
Route::delete('/email/template/{template}', [EmailController::class, 'destroyTemplate'])->name('email.template.destroy');
Route::post('/email/preview', [EmailController::class, 'preview'])->name('email.preview');
Route::get('/email/group-count', [EmailController::class, 'groupCount'])->name('email.group-count');
Route::post('/email/send', [EmailController::class, 'send'])->name('email.send');

// Votes — index open to the whole bureau wall, everything else bureau_master
// only (was previously enforced via a $this->middleware() controller
// constructor call, which no longer exists on Laravel 11+'s bare Controller).
Route::get('/votes', [VoteController::class, 'index'])->name('votes.index');
Route::get('/vote-groups', [VoteGroupController::class, 'index'])->name('vote-groups.index');

Route::middleware('role:bureau_master')->group(function () {
    Route::get('/votes/create', [VoteController::class, 'create'])->name('votes.create');
    Route::post('/votes', [VoteController::class, 'store'])->name('votes.store');
    Route::get('/votes/{vote}', [VoteController::class, 'show'])->name('votes.show');
    Route::post('/votes/{vote}/tokens', [VoteController::class, 'generateTokens'])->name('votes.generate-tokens');
    Route::post('/votes/{vote}/send-tokens', [VoteController::class, 'sendTokens'])->name('votes.send-tokens');
    Route::post('/votes/{vote}/open', [VoteController::class, 'open'])->name('votes.open');
    Route::post('/votes/{vote}/close', [VoteController::class, 'close'])->name('votes.close');
    Route::post('/votes/{vote}/cancel', [VoteController::class, 'cancel'])->name('votes.cancel');

    Route::get('/vote-groups/create', [VoteGroupController::class, 'create'])->name('vote-groups.create');
    Route::post('/vote-groups', [VoteGroupController::class, 'store'])->name('vote-groups.store');
    Route::get('/vote-groups/{voteGroup}', [VoteGroupController::class, 'show'])->name('vote-groups.show');
    Route::post('/vote-groups/{voteGroup}/tokens', [VoteGroupController::class, 'generateTokens'])->name('vote-groups.generate-tokens');
    Route::post('/vote-groups/{voteGroup}/send-tokens', [VoteGroupController::class, 'sendTokens'])->name('vote-groups.send-tokens');
    Route::post('/vote-groups/{voteGroup}/eligible-voters', [VoteGroupController::class, 'exportEligibleVoters'])->name('vote-groups.eligible-voters');
    Route::post('/vote-groups/{voteGroup}/open', [VoteGroupController::class, 'open'])->name('vote-groups.open');
    Route::post('/vote-groups/{voteGroup}/close', [VoteGroupController::class, 'close'])->name('vote-groups.close');
});

// Club Partnerships — moved to routes/web.php (permission-gated, see
// `can:manage partnerships`) so it isn't open to the whole bureau role wall.

// Roles & Permissions
Route::get('/roles', [RolePermissionController::class, 'index'])->name('roles.index');
Route::put('/roles', [RolePermissionController::class, 'update'])->name('roles.update');
Route::get('/roles/{role}/members', [RolePermissionController::class, 'members'])->name('roles.members');
Route::post('/roles/{role}/members', [RolePermissionController::class, 'addMember'])->name('roles.add-member');
Route::delete('/roles/{role}/members/{user}', [RolePermissionController::class, 'removeMember'])->name('roles.remove-member');

// Login history (bureau_master only)
Route::get('/logins', [LoginHistoryController::class, 'index'])->name('logins.index')->middleware('role:bureau_master');

// Financial Audit (réviseur aux comptes) — read-only
Route::get('/audit-finances', [AuditorController::class, 'index'])->name('audit-finances');

// Email log moderation
Route::post('/email/{emailLog}/approve', [EmailController::class, 'approve'])->name('email.approve');
Route::post('/email/{emailLog}/reject', [EmailController::class, 'reject'])->name('email.reject');
Route::put('/email/{emailLog}', [EmailController::class, 'updateLog'])->name('email.update');
Route::delete('/email/{emailLog}', [EmailController::class, 'destroyLog'])->name('email.destroy');

// Worklist browse — stores member IDs in session for prev/next navigation
Route::get('/worklist-browse/{type}', [DashboardController::class, 'worklistBrowse'])->name('worklist-browse');
Route::post('/library/{file}/rename', [LibraryController::class, 'rename'])->name('library.rename');
Route::post('/library/{file}/move', [LibraryController::class, 'move'])->name('library.move');
Route::post('/library/{file}/copy', [LibraryController::class, 'copy'])->name('library.copy');
