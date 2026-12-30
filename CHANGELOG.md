# Changelog

What reached production, newest first. Conventions are in
`.kiro/steering/release-notes.md`. Entries before 2026-09-16 were not recorded.

## Unreleased

## 2026-12-30 — prod at b22c46ad

### Fixed
- The "Bon à payer" PDF's appendix now shows every page of a multi-page
  bordereau, not just its first — labeled "page N/total" when a document
  has more than one page.

## 2026-12-30 — prod at f0dd3b0f

### New
- When a bordereau batch finishes with some documents failing and others
  ready to pay, the bureau is now asked once whether to generate the "Bon à
  payer" for the ready ones now or hold the whole batch — that choice is
  remembered, so a later retry of the failed one either joins the original
  batch's payment (if it was held) or gets its own small follow-up recap
  referencing the original (if the rest was already paid), instead of its
  amount silently never being reflected anywhere.

### Fixed
- A bordereau row split across a page break by the PDF text extractor could
  be dropped instead of imported.
- A bordereau retried after already succeeding once no longer risks filing a
  second copy of the same invoice into the Library.
- A filed invoice is now named and placed in the Library by the bordereau's
  own date, not the date it happened to be (re)processed.

### Data changes
- `bon_a_payer_file_id` stamps that were broadcast to every member of a
  batch (including ones excluded from that payment authorization, or
  unrelated document types sharing the same upload) are cleared, keeping
  only the ones actually included in each generated PDF.

## 2026-12-30 — prod at 53cc7cf4

### New
- Insurance bordereaux from LAFONT can now be uploaded straight into Document
  Intake: each one is matched to the right members by their FFESSM licence,
  and the whole batch is recapped into a single "Bon à payer" payment
  authorization PDF, filed — together with the original invoices — into the
  Library's accounting folder for the season (e.g. `/Bureau/Compta/2026-2027`).
  Re-uploading a bordereau that's already been processed is detected and
  skipped automatically rather than being applied twice. Whoever uploads a
  batch sees a summary with warnings: members not matched, payments not yet
  reconciled, and a bordereau whose date is more than a week off from the
  member's recorded insurance-registration date. The bureau can also jump
  straight from a member's profile to their filed bordereau.
- The Admin menu is reorganized into hubs — Communications, Content, Diving
  Config, People & Compliance, Finance Tools, Governance, Settings, and a new
  System Health page — each collapsing several scattered entries into one.
  Members and Payments, the two most-used pages, stay pinned at the top.

### Fixed
- A bordereau whose header couldn't be read used to go through silently
  without its totals being checked; it now reliably fails and shows up for a
  manual review instead.
- The "Bon à payer" PDF now always renders in the club's configured working
  language (Admin → Settings → Default Language), not whichever language
  happened to be active in the background queue that processed it.

### Needs attention
- Production's Default Language setting (Admin → Settings) is currently
  unset, so bordereau/"Bon à payer" PDFs will render in English until it's
  set — same as it already defaults today. Set it to French there if you
  want the same behavior as staging.

## 2026-12-20 — prod at 154a8784

### Changed
- The privacy policy's account-data retention period is now 3 years after
  membership ends (was 2), and is actually enforced automatically — an
  account inactive ("Ancien membre") for more than 3 years is now erased
  the same way a member's own deletion request works, rather than only
  ever happening if someone asks. Bureau can adjust the 3-year period via
  the `member_data_retention_years` setting.
- The two most recent privacy-policy additions (the technical-logs
  disclosure, and the retention wording above) are now available in all
  15 languages, not just English.

### Data changes
- Added a "became inactive" timestamp on member accounts, backfilled for
  existing "Ancien membre" accounts from their last-modified date (the
  closest available approximation — there was no earlier record of the
  exact lapse date). Drives the new automatic retention purge above.

## 2026-12-20 — prod at bfa1b435

### New
- A reply to mail forwarded through a forwarding rule (e.g. a member's
  personal vanity alias) no longer goes straight back to the original
  external sender's real inbox — it now carries a reusable `sas+...@...`
  reply address instead, so the reply routes back through the club's own
  mail system and stays visible to the oversight cc. Each external
  correspondent gets one stable address (reused on every subsequent
  forward, not re-minted), manageable from Admin → Settings → Technical →
  External Contacts (name, company, phone, purpose, category, notes). A
  sender who already has a permanent personal alias gets that address
  instead of a new one. Replies are guarded against auto-reply loops,
  bounce loops, and forwarding storms (rate-limited, bureau notified).
- Event photo thumbnails: newly uploaded photos now get a small (480px)
  thumbnail generated for gallery grids, instead of loading the full-size
  original every time. Stored originals are also recompressed to JPEG
  quality 85 on upload (only kept if actually smaller than the source).
  A `photos:scan --thumbnails --compress` command backfills both for
  existing photos.
- The privacy policy now discloses the app's own short-lived technical
  logs (signed-in page views kept 3 days, IP-based visit counts kept
  30 days) alongside the existing cookie disclosure.

### Fixed
- Backup archives (database dump + stored files, including medical
  certificates) are now actually encrypted at rest — the privacy policy
  already claimed this, but the encryption password was never configured,
  so backups were in practice plain zip files.
- Dates and times shown across the app (event schedules, vote windows,
  audit logs, document dispatch, newsletters, backups, security-fiche
  PDFs, trip-settlement PDFs, …) were off by the current UTC offset
  (1h in winter, 2h in summer) — they're now rendered in the club's own
  timezone (Europe/Luxembourg) everywhere, including PDF exports.
- The photo-gallery backfill command (`photos:scan`) was skipping photos
  whose stored file had no recorded MIME type, leaving them without
  thumbnails after the thumbnail feature above shipped.

### Needs attention
- The offsite backup destination changed from a broken SFTP push
  (`BACKUP_OFFSITE_HOST`, disabled on staging) to a pull from a separate
  dev host on a weekly cron — no admin action needed, mentioned here only
  because it's an infra change with no code commit to point to.

## 2026-12-17 — prod at d3d67f58

### Fixed
- Brevo can accept a send and only reject it later (e.g. an unverified
  sending domain) — invisible to the moment it was sent, so the message
  silently never arrived while still showing as sent. Every Brevo send is
  now double-checked a couple of minutes later against Brevo's own
  delivery records; a confirmed rejection is automatically retried on a
  different mail provider and the log entry is corrected to show the
  real failure.
- A forwarded mail (personal alias, or any other forwarding rule) whose
  message had both a text+HTML body and file attachments — e.g. an
  email forwarded with PDFs attached — came through with its body
  garbled (stray MIME markers, undecoded characters) and every
  attachment silently missing. Both are fixed; forwarded mail now
  carries its attachments and a clean body regardless of how deeply
  nested the original message's parts were.

## 2026-12-16 — prod at 5bc86ab5

### Fixed
- Two guardians who each independently manage the same child (e.g.
  separated parents, deliberately not linked to each other as "family")
  could act for that child on the backend, but the event-registration,
  medical-cert-upload and dues-preview "quick pick" lists only ever
  offered family-grouped members, so the child never showed up there as
  an option for either of them.

## 2026-12-15 — prod at 5c814c9f

### New
- A guardian can now fill in their minor's address, date of birth and
  emergency contact themselves (Private Info tab) — previously only
  bureau or the member themself could, which left a dependant with no
  login stuck unable to clear fields event registration requires.

