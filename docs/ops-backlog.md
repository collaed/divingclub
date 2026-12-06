## Move MailBalancer to an OS-level shared component (deferred)

**Idea:** Staging and production run on the same Hetzner host but each has its
own database, so each tracks its own daily per-provider mail counts — even
though the real Resend/Brevo accounts (API keys) and the local Postfix relay
(`mailjet` provider) are actually shared between both apps. On 2026-09-14 a
~84-email staging test burned most of the day's real 100/day Resend quota
before production's own dispatch even started, and production's own counters
never saw it coming since it lived in a separate database.
- **Read the API's real return, not just a periodic ping.** Today,
  `MailBalancer::resendQuotas()` gets real quota/rate-limit numbers via a
  separate synthetic `/emails/batch` ping (cached 5 min) — the actual send
  path (`Illuminate\Mail\Transport\ResendTransport` via the `resend/resend-php`
  SDK) discards the HTTP response headers where that data lives, so no
  per-send quota signal reaches the app today.
- **Make it a genuinely OS-level component**, e.g. a small daemon/service or a
  shared SQLite/file store under `/opt/deploy/` outside either app's own
  database, so staging and prod both read/write the same counters — matching
  how Postfix itself is already a single shared system service.
- **Feed the admin dashboard** ("Email Sending Quota" panel) from that shared,
  live-queried state instead of (or in addition to) the durable per-app
  `MailSendStat` table.
- **Selection strategy:** replace "least-used-so-far" with a looser
  round-robin — one send to each provider in turn before repeating — or a
  random choice weighted by each provider's remaining capacity, so a burst
  naturally spreads without needing perfectly accurate live counts.

**Status:** Deferred. Current fix (2026-09-14): `MailBalancer` now derives its
per-provider daily counts and rotation purely from the durable `MailSendStat`
table (survives a deploy's `artisan optimize:clear`, which previously reset
everything to zero every deploy) — this closed the "resets on every deploy"
bug but not the "staging and prod don't see each other's usage" gap described
above.

## Auto-propose insurance choice from a payment's amount (deferred)

**Idea:** When a membership payment comes in (or a bureau member is entering
one), the base cotisation + FFESSM licence + FLASSA are already fully
determined by the member's status (de droit/externe) and age — nothing to
guess there (`FeeCalculationService`). The only real unknown left is which
insurance tier they picked, and `config('cotisation.insurance')` is just a
flat table of amounts. So: `received_amount − known_base` should match
exactly one insurance tier's amount; when it does, pre-check that option in
the membership order UI (and use it as a match-reason hint in bank
reconciliation). When the delta matches zero or more than one tier, leave it
to manual selection — propose, never auto-confirm, same rule as the AI bank
matching.

The base table for this now exists as a test: `DuesCalculatorControllerTest::realWorldCases()`
lists the expected total for every (status family, age band) — Membre de droit family
120 / Externe 130, halved under 18, plus the FFESSM licence band and FLASSA from 18. A
payment minus that base is what the insurance choice has to explain.

**Status:** Partly done (2026-09-20): `MembershipRenewalService::matches()` powers the
Membership renewals screen (typed amount → the insurance option it matches). Still to do:
use it as a match-reason hint in bank reconciliation and in the membership order UI.

## Event registrations requiring compliance from more than one federation (deferred)

**Idea:** An event should be able to require a valid licence + medical cert
for two or more federations at once on a single registration (not just one).
`MedicalComplianceService::evaluateCertificate()` already computes expiry
per-federation internally (`$perFed`) but only persists the aggregated
"latest across all active federations" date plus a human-readable
`compliance_notes` string — there's no way today to check "is this member
compliant for FFESSM specifically, as of this event's date" rather than
"today, across whichever federation is most generous."

- Persist the per-federation breakdown structurally (e.g. a
  `medical_cert_federation_expiries` table: `document_id`, `federation_id`,
  `expiry_date`) instead of only the notes string, so a specific
  federation + date can be queried directly
  (`isCompliantForFederation(User, Federation, Carbon $atDate)`).