### Fixed
- Add Member's Status field had no blank option, so an unreviewed
  submission silently created the new member as "Ancien membre" (former)
  — hidden from the default roster and all mail. It now defaults to
  Active unless a different status is deliberately chosen.

## 2026-12-15 — prod at 7527e54c

### Fixed
- Minors & Consent: the "Link Guardian" field was a 200+ option list sorted
  by email, so the person you were looking for by name could be easy to
  miss. It's now a searchable, name-sorted field like elsewhere in the app.

## 2026-12-15 — prod at 437544a1

### New
- Bureau can create a member profile with no personal email (e.g. a child
  brought to the pool) — link a guardian for them on the Minors & Consent
  page afterwards. Voting-link emails for them go to that guardian's own
  inbox instead, clearly marked who they're for. Their own profile's Family
  tab also now links through to any minor they're a guardian for.
- Splitting a bank transaction across several people no longer requires
  every row to match an existing profile — a name with no match is
  earmarked as an "unresolved split share" and can be credited in one
  click from a new Unresolved Split Shares page once that person gets a
  profile.

### Changed
- Voting-campaign token generation now checks that a member actually paid
  cotisation for the season the campaign covers (or is honoraire), not
  just that they're not a former member. A "Export Eligible Voters (PDF)"
  button on a vote group saves the roster to the Documents library.

## 2026-12-14 — prod at ef046132

### New
- Document browser: softer color-coded access badges, cleaner breadcrumbs,
  and folders only show an expand arrow when they actually have subfolders.
- Year-ordered document folders (meeting minutes, financial records, etc.)
  now automatically move years older than 5 years into an "Archives"
  subfolder each January, keeping the main folder list short.
- Bank reconciliation page can be filtered to one Ledger category (e.g.
  cotisations only, or everything except extras/meals-drinks).

### Fixed
- Document browser: collapsing a folder no longer left its grandchildren
  visible underneath it.

## 2026-12-11 — prod at 9f4b776d

### New
- Renewals page split into three status tabs, including a "payment received,
  unconfirmed" tab for bank matches still awaiting bureau confirmation — the
  old green "Received" button and "paid another way" option no longer appear
  once a bank match is already pending confirmation.
- Bureau can flag special-care restrictions on a validated medical cert
  (depth limit, dives/day limit, no-apnea, nitrox-only); the dive group
  planner now caps a proposed group's depth to the strictest limit present.
- `cep+medical` emails auto-file their attached medical certificate scans.
- Equipment-return reminder emails are coalesced into one per member instead
  of one per item.
- Annual report now includes active-member counts, a monthly event
  breakdown, and per-event attendance.
- Fiche de sécurité can be downloaded as an editable Excel template.
- Ledger and Payments & Fees lists can be filtered by amount.

### Fixed
- Dive group planner board: drag-and-drop and the auto-propose feature were
  silently broken on every page load (a script error aborted before either
  ever ran); auto-propose also used to hang forever instead of showing an
  error, and adding a member via quick-add could 500.
- Bank statement communication text no longer breaks words mid-line.
- Bank-transaction status matching and double-paid-dues guard fixed; one
  statement upload now feeds both reconciliation and the Ledger.
- Trial-requests and payment-checklist tables now sort date columns
  chronologically instead of alphabetically.
- Equipment table was overflowing off-screen on mobile.
- Medical-cert email intake was checking federation rules against the wrong
  date.
- Legacy library folders saved without a leading slash were unreachable.
- Article auto-translation is now queued instead of blocking the request.
- Re-uploading a compte-rendu no longer duplicates its kanban card.

### Security
- Closed several privilege-escalation gaps across roles/impersonation,
  backups/payments/settings, and trip settlement (self-dealing, IDOR, and
  audit-trail gaps).
- Removed dead EU Login code and hardened zip upload against path
  traversal/zip bombs.
- Removed live credentials and member PII that had been committed to
  tracked files, including a dead import script.

## 2026-12-03 — prod at 122e8ff

### New
- The tracked-document send form now has a type-to-search combo for
  picking the PDF to send, instead of one long dropdown of every file
  in the library.
- Bureau can split a single bank payment across several people at once
  (e.g. one transfer covering a few members' dues together), and can
  undo an incorrectly confirmed match on a bank transaction so it can
  be relinked to the right person.

### Fixed
- Closed an unauthenticated vector that could have let someone
  repoint an already-installed site's database and plant their own
  admin account through the install wizard.
- A "season year" or "include fully resolved" filter with no search
  box elsewhere on the same page (renewals, insurance, payment
  checklist) silently did nothing when toggled.

## 2026-12-03 — prod at 474e0ee

### New
- The membership renewals page now colour-codes each outstanding member:
  blue when a bank payment matched their dues but hasn't been confirmed
  yet, yellow when they've committed to an amount but nothing's been
  received, red when there's neither a commitment nor a matching payment.

## 2026-12-03 — prod at 2db288e

### Changed
- Outgoing mail now prefers Mailjet over Resend when load-balancing
  across providers (previously the reverse) — Mailjet needs no API key
  or domain verification, so it can't fail the way an API provider can.

### Fixed
- Tracked-document emails, and Laravel's password-reset/email-verification
  emails, now render in each recipient's own preferred language —
  translations were missing for 13 of our 15 languages, so anyone not
  set to French or English silently got raw English wording regardless
  of their own setting.
- The `/documents` folder browser's sidebar tree now reveals a folder's
  own subfolders as soon as you open it, instead of only showing
  ancestors above the folder you're actually viewing.
- The payment checklist's Medical cert column can now be sorted by the
  certificate's actual date, not by its status label ("Compliant",
  "Expires in 5d"...).

## 2026-12-03 — prod at b6f50ef

### New
- The admin Site Analytics page now shows status codes, bytes transferred,
  response time, referrers, browser/device, and hourly traffic — plus
  click-through drill-downs (an IP's full activity, what a referrer sent,
  who/when hit a given page) and a "Menu usage" report showing how often
  every menu item (bureau, member, and public) is actually opened,
  colour-coded by who can see it, to help spot menu options nobody uses.
- A member's "Année d'adhésion" is now filled in automatically the first
  time they pay dues, if it was left blank.
- The members directory can now be filtered by what a member is currently
  working toward (training/certification in progress).
- Bureau can export a social event's confirmed-participant list to Excel
  (name, first name, nationality, date of birth — blank where not on
  file; companions added by hand are included with just their name).
- Winter mode: falling snow and a snowman by the logo through December.

### Changed
- The bureau dashboard's worklist is now a grid of tiles (matching the
  KPI cards above it) instead of a plain list.

### Fixed
- A pending/unconfirmed member could see the Directory and Trombinoscope
  menu entries but got a 403 as soon as they clicked — those entries are
  now hidden until the account is confirmed.
- A genuinely fresh install was broken end to end: the install wizard
  itself wouldn't render, `php artisan db:seed` failed, and the
  freshly-created admin account couldn't reach any admin page. All three
  are now fixed.

## 2026-12-02 — prod at a7e5fd6

### Fixed
- Confirming a registration via "Recheck licence" reset its registration
  timestamp (and audit-trail "registered by") to the moment of the
  recheck instead of keeping when the member actually registered.

## 2026-12-02 — prod at 6194975

### Changed
- The FFESSM "Federation key" QR scanner now shows a viewfinder guide,
  status text while scanning, and a visible confirmation before closing,
  instead of a bare camera feed that matched and closed itself silently
  within a fraction of a second. Also now works on Safari/iOS and Firefox
  (a JS fallback decoder), not just Chrome/Android.

## 2026-12-02 — prod at 351ec3d

### Fixed
- "Recheck licence" refused to act ("Nothing to recheck") once an event's
  federation-licence requirement had already been removed, leaving an
  older pending registration with no way to be confirmed. The licence
  check is now skipped when the event no longer requires one.

## 2026-12-02 — prod at c98b167

### Fixed
- Saving an event with "Requires licence from" cleared crashed on redirect
  if any registration was still held pending that requirement — and even
  without the crash, that registration would have stayed stuck forever.
  Removing the requirement now finalizes anyone it was still holding back.

## 2026-12-01 — prod at 32d0527

### New
- Increasing (or clearing) an event's capacity now automatically confirms
  waitlisted participants, in order, up to the new number of slots —
  previously they stayed stuck waiting even with room available.
- The fiche de sécurité PDF lists every certification and federation
  licence a diver holds, not just one, and shows the medical certificate's
  signature date next to its compliance icon.
- The gear-lending/return quick-entry shorthand (e.g. "tm2") now tolerates
  a leading zero in the tag it's matching against (e.g. a tank tagged
  "M02"), instead of requiring the code to be typed exactly as padded.
- Tank equipment can now record and display its valve type (single/double
  tap), brand, weight and max pressure from the admin equipment page —
  previously only settable via the import spreadsheet.

### Fixed
- The dive-group planner, auto-propose and fiche de sécurité could show
  the wrong certification when a member holds two that tie on rank (e.g.
  FFESSM N3 and CMAS 3 étoiles, both rank 60) — the starred certification
  is now always preferred.

## 2026-12-01 — prod at cef704e

### Changed
- A new or changed username can no longer contain a space, or be a
  case-variant duplicate of another member's (e.g. "Jean.Dupont" when
  "jean.dupont" already exists). Existing usernames with spaces or
  case-variants are left untouched.

### Fixed
- The dive-group planner's cards and columns are always light/pastel by
  design (for the certification-level colour coding), but had no explicit
  text colour; in dark mode the names and headers were washed out against
  their own light backgrounds, nearly unreadable.

## 2026-12-01 — prod at 817f63d

### New
- **Dive group planner**: open to the whole bureau (previously bureau_master
  only).
- **Fiche de sécurité PDF**: generates a different, purpose-built layout for
  apnea sessions than for scuba dives, carries the club logo and identity,
  and now shows weather and boat details. The Directeur de plongée /
  Responsable sécurité surface / date-time signature line is prefilled from
  the event's own instructor and responsible fields instead of being left
  blank.
- Dive groups can be dragged between palanquées with a finger on phone or
  tablet, not only with a mouse.
- A diver can be promoted to palanquée leader with a star button; whether a
  group counts as supervised or autonomous, and its depth limit, are now
  derived automatically (from who leads the group, and from the dive site)
  instead of being picked by hand.
- Bureau can remove a mistaken "payment required" setting from an event: it
  clears the deposit schedule and deletes the payment records nobody has
  paid yet. Anything already paid or bank-reconciled is always kept.
- **Document library**: a new financial-auditor visibility tier.
- **Analytics**: the admin traffic-stats page is now backed by real log
  data instead of a stub.

### Fixed
- The auto-propose tool for dive groups piled every beginner onto a single
  instructor instead of splitting them across all available instructors.
- A palanquée could end up with two "leaders" if a second member was
  promoted; promoting someone now properly replaces the previous leader.
- "Validate Groups" on the dive-group planner hung on "Checking…" forever —
  a server error with no on-screen feedback — as soon as an event had any
  real dive group.
- The fiche de sécurité PDF's palanquée table went visually out of
  alignment from the second group onward.
- Drag-and-drop on the dive-group planner's board silently did nothing on
  the main board — a stale element reference meant it never received the
  drop.
- The "Level colors" legend showed a literal `@icon('★')` instead of a star.
- Document-library badges had missing translations and an icon-visibility
  bug.
- Intake scans that couldn't be auto-matched are now bureau-only, not
  visible more broadly.
- The event calendar header row no longer overflows on phones.
- The folded venue-details summary now shows the event time; its toggle is
  a solid button instead of outline-only.
- Legacy medical-certificate sync wrote files to a path unreachable via
  Storage.
- Traffic-stats: uptime monitors are classified as bots instead of counted
  as real visitors; overlong URIs are truncated instead of crashing the
  backfill; Caddy's access-logger name is matched by prefix instead of
  requiring an exact value.

## 2026-11-27 — prod at 392552a

### New
- New "trip" event type, alongside the existing "dive" type, with its own
  colour in the calendar/legend/planner.
- The event calendar's month view highlights today's cell with an
  inverted, brand-colour background instead of just a small bold date
  number; day cells got more breathing room, and on phones the grid now
  stacks into full-width day cards with a weekday label.

### Changed
- "Email participants" is now offered to any instructor, not just
  bureau or the event's own assigned instructor/assistants.
- "show/hide cancelled" (and the cancelled list it reveals) on an
  event's participant list is now visible to everyone, not privileged
  users only.
- Gear lending on an event's participant list is now shown and enforced
  only on dive/trip events (previously bureau-only and shown regardless
  of event type); it's now open to any instructor or bureau.

### Fixed
- An event's "Instructors" roster split followed a stale, never-updated
  legacy role field; a member once promoted to instructor and later
  demoted kept showing under "Instructors" forever. It now follows the
  live role.
- Unregistering someone else's registration had no authorization check
  at all server-side, and the button only showed for bureau/the event's
  own instructor. Now enforced and offered to: bureau, any instructor,
  the event's own instructor/assistants, whoever registered that
  participant, and their family/guardian.
- The registration/cancellation audit line on an event's participant
  list read generic "by :name" for both actions, making a
  registered-then-unregistered history ambiguous. Now reads
  "Registered by" / "Unregistered by" (French: "Inscrit par" /
  "Désinscrit par").

## 2026-11-27 — prod at 0245efb

### New
- Each member now gets a separate highest-level "star" for scuba and
  freediving certifications, instead of one star shared across both —
  the FFESSM brevets import keeps these up to date automatically.
- The member directory's level filter now matches a member's starred
  (highest) scuba or freediving level, with separate dropdowns for
  each, instead of the old free-text level field. Dropdown options
  only list levels someone in the active roster actually holds.
- The member directory now shows an Age Category column (same age
  brackets as the Age filter).

### Changed
- The member directory's "Status" column now shows nationality
  instead, and the member-status filter was removed from the
  directory page; the Age filter is now labeled "All Age Categories".
- The FFESSM brevets import now recognizes "Pass Apnéiste" without its
  "(ATP)" suffix, and its junior-diver/apnea-pass level codes were
  aligned with the club's existing legacy codes.
- Assigning a licence scan (manually or automatically) now also clears
  any outstanding pending-renewal flag on that member.
- A group alias now accepts a member's verified secondary address.

### Data changes
- A one-off backfill starred each member's highest-ranked scuba and
  freediving certification where no star existed yet in that track —
  it never overrode an existing star, even one that looked wrong.
  Members with a star that looks misplaced were left untouched for
  manual review.