- Model an event's federation requirements as **rows, not a column** — a
  pivot table `event_federation_requirements` (`event_id`, `federation_id`),
  zero-to-many rows per event — mirroring how `MedicalComplianceRule`
  already models federation rules. An event needing a third or fourth
  federation later is then just new rows, never a migration. An event with
  zero rows behaves exactly as today (no federation-specific check at all).
- Registration UI renders one compliance line (licence + medical cert) per
  required federation, each checked independently.

**Status:** Deferred, not started. Depends on the FeeCalculationService item
above only in that both touch registration/payment UI — otherwise independent;
either can be built first.

## Equipment-priority focus marker on training events (done)

Shipped 2026-09-17/18: a nullable `focus_group` column on `events`
(`kids`/`pn1`/`pn2`), rendered on the instructor-availability calendar
(`resources/views/availability/index.blade.php`) as a diagonal hatch
(`.focus-*` in `resources/scss/partials/_planning.scss`) mixed into the
event's own activity-type colour, reusing the matching `pool_kids`/`pool_pn1`/
`pool_pn23` accents from `config/event_focus_groups.php` so the same focus
reads the same way everywhere. Live on staging and production.

**Status:** Done.

## Offsite backup via Google Drive (deferred)

**Idea:** Automate offsite backup to Google Drive instead of manual SFTP.
- Pros: No external server to manage, OAuth-based auth, familiar UI
- Cons: Rate limits, quota management, requires Google account
- Decision: Use SFTP drop-box (ecb.pm) instead for now (more control, simpler ops)
- If revisited: Use rclone + Google Drive API with incremental syncs

**Status:** Deferred. Current approach: SFTP to ecb.pm drop-box.

## Consistent payment-status color coding (deferred)