- The federation's apnea-pass level row was renamed from `APA` to
  `ATP` to match the FFESSM export's own code.

### Needs attention
- A short list of members whose existing scuba/freediving star looks
  like it's on the wrong level (not the highest they hold) was
  identified before this deploy and needs a manual look — ask if you
  want that list again.

## 2026-11-26 — prod at cca5c11

### Added
- Bureau/instructors see a "Recent event changes" recap at the bottom of
  the calendar page — who moved/retitled an event and when.

### Fixed
- App boot no longer crashes before the database exists (hit CI's
  `composer install` and any fresh checkout).
- A member with an FFESSM licence obtained directly through the
  federation is no longer charged the club's FFESSM licence fee.
- Homepage article/classifieds cards now show the viewer's own locale
  instead of always showing the source language, matching the article
  page itself.
- The event-communication Communications panel no longer splits one
  inbound message into two entries, and no longer shows raw/double-
  escaped HTML instead of readable text.

## 2026-11-25 — prod at b30e1ad

### Fixed
- The Document Intake licence-scan drop area was rejecting scanned PDFs
  (common for FLASSA cards), forcing a detour through the generic
  upload area with no federation picker. It now accepts PDF the same
  as a photo.
- The Document Intake results table now updates itself every few
  seconds while a file is still being classified, instead of needing a
  manual page reload to see it land.

## 2026-11-25 — prod at 69cc063

### New
- A new "FFESSM Brevets Import" tool lets you upload the federation's
  "Liste des brevets" export and have it update members' certification
  history and licence numbers automatically.
- Document Intake now has dedicated drop areas for federation licence
  scans, bank statements (PDF or the bank's xlsx export), and FFESSM
  brevets imports, instead of separate menu items — picking a federation
  up front for a licence scan routes it straight through instead of
  waiting for manual review.
- Bureau can now delete a superseded (replaced) medical certificate
  directly from a member's profile; it goes to the recycle bin
  (Admin → Trash) like any other delete, so it can still be restored.
- Activating a personal mail alias now lets bureau_master type a custom
  address instead of always using the first name — useful when two
  members share a first name, or to match an address already in use
  under the old system.

### Fixed
- The "Cotisations" family dropdown was showing the parent's first name
  instead of the selected family member's.
- The "Add a Family Member" picker was limited to the 25 members with
  the most similar-sounding surname, hiding people it should have found.
- A member registered for an event requiring an active federation
  licence, but held pending one, was invisible on the event page to
  everyone — including bureau_master — with no way to re-check or
  confirm them once the licence was added.
- The FFESSM brevets import now matches a hyphenated double surname on
  file against the federation export's space-separated form.
- The personal mail alias activation form now shows the real configured
  domain instead of a placeholder.

## 2026-11-24 — prod at 4c9557f

### Fixed
- Mail alias builder: saving a new alias could 405 ("Oops! An Error
  Occurred") if the page had been reloaded after a previous "Edit" click
  without cancelling it first — some browsers restore a hidden form field
  independently of the form's own action, leaving the two mismatched. The
  builder now resets to a consistent state on every page load.

## 2026-11-24 — prod at ac7e939

### New
- Mail alias builder: a "Prospects (all mailing-list contacts)" checkbox
  reaches every currently-subscribed mailing-list contact without having
  to name each one — added on top of any matched properties, not ANDed
  with them.

### Fixed
- Mail alias tags containing a dot (e.g. `members.b`) were silently saved
  without it, breaking compatibility with the legacy dot-separated alias
  names. Dots are now preserved.
- Mailing List Contacts page now links back to Mail Aliases management.

## 2026-11-24 — prod at 58ade7e

### Fixed
- `admin/guardians` (Minors & Parental Consent) returned a 500 for any minor
  with a guardian attached — the unlink button's link pointed at a pivot
  row id that was never exposed by the relationship. Fixed.

## 2026-11-24 — prod at 51e3f5c

### Fixed
- Medical certificate ZIP export: a legacy scan was no longer excluded once
  skipping depended on matching the person, not just the exact file path —
  someone whose certificate had been re-uploaded still got their old,
  superseded scan exported alongside the current one, under its original,
  inconsistent filename. Legacy files are now matched by person and, when
  matched to a member account, renamed to the same LASTNAME Firstname date
  convention as DB-tracked certificates.

## 2026-11-24 — prod at c39f355

### New
- SDI and TDI added as certification federations (admin → Federations),
  each seeded with their full official certification progression —
  diver, instructor and specialty levels — so members can record SDI/TDI
  certifications the same way as PADI, SSI, CMAS, etc.

### Changed
- Added the missing French translations for everything shipped in the
  previous release (mail aliases, mailing-list contacts, admin nav).

## 2026-11-24 — prod at 3775f04

### New
- Dynamic mail-alias builder (admin → Mail Aliases): build a club alias from
  tickable criteria (current member, bureau, instructor, training levels,
  etc.), named member include/exclude overrides, and several tags sharing
  one alias. Bureau members can also activate their own personal vanity
  alias from their profile.
- "Mailing List Contacts": a bucket of email addresses for people who've
  shown interest but never registered an account, manageable from
  admin → Mailing List Contacts and selectable into any alias alongside
  real members. Each contact gets a one-click, self-service unsubscribe
  link on their own copy of every alias message; registered members never
  see this and are unaffected.
- Every alias-forwarded message now carries a short footer (English and
  French) explaining why the recipient received it; mailing-list contacts
  additionally get their unsubscribe link there.
- `admin/settings` → Technical → "Email & Forwarding": manage the site's
  default From address/name, default Reply-To, the inbound alias base
  address, and a table of forwarding rules — mail arriving at a configured
  address is forwarded unconditionally to its targets, bypassing the
  normal alias/sender-authorization check. Replaces the old single
  `INBOUND_MAIL_CONTACT_REDIRECT` env var (never actually configured) with
  an admin-editable table, so any address can get this treatment — not
  just the contact mailbox — without an `.env` edit or a restart.
- Self-service family grouping: adults can form a shared household and act
  for each other on event registration, medical-certificate upload, and
  dues; a family's single bank transfer covering several members' dues can
  be reconciled as one lump sum instead of matched member by member.
  Minors can only be added by someone who already holds guardianship.
- Members can self-enroll their own training level (N1/N2/N3) and flags
  (RIFAP, NITROX, QUALIFS) from their diving profile tab, instead of
  needing an instructor to enter it by hand.
- Event page: communications sent to participants now show as one thread
  per message (not one card per recipient), with a per-recipient delivery
  status and a bureau-only option to edit a communication's displayed text.
- `board@` now works as a plain synonym for `bureau@`.

### Changed
- A member can now authorize sending to a bureau/instructor-restricted
  alias from any verified secondary email on their profile, not just
  their primary address.
- Admin → Payments list: member names link to their profile.
- License counting now only considers active members (lapsed "former"
  accounts no longer count against the cap); the member list gained a
  sortable "last activity" column and a housekeeping archive action for
  stale accounts.
- Every forwarded alias message is now logged per recipient instead of
  once per batch, and records which mail provider actually handled it.

### Fixed
- Mail to the public contact address (`info@clubcep.eu`) was silently
  dropped by the inbound pipeline: it isn't a club-internal alias, so it
  fell through to the bureau/instructor sender check and anyone outside
  the club got logged as "rejected" and never reached anyone. A forwarding
  rule for that address now bypasses alias resolution and the sender check
  entirely (see above).
- A message sent to two club aliases at once (e.g. one as To, one as Bcc)
  could silently drop the Bcc'd alias and process the visible one twice
  instead.
- Event communications could render out of order when several were logged
  within the same second — the normal case for a message forwarded to
  many participants at once.
- A newly created event's participant email address could come out in the
  wrong format for domains using plus-addressing.
- The medical certificate export (zip) could include a member's old,
  superseded certificate alongside the current one, and a certificate
  imported from the legacy system could appear a second time under an
  un-renamed name because of a storage-path mismatch. Exported filenames
  are now consistently "Lastname Firstname exam-date".
- A medical certificate imported through the admin "incoming files" tool
  never became the member's official current certificate.
- Mail-provider rotation (Resend/Mailjet/Brevo) could mis-record which
  provider actually sent a message, and the secondary Resend account could
  silently reuse the primary account's connection instead of its own —
  affected only internal usage logs/stats, not delivery.
- Bank reconciliation import (XLSX upload, pasted text, and AI-extracted
  PDF text) re-added every previously-seen statement line as a new,
  unmatched transaction on every re-upload, since the bank's export is
  always the full account history rather than an incremental diff.
- The dues/action-checklist showed a certificate's expiry date where it
  meant to show the exam date.

### Needs attention
- Bureau should look over the new "Mailing List Contacts" page and the
  alias builder's contact picker before relying on it for a real campaign.

## 2026-11-11 — prod at 8470271

### New
- Bank reconciliation: an "Action Checklist" page listing who paid this
  season and what's still outstanding on their file (medical cert,
  FFESSM/FLASSA licence renewal, insurance registration), and a
  "Recognize this person" option on an unmatched bank transaction for
  when no reference or pending due matches — it remembers the
  account/name for next time and auto-confirms the payment when the
  amount cleanly matches a season fee.

### Fixed
- Linking a bank transaction to a member by typing their name could
  silently fail to register anything if what you typed wasn't a
  byte-for-byte match (case, accents, spacing) to the suggestion — the
  page looked unchanged with no error shown.
- A bank transaction with no counterparty account/name on the statement
  itself was still told you "this account/name is now linked... for
  next time" after identifying the member — there's nothing to
  remember on those, and it now says so.
- "Last Dive Date" on a member's profile was a disabled value computed
  only from club-organised dive-event attendance, so it went stale for
  anyone diving outside those events and couldn't be corrected. It's
  now a normal editable field (the club-event date is still shown as a
  hint).

## 2026-11-07 — prod at 72d48db

### Data changes
- Ran the regulator/BCD spreadsheet import on production: 21 regulators
  and 25 BCDs created in Equipment (previously only tanks existed), each
  with `short_number` set so gear-lending shorthand (e.g. `jm7`) resolves
  immediately. Matches what was imported on staging.

### New
- Equipment loan quick-entry on the event page now supports gear shorthand
  for tanks, regulators, BCDs, and weights (e.g. `t14 r22 j36m 2w`), with
  alphanumeric tank/regulator codes (e.g. `tM4`) matched exactly — a tank
  numbered `7` and one numbered `M7` are treated as different items. BCD
  sizes are optional and matched against the equipment's recorded size
  when given.
- Admin equipment import from the club's spreadsheet inventory (regulators
  and BCDs), plus a one-time backfill of `short_number` from existing tank
  names, run on both staging and production data.
- The event page's venue/dive-site details now fold to a one-line header
  once you've already seen that event or attended another event at the
  same location, giving registrations more room — most useful on mobile,
  where it skips the full dive-site card entirely.
- Per-locale translation editing, HTML source access, and safe inline
  images for article translations.

### Changed
- Event page layout rebalanced (registrations get equal or more width
  than the venue/dive-site column) and the deposit schedule moved below
  registrations instead of under the venue details.
- Gear quick-entry now submits on Enter, not just on click.
- All 15 supported languages (DE, ES, PT, EL, ET, LB, IT, NL, PL, HU, RO,
  SK, FI) now have full member-facing translation coverage — navigation,
  footer, event registration, equipment loan, payments, dive groups,
  photo uploads, and the dive-site details — instead of falling back to
  English on most of the app outside French. Each went from 674 to 1230
  translated keys.

### Fixed
- The language switcher silently failed for Greek, Estonian, and Romanian
  — it checked a stale hardcoded locale list instead of the site's actual
  enabled-locales setting, so clicking those languages did nothing.
- Several German/Spanish/Portuguese strings were flatly wrong from a past
  machine-translation pass (e.g. "To" translated as a conjugated "to
  have" — HAT/TIENE/TEM — instead of the preposition; Portuguese "ID" read
  as nonsense). Also corrected a few Brazilian-Portuguese terms to
  European Portuguese.
- Estonian and Finnish had severely corrupted base translations from
  before this session — values shifted onto the wrong key, with leaked
  HTML fragments rendering literally in the UI (e.g. the Estonian
  "Unregister" button read "Log out", the deposit schedule heading read
  "Diving/Pool/Training"). Both fully re-translated from scratch.
- The admin equipment list's single-item "return" action never notified
  the member by email, unlike the newer "return by code" flow — now it
  does.
- Licence-renewals "done" action now sets the Request Date and gives
  real success/error feedback instead of a silent no-op.
- A crash on stale remember-me cookies (Laravel bumped to 12.71.0).

### Dependency updates
- laravel/framework, symfony/http-foundation, symfony/yaml, vite, axios,
  source-map-js, follow-redirects — routine security/maintenance bumps.

## 2026-11-06 — prod at e3577f6

### New
- A federation-gated event now flags licence non-compliance for
  already-confirmed/waiting participants too (previously only checked at
  the moment of registering), and for the event's assigned
  instructor/assistants, who bypassed the check entirely before — purely
  a visual warning, no registration status changes.

### Changed
- The "holds FFESSM licence directly with the federation" checkbox moved
  from the profile Info tab to the Licence Overview tab's FFESSM row.

## 2026-11-06 — prod at b8eca46

### New
- Bank Reconciliation: a member who paid their cotisation without first
  clicking "I commit" on the renewal flow no longer dead-ends — the
  transaction page now offers a one-click "Create & confirm" when the paid
  amount cleanly matches their status + insurance pricing, or a clear
  mismatch warning instead of silently trusting the paid amount.
- Confirming a membership payment now flags the relevant federation
  licence(s) as pending renewal, so the member shows up on the licence
  renewals queue — this never happened automatically before. A new
  "Holds FFESSM licence directly with the federation" checkbox (profile
  Info tab) excludes members who don't go through the club for FFESSM.