**Idea:** Payment/reconciliation statuses across Renewals, Reconciliation,
the transaction detail page, and the Action Checklist currently use
`success`/`warning`/`danger`/`info`/`secondary` somewhat ad hoc per page
rather than one shared mapping. Raised 2026-12-04 while building the
partially-assigned split feature, when "Partially assigned" ended up `info`
(blue) with no app-wide rule to check it against.
- **Proposed mapping**, matching common billing-tool convention (Stripe,
  QuickBooks, Xero) so it reads as familiar rather than invented: green =
  paid/received, amber = expected/pending/partial, red = overdue/missing/
  no-match, blue = needs a human decision (suggested match, partially
  assigned — distinct from "overdue": nothing's wrong, just unresolved),
  grey = neutral/not applicable.
- **Action buttons should mostly stay neutral** (`btn-outline-*`) rather than
  borrowing status colors, so a colored button is never confused with a
  status badge — with one deliberate exception: a "Mark as paid"/"Confirm"
  button in green is near-universal (the action visibly leads to the green
  state), worth keeping colored on purpose.
- Touches every status badge/button on: `admin/payments/renewals.blade.php`,
  `admin/payments/reconciliation.blade.php`, `admin/payments/transaction-show.blade.php`,
  the Action Checklist, and `profile/partials/member-transactions.blade.php`.

**Status:** Deferred, not started.

## Remaining dependency advisories (deferred)

**Idea:** A 2026-12-04/05 cybersecurity review pass ran `composer audit` and
fixed the two advisories with a confirmed CVE and a trivial upgrade path
(`laravel/framework` → 12.75.0, `dompdf` → 3.1.6, both live on staging).
57 more advisories remain, all in transitive dependencies, none with a
same-day fix as clear-cut:
- `web-token/jwt-framework` (pulled in via `minishlink/web-push`, used for
  browser push notifications) — several algorithm-confusion/padding-oracle/
  timing-side-channel advisories in JOSE/JWE/JWS handling. Relevant only if
  push-notification payloads are ever treated as security-sensitive tokens
  rather than opaque VAPID payloads — worth a focused look before dismissing.
- `phpseclib/phpseclib` and `Spomky-Labs/pki-framework` — transitive via
  `laravel/socialite`/`web-token`. Mostly unscored/low advisories.
- `squizlabs/php_codesniffer` (Pint's own dependency) is dev-tooling only,
  not runtime-exposed.

**Status:** Deferred, not started.

## Duplication audit: 4 remaining patterns (done 2026-12-05)

**Idea:** A 2026-12-05 duplication audit (prompted by "do we have many cases
of the same code being repeated instead of functions being invoked?") found
one real bug from duplication (two vote controllers' email-sending logic had
drifted — fixed same day) plus 5 more patterns:
- **The same "current medical document" query fragment
  (`category = medical AND is_current = true`) reimplemented ~15 times**
  across `DashboardController` (6 of the 15), `MedicalExportController`,
  `MedicalReviewController`, `EmailController`, `DocumentDispatchController`,
  `HomeController`, `ProfileController`, `SendMedicalReminders`, even
  `MedicalComplianceService` itself (3 times) and `MemberExportService`.
  **Fixed:** `Document::scopeCurrentMedical()` is now the single source of
  truth; all call sites use it.
- **CSV-export streaming boilerplate duplicated 3×**
  (`AuditLogController`, `DashboardController::exportCsv`,
  `MedicalExportController`) — `fopen('php://output')`/`fputcsv`/headers
  ceremony, only the header row and row-mapping actually differ.
  **Fixed:** `App\Helpers\CsvStreamer`; covered by `tests/Feature/CsvExportTest.php`.
- **XLSX "styled header + freeze pane + autosize" block duplicated
  near-verbatim** in `MemberExportController` and
  `EventController::exportParticipants` (same shape of duplicate as the
  zip-extraction one already fixed into `SafeZipExtractor`).
  **Fixed:** `App\Helpers\SpreadsheetExportHelper`.
- **~20 Blade files hand-roll the same CSRF-header/fetch-wrapper pair**
  for the project's "in-place AJAX" convention
  (`.kiro/steering/in-place-ajax.md`) instead of a shared helper — `window.showToast`
  already does this correctly (defined once, reused everywhere); the
  fetch-wrapper half of the same convention didn't have an equivalent.
  **Fixed:** `window.ajax(url, opts)` added in `layout.blade.php`, mirroring
  `showToast`'s own pattern; every hand-rolled `fetch()` with its own
  `X-CSRF-TOKEN` header across `app.js`, `renewals.js`, and all ~20 Blade
  files (admin articles/ledger/library/mail-aliases/mail-list-contacts/
  members/menu-items/payments/seasons/settings, availability, photo-gallery,
  rich-editor, events dive-groups/show, home, kanban, profile private tab)
  migrated to it. Left untouched on purpose: the three `_token` hidden-input
  constructions in `admin/library/index.blade.php` (real form POSTs, not
  fetch) and the dive-groups member-move fetch that already carries its
  token via a `FormData` field instead of a header.
- *(Lower priority, cosmetic rather than behavioral)*: EUR currency
  formatting (`number_format($x, 2, ',', ' ')`) repeated 26×.
  **Fixed:** `@money()` Blade directive / `App\Helpers\MoneyFormatter`; all
  26 call sites migrated.

**Status:** All 5 patterns now fully shipped (commits `1b87b3f4`, `f2449fc2`,
`9232ad9d`), full suite green.

## Trip-settlement hardening: 5 findings from an adversarial QA pass (deferred)

**Idea:** A 2026-12-05 adversarial ("play dumb, try to crash it") QA pass
against staging's trip-settlement system — on top of the same day's earlier
fix for the self-dealing/permission/IDOR/audit-trail gaps already shipped —
found 5 more real gaps, all documented with exact repro + DB confirmation in
`docs/reconciliation-qa-notes.md`'s "Adversarial / chaos pass" section:
1. Any logged-in member (not just non-participants deliberately testing it)
   can submit — and have approved — an expense claim for a trip they were
   never registered for (`storeReceipt`/`show` never check
   `TripParticipant` membership).
2. The settlement overview table shows every participant's real name and
   €-balance to any logged-in member who knows/guesses the event ID,
   participant or not (may be an intentional "whole trip sees shared
   balances" design — needs a decision, not just a fix).
3. The receipt category `<select>` only offering `general`/`transit` is
   cosmetic; the backend's validation whitelist accepts
   `diving`/`individual`/`memo` from a raw POST too, including orphaned
   `memo` rows the auto-sync logic doesn't recognize as its own.
4. No state-machine guard on approve/reject: an already-rejected receipt can
   be approved (or vice versa) via direct POST, silently overwriting the
   prior decision with no dedup trail. Smaller asymmetry: `rejectReceipt`
   has no self-action guard (`approveReceipt` does, fixed same day).
5. `deleteReceipt` is the one mutating action that doesn't check
   `settlement_status === 'open'` — a member can delete their own pending
   receipt even after the bureau closes the ledger.

**Status:** Deferred, not started — explicitly "report only for now" per
the user.

## Infra/deployment config review (deferred)

**Idea:** Candidate next pass of the 2026-12-04/05 cybersecurity review,
never started. Known, already-documented risks worth a dedicated look:
- Staging and production share one Redis instance with no `REDIS_DB` or
  key-prefix separation — a job dispatched by one env's queue can run on the
  other's Horizon workers (see `.kiro/steering/deployment.md`).
- `MAIL_WHITELIST` on staging still has ~38 real email addresses that bypass
  the staging mail-safety redirect (`config('app.staging_mode')`) — the user
  confirmed clearing it on 2026-12-04/05 but the `.env` edit was never
  actually made. One real staging user email also never got anonymized in
  the earlier prod→staging data-refresh pass (user #324) — everyone else is
  `eddy.collart+uXXX@gmail.com` or an `@example.test` QA fixture.
- Backup exposure / retention — not yet audited this round.

**Status:** Deferred, not started.

## Public "Statuts" and "Règlement" pages

**Idea:** The club's bylaws (statuts) and internal regulations (règlement
intérieur) had no page on the site — checked the Library and the CMS
articles on prod on 2026-12-05 and found neither document there under any
near-spelling of the name.

**Done (2026-12-06):** User supplied both texts in full. Created as two CMS
Articles on staging (`article_type: regulation`, `is_published`/`is_public`
true), reusing the existing `/article/{slug}` mechanism rather than a new
page type — `statuts` (slug) and `reglement-interieur`. Linked from the
"About" nav dropdown via two new `MenuItem` rows (ids 29/30). Verified both
render correctly (`Accept-Language: fr`) with headings/lists intact.

Found in the process and fixed (`ba45ddd8`): `HomeController::showArticle()`
called `ArticleTranslationService::translate()` synchronously when a
visitor's locale had no translation row yet — for an HTML body, that
service chunks the content and makes one provider HTTP call per text
segment (`cloudflareTranslateHtml()`), which blocked the request for 15s+ in
practice (reproduced against these two brand-new articles). Now queues the
existing `TranslateArticle` job instead and lets the view's existing
French-original fallback render immediately; confirmed on staging
(0.28s vs 15s+ before). Pre-existing bug, not caused by adding these pages.

Replicated to prod on 2026-12-06 after user review on staging — same two
Articles (ids 66/67) and `MenuItem` rows (ids 29/30), verified rendering at
`https://www.clubcep.eu/article/statuts` and `/article/reglement-interieur`.

The translation-hang fix (`ba45ddd8`) is a code change, deployed to staging
only so far — not yet on prod pending the usual go-ahead.

**Status:** Pages done, live on staging and prod. The translation-hang fix
is done and deployed to staging; prod deploy still pending.