### Fixed
- Cotisation communication parsing (category/insurance) silently dropped
  the insurance line whenever the bank text wrapped mid-word (e.g. "lois
  ir1top" for "loisir1top") — seen live, under-computing a due amount by
  exactly the insurance tier's price.

### Needs attention
- The two members who hold FFESSM directly with the federation need the
  new "Holds FFESSM licence directly" checkbox ticked on their profile so
  they don't get wrongly added to the FFESSM renewal queue going forward.

## 2026-11-06 — prod at 5d3dfd4

### New
- Licence renewal queue: a bureau page listing members with a pending
  FFESSM/FLASSA licence request, showing their last medical certificate
  (including whether it was validated with a reviewer comment), age, amount
  due, and insurance level — with independent per-federation bulk "done"
  actions instead of saving one member at a time.
- Events can now require an active federation licence to confirm a
  registration; without one, the registration is held as "pending licence"
  until a bureau member rechecks it.
- Ledger inbox: clicking a counterparty now filters the list in place (with
  a page-size choice that persists); the Review screen gained its own
  counterparty/date filter.
- Confirming a bank-reconciliation match now remembers that account, so the
  next transaction from the same person matches automatically.

### Changed
- The bank-transfer communication shown to members for their dues is now
  plain words (e.g. "DUPONT Jean Cotisation 2027 Actif Loisir 2") instead of
  a machine-style code.

### Fixed
- Federation licence/age-based pricing (FFESSM band, FLASSA minor discount)
  is now always measured on 1 January of the season, regardless of a
  leftover per-item override from an old policy — a member turning 16 just
  after New Year was incorrectly still priced as a minor.
- Searching the admin Members list (and the member Directory) would get
  stuck on the first search term typed in a session — every search after
  the first one silently reused the original query. Typing a new search now
  always searches for what's actually in the box.

### Data changes
- Restored a Season (2027) row that had been accidentally soft-deleted — no
  visible symptom other than season-specific settings (minor-fee rules, the
  Jan-1 pricing anchor) silently falling back to defaults for that season.
  If Season 2027 behaves oddly again, check `Season::withTrashed()`.

### Needs attention
- If any event was flagged to require a federation licence before today,
  double check a real registration against it once on prod.

## 2026-10-09 — prod at 7ac9a67

### Fixed
- **Root cause found for the iPhone upload failures (this entry supersedes the
  "backgrounding the camera" theory below — it reproduced with an existing
  photo too, no camera involved).** The service worker (`public/sw.js`)
  intercepted every `navigate`-mode fetch to serve an offline fallback, but a
  `<form method="POST">` submission that reloads the page is *also*
  `navigate` mode, not just GET page loads. Re-dispatching that request from
  inside the service worker hits a long-documented iOS Safari/WebKit bug that
  silently drops the POST body and sometimes the Cookie header — the actual
  explanation for both this and the September avatar-upload incident, which
  that fix only papered over with a friendlier redirect. The service worker
  now only intercepts GETs; every POST/PUT/etc. reaches the network exactly
  as the browser built it.

## 2026-10-09 — prod at 8b45a72

### Fixed
- **A medical-certificate upload from an iPhone silently failed to save** —
  initially traced to the same iOS Safari session-cookie drop behind the
  September avatar-upload fix (the browser sent an empty, cookie-less
  request); see the entry above for the actual root cause, found once it
  recurred with an existing photo. The existing graceful bounce-back already
  caught it, but nothing recorded that it happened; a recurrence now shows up
  in the log instead of needing a raw access-log search to confirm.

### Needs attention
- None for members — this was a visibility/ops improvement. If the same
  "please try again" bounce is reported again, check `laravel.log` for
  "CSRF/session mismatch bounced back to a fresh page" to confirm it's the
  same pattern before digging further.

## 2026-10-09 — prod at 0b5e749

### Changed
- **Kanban board (Actions): moving a card, discarding it, adding a comment, or
  adding a new card no longer reloads the page.** Every click now saves silently
  in place — the board stays where it was, nothing flashes or resets.

## 2026-10-06 — prod at a155bb8

### Fixed
- **Trial dive requests had no alert to the bureau.** Submitting the inline "leave
  your details" form (e.g. from an article) only wrote a row to the trial-requests
  list — nothing told anyone a new request existed unless someone happened to check
  that admin page. Every submission now emails the bureau (master/finance/technical)
  with the requester's name, email and phone.

## 2026-10-03 — prod

### New
- **Connection log (Admin → Logins → Activity): search page visits by URL/path pattern.**
  Previously only "what did this one member do" (look up their full trail) was possible.
  A new text field searches every member's page visits for a matching path within the
  3-day retention window — the reverse lookup, "who browsed a page matching this?". Combines
  with the existing member filter when both are set; the results table gains a Member column
  only when a search can span more than one person.

### Fixed (SonarCloud quality gate)
- **Permissive file-upload size limits** (php:S5693): lowered 4 upload endpoints (bank
  statement import, document intake, licence scans, receipts) from 10MB to 5MB — still
  generous for what they actually receive, and under SonarCloud's 8MB threshold. Two
  endpoints that genuinely need more (event-photo/video gallery uploads, up to 100MB) were
  left as is — shrinking those would have broken real video uploads to satisfy a linter.
- **CI**: added `--ignore-scripts` to the build job's `npm ci` (githubactions:S6505), so a
  compromised package's install-time script can't run. Verified first that this doesn't
  break the actual build (esbuild, a Vite dependency, ships a postinstall, but the build
  completed cleanly without it — its platform binary resolves via `optionalDependencies`).
- **Accessibility: ~260 form controls with no accessible name** (Web:InputWithoutLabelCheck,
  the largest single finding family in the backlog at 558 total) across every admin/member
  screen with 10 or more instances — settings, seasons, trip settlement, dive sites, dive
  group rules, events, fee components, licence editing, articles, event automation rules,
  federation levels, vote group creation, buddy requests. Purely additive `aria-label` or
  `for`/`id` attributes, no visual or behavioural change; verified with `artisan view:cache`
  (no Blade syntax errors) plus each area's existing test suite. The remaining ~300 are
  spread thinly across many more files and were left for a follow-up pass.

### Fixed
- **Medical certificate exam date** had no default on the upload form, inviting mistakes —
  caught live when a member's cert showed 01/01/2026 as the exam date (confirmed, via the
  upload's own deterministic filename, that this was genuinely typed in, not an OCR guess).
  The date field now defaults to today. The bureau review screen also showed this date
  read-only with no way to catch or fix a wrong one before validating — it's now editable
  there too, pre-filled with the current value, submitted alongside Validate/Reject; a blank
  submission never wipes an existing date.

## 2026-09-25 — prod

### Fixed
- **Ledger: confirming a line silently dropped its group.** The group box next to a row
  can hold a suggestion or a typed name the user never separately clicked "Assign" on —
  it looks already "set" in the UI, but only Assign actually submitted it. Confirm now
  folds in whatever's showing there. This bug had been present since the ledger's first
  real use; **134 already-confirmed transactions** (72 Juan-les-Pins, 39 Oman, 17 Cap Vert,
  4 Rochefontaine, 2 Todi) were repaired directly on production using the same
  match-or-create-by-name logic as the fix itself — nothing guessed.
- **Transactional emails (password reset, email verification) were branded as the generic
  app name and always in English**, regardless of the recipient's language — a French
  sender paired with English, genericly-branded content reads as a phishing mismatch to
  spam filters. Now branded with the club's own name and physical address (both already
  configured via Theme Settings, just not wired into these emails), sent in the member's
  preferred language (French by default), with French translations added for the built-in
  notification text.

## 2026-09-22 — prod

_Data-only change already applied on production (2026-09-21): 21 members' IBAN filled from the 2026 bank export (payees of the club's own reimbursements); 2 already held the same value. Nothing was overwritten._

_The membership-renewals-and-earlier block below reached production earlier today as a side
effect of deploying the kanban board directly from its feature branch (which was based on the
then-current `main`) rather than via the usual `main` → prod path — worth knowing since it
wasn't announced as its own release at the time. Confirmed working (health check, a real page
load) before building further on top of it._

### New
- **Ledger** (Admin → Finance → Ledger, bureau_master only): import the bank's own `.xlsx`
  account-history export (chosen over its CSV export, whose character encoding is inconsistent
  between exports — the `.xlsx` carries real dates, amounts and accented text with no guessing).
  Each line is checked against the running balance within its statement, deduplicated against
  earlier imports, and classified: deep green when it matches a known amount, light green when
  the counterparty and purpose are known but there's nothing to check against, amber to confirm,
  red when nothing is recognised. Fixed tags (from the club's own accounting categories) and
  variable "fill once, apply to several lines" tags (`#for: ___`, `#covers: ___`…) can be
  applied singly or in bulk; a name-only "Group? Cap Vert…" suggestion turns into a real
  operation (a trip, a closed loop, a recurring cost centre) in one click, never automatically.
  A statement balance-check table sits at the bottom, per source file.
- **Actions from compte-rendus** (Admin → Content & comms, bureau_master only): a kanban board
  (To do / In progress / Done) of action items extracted from the club's meeting minutes. A
  background task on production (the documents live there) picks one unprocessed compte-rendu
  every 3 hours, extracts its text and asks an AI model for the actions and who's responsible,
  and posts the result onto the board. A card links back to its source document and date, and
  can be moved between columns or discarded as obsolete without being deleted.
- Members Directory (`/members`): a **Level** filter, matching either the scuba
  (`certification_level`) or the apnea (`apnea_level`) field — a level like "N1" can live in
  either depending on how the member's data was entered.
- **Membership renewals screen** (Payments → Membership renewals): every current member who
  has not paid the season, with the amount to expect — their commitment if they made one,
  otherwise their status and last season's insurance at this season's prices. A green
  "Received" button confirms that amount; typing another amount tells you which insurance
  option it corresponds to (or refuses it and lists what the member could owe). A paid
  membership marks the season as paid on the member, including when it is confirmed from
  bank reconciliation. "Paid another way" on each row records that a member paid whatever
  the amount or channel (cash, an unreconciled transfer, other), with an optional note.
- **Insurance to register** (Payments → Membership renewals → Insurance to register): every
  paid membership that carries an insurance option, in the order it was paid, with per-option
  totals and a tick to record that it has been registered with the insurer. Next season's
  proposal starts from the insurance paid the season before.
- Honoraire members are marked as paid for the season automatically from 1 October.
- **Phone numbers** (profile, emergency contact, registration, new member): a country-code
  selector ordered by club usage (Luxembourg, France, Belgium, Germany, Finland…) and a
  formatted number field. Typing "00" or "+" picks the country from the code.
- **Honoraire: "No licence" option** on the dues calculator, only shown to Honoraire
  members. Ticked, they pay nothing (no FFESSM licence, FLASSA or insurance); unticked
  they are charged the licence they need.
- Members roster: **"Actif" is now a filter** listing every member in good standing this
  season (paid the current season, or honoraire), regardless of status.
- **Ledger**: groups and tags are now type-or-pick comboboxes — typing a name that doesn't
  exist yet creates it and applies it in the same step, instead of only offering the fixed
  seeded list. Applied tags can be removed (×) and are coloured red/green by what the club
  is expected to do (pay vs receive), independent of the line's own amount sign. Tagging,
  grouping or removing either from an amber/red line re-checks it immediately — it can turn
  green on the spot, or its explanation refreshes to say what's still missing. A transaction
  can exceptionally belong to more than one group (e.g. one van-rental invoice split between
  two outings). A new **Review by tag / group** screen (Ledger → "Review by tag / group")
  shows every tag and group as a clickable, usage-counted cloud; selecting any combination
  lists the matching lines with a running +/− sum, to check a group of expenses balances out.
  Every row action (confirm, tag, untag, create a tag, assign/remove a group, bulk-confirm)
  now saves silently via AJAX — the row updates or disappears in place, no page reload.
- Member profile, Private tab: a new **Account holder name** field, for when a member's
  payments come from an account not in their own name (a spouse's or parent's) and the bank
  statement won't show a usable IBAN. Saving it — or the pre-existing IBAN field, which
  previously went nowhere — now feeds the ledger's counterparty matcher directly, so a
  member's payments are recognised from the first imported statement line instead of only
  after the ledger's own fuzzy name-matching first happens to succeed.
- **Ledger**: a "Reviewed" view (Ledger → "Reviewed (N)") lists already-confirmed lines,
  most recent first — the way to go back and check or undo a past confirm. Read-only besides
  an Unconfirm action, which sends a line back to the inbox.
- **Kanban board**: each card gets a stable left-border colour derived from its "responsible"
  name (the same person always gets the same colour, no colour list to maintain). A new
  "+ Add a card" form lets a bureau member create a card by hand, without waiting for
  extraction; a manually-added card has no source compte-rendu and shows a dashed outline
  to mark it as such, next to the AI-extracted ones. Each card can also carry a flat,
  dated progress log — a short note plus the author's initials, oldest first — to record
  what's happened on it over time without editing its title or context.

### Changed
- Sympathisant pays the nominal amount whatever the age (no under-18 reduction).
- **Ages are now measured on 1 November** (the start of licence ordering) instead of
  1 September: FFESSM licence band, FLASSA and the under-18 share of the cotisation.
  Someone turning 12 in September or October is now priced as 12.
- "Actif" is no longer offered when creating a member or editing a profile (a member who
  already has it keeps it displayed).

- Members Directory (`/members`): the age filter is now five single-condition options
  (< 12, < 14, < 16, < 18, 18 and over — matching the ages the club's own course levels and
  badges are gated at) instead of ten-year brackets.
- **Kanban board**: opened to every bureau role (bureau_master, bureau_finance,
  bureau_technical) instead of bureau_master only, and dropped from the red "super high
  privilege" nav styling it shared with Votes, which was specifically meant to signal that
  narrower tier.

### Data changes
- Payments gain a payment method, a note and an "insurance registered" date (new columns, empty for existing rows).
- The FLASSA licence age date moved from 1 September to 1 November (one row).
- Two new tables for the ledger (`ledger_transactions`, `ledger_counterparties`, `ledger_tags`,
  `ledger_operations`) and one for the kanban board (`kanban_cards`); both start empty on
  production. The ledger's fixed tags and the club's known recurring non-member counterparties
  (Steinfort, the insurer, the two FFESSM federation senders, Luxair…) are seeded.
- `ledger_tags` gains a `direction` column (in/out, seeded per tag's real-world meaning).
  A transaction↔operation is now many-to-many (new `ledger_operation_transaction` pivot;
  the old `ledger_transactions.operation_id` column is dropped, data carried over).
- `member_details` gains `account_holder_name` (nullable, empty for existing rows).
- `kanban_cards.source_document_name` is now nullable (null marks a manually-added card).
- New env var `CLUB_CONTACT_EMAIL` (a real, monitored inbox — see Fixed, below).
- New table `kanban_card_comments`, empty until the first comment is added.

### Fixed
- Background jobs that run longer than a minute (article translation) were killed
  whenever the queue scaled its workers down, then reported as failed an hour later.
  Workers now get up to 30 minutes to finish; this cleared the "50 failed jobs"
  health warning on staging.
- The weekly backup's health signal no longer reports success when the backup itself
  failed; a failure now shows on the dashboard and the external monitor.
- A page-load toast for a "your changes were saved"-style message silently failed everywhere
  (the function it called was defined lower in the page than where it was first used) — it
  still showed as a plain banner, so this was invisible unless you had the console open.
- The ledger's statement balance-check table merged two different files' identically-numbered
  statements (e.g. both exports call their first statement "1") into one row.
- Every per-row ledger action (tag, confirm, assign a group) was silently submitting the
  bulk-confirm form instead — the whole table sat inside that form, and a browser drops a
  nested `<form>`'s own boundary. Fixed with a standalone bulk-confirm form the checkboxes
  associate to by id; the previously-affected 5 real "Cap Vert" duplicate operations already
  created on production from this were merged back into one.
- Accepting a name-only group suggestion (e.g. "Cap Vert") always created a new operation
  even when one by that name already existed, so two rows accepting the same suggestion
  before a page refresh produced two operations instead of sharing one.
- Bulk-confirming a selection where nothing was eligible (amber/red rows) said
  "0 line(s) confirmed." with no explanation, read live as the button being broken. Ineligible
  rows' checkboxes are now disabled with a tooltip, and the flash message says explicitly how
  many were skipped and why.
- **Kanban board stayed empty on production.** Two causes: the compte-rendu extraction task
  had two silent-failure paths (an empty or non-JSON AI reply) with nothing logged, so a
  stuck document was retried every 3 hours forever with no clue why — and since the newest
  unprocessed compte-rendu is always retried first, it blocked every older one behind it too.
  Separately, the scheduler always marked the task's heartbeat as successful regardless of
  its real outcome, hiding the failure from the dashboard entirely (same class of bug as the
  earlier weekly-backup fix). Both are fixed and both are now logged if it happens again.
  Production was also still configured to push every extracted card to staging's board
  instead of keeping its own (an earlier deliberate split, from before the board had its own
  page on production) — switched to local storage, and staging's 53 already-extracted cards
  were copied over so nothing already found is missing from the board people will actually use.
- Tracked-document emails were sent from `clubcep@clubcep.eu` — an alias mailbox meant for
  inbound routing, not a real inbox — so a recipient's reply went nowhere useful. Now sent
  from `info@clubcep.eu` (new `CLUB_CONTACT_EMAIL` config), a monitored inbox.

### Needs attention
- The ledger and the kanban board are restricted to `bureau_master` and marked in red in the
  nav, like Votes — the same convention as the club's other most sensitive admin screens.

## 2026-09-20 — prod at `7476988` (second release, from main)

### New
- Events calendar: the equipment-priority hatch (kids / PN1 / PN2) now shows on the
  Events month view too, with a legend, and clicking a greyed-out day from the
  previous or next month jumps the calendar to that month.
- Automation emails can use placeholders in the subject and body: `{event}`, `{date}`,
  `{time}`, `{datetime}` and `{location}`.

### Fixed
- Once a rule cancels an event, the event's other automation rules no longer send emails.
- An "N hours before" rule found more than 30 minutes late (event moved later, scheduler
  down) is recorded without sending, instead of a stale "2h left" mail.
- Rescheduling an event now makes its automation rules due again at the new time.
  Before, a rule that had already fired (or a registration-close rule after the
  event was moved) silently never fired again.

### Changed
- Automation rules: a registration-close rule on an event that has already started
  is now recorded without running (nothing left to act on).

### Data changes
- The old `automation_evaluated_at` flag on events is replaced by per-rule fire
  records; existing records were converted automatically.

### Needs attention
- A rule that already fired for an event's current schedule stays fired; to re-test
  one, change the event's close or start time.

## 2026-09-20 — prod at `3fca41c` (release/dues-2026-09-20)

A partial release: only the membership-dues work was promoted; the events and
automation changes stayed on staging until the release above.

### Changed
- **Members under 18 pay 50% of the club cotisation.** It was missing: a 12-year-old
  Associé was calculated at 120 + licence instead of 60 + licence. Applies to every
  status (Membre de droit and its sub-cases, Externe); odd amounts round up to the euro.
  The FFESSM licence keeps its own age bands (under 12: 14.50, 12 to under 16: 31.50,
  16 and over: adult) and FLASSA is charged from 18. The age and percentage are set per
  season on the season page ("Under-Age Club Fee"; defaults 18 / 50%). Applies to dues
  calculated from now on; existing dues are not recalculated.
- **Junior and Enfant are removed as statuses**, with the "Jeune" set. A child is a
  Membre de droit (Fonctionnaire, Associé, Assimilé, Famille) or an Externe member; age
  only drives the under-18 share and the licence band. No member held either status.
- Fonctionnaire is now a sub-case of Membre de droit for the cotisation, like Associé,
  Famille and Assimilé (a fee set directly on it still wins). Externe keeps its own rate.
- **"Actif" is no longer offered on the dues calculator** (and can't be committed): it is
  a system status given to new and imported members. The Externe set's default is now
  Externe.

### Fixed
- The dues calculator no longer refuses Externe or Fonctionnaire for a member under 18
  ("The selected membership does not match the member age...") and now states the
  under-18 rule up front; the result shows an "Under 18" line.
- Membre de droit, Associé, Famille and Assimilé calculated 0 for 2027 (no 2027 fee row
  for Membre de droit); added at 120 ("Bureau du 03/09/26").

### Data changes
- Deleted the Junior and Enfant statuses, their 2027 fee rows and the Jeune set (2
  statuses, 2 fee rows). One member parked in the Jeune set (a former member) is now
  unclassified. No member lost a status: counts per status are identical before and after.
- Added the 2027 Membre de droit fee (120) and two season columns for the under-age rule.

## 2026-09-18 — prod at `cbc75b5`

### New
- **Document Intake** (admin): drop licence scans and bank statements on one screen;
  the type is detected automatically and can be corrected per document.
- **Bank reconciliation**: an AI second pass proposes matches the rule-based pass
  missed. It only ever proposes; a bureau member still confirms each one.
- **Event automation**: rules can fire a set number of hours before an event, not
  only when registration closes.
- **Training focus marker**: an event can carry a kids / PN1 / PN2 priority-equipment
  focus, shown as a hatch on the instructor calendar.
- **Library**: create, rename, delete and copy folders and files.
- Licence scans are archived to `archived/licences/` once applied.

### Fixed
- Bank statements from real bank PDFs (multi-line entries, DD.MM.YY dates, +/- amount
  sign) are now read correctly; outgoing transfers are ignored.
- Event dates and times were treated as UTC instead of club time (Luxembourg), so
  registration open/close and automation fired up to 2 hours off.
- A registration-close rule could fire hours early on an event that also had an
  hours-before rule.
- Keyboard focus is now visible on every button; icons are hidden from screen
  readers; only one main landmark per page; reduced-motion is respected; dark mode
  no longer flashes light on load.
- Translation job timing out on long articles.
- Mail provider rotation now survives deploys; a missing Brevo key no longer breaks
  password reset.
- GDPR erasure: legacy erased members are visible for purge, and purging no longer
  fails on audit-log references.

### Data changes
- **Registration open/close times of all existing events were converted from
  "entered as club time, stored as UTC" to true UTC.** Times displayed in the app are
  unchanged; only the instant used for automation and open/closed status was
  corrected (+1h in winter, +2h in summer). 182 events on production.
