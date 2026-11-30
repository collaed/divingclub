## email.md — Email Pipeline

### Why this exists

The club runs entirely on free-tier transactional-email providers (no paid SMTP budget), each capped at a small daily send volume — so a single provider can't carry a newsletter blast to the full membership. `MailBalancer` spreads sends across four providers to stay under every cap while still delivering password resets and other synchronous mail immediately. On the inbound side, the club's `@clubcep.eu` aliases (`bureau@`, `event-42@`, …) exist so members can reach a group without knowing who's in it; `PollInboundMail` and `InboundMailFilter` turn a single inbound message into a clean, per-recipient forward while stripping the signature/disclaimer noise that would otherwise be duplicated across every recipient's reply chain.

## Outbound (sending emails to members)

### Architecture

Four providers load-balanced via `MailBalancer`, picked by lowest usage-today among those still under their daily cap (ties broken in this order):
1. Resend (primary) — `RESEND_KEY`, 98/day
2. Resend (secondary) — `RESEND_KEY_SECONDARY`, a second Resend account/key, 98/day
3. Mailjet — via local Postfix/sendmail relay (`MAILJET_KEY`/`MAILJET_SECRET` used only for its stats API, not sending), 200/day (≈6000/month free tier)
4. Brevo — `BREVO_API_KEY`, 300/day

A provider is only picked if it has credentials configured (`MailBalancer::isConfigured()`) — an API provider with no key would otherwise be picked in rotation and fail every send, including synchronous ones like password reset, with a 401. If every provider is unconfigured or over its cap, Mailjet is used anyway since it's a local relay needing no API key (`MailBalancer.php:50`). Daily counts are tracked in `MailSendStat` (not cache), so `optimize:clear` on deploy — which runs on every deploy — never resets rotation back to the first provider or silently blows past a daily cap (`MailBalancer.php:30-36`).

`MailBalancer::configureForNext()` selects the next provider and configures Laravel's mailer dynamically before each send. Amazon SES is still registered as a mail transport (`config/mail.php:52-54`) but is not referenced anywhere in `MailBalancer`'s rotation, `mailerNameFor()`, or `currentProviderLabel()` — currently unused.

### Target Groups (6)

| Group | Resolves To |
|-------|-------------|
| All active | members with status in [actif, membre_de_droit, fonctionnaire] + verified email |
| Bureau | members with `detail.bureau_member = true` |
| Instructors | members with `detail.active_instructor = true` |
| Event participants | confirmed registrations for a specific event |
| Training level | members enrolled in N1/N2/N3 |
| By dues year | members with specific cotisation year |

### Templates

`email_templates` table: slug, subject, body (with `{{ variable }}` placeholders).
Bureau can create/edit/delete templates via admin UI.

### Send Flow

```
Admin composes → selects target group → preview → send
  → EmailController::send()
    → MailAliasService::resolve(group) → list of emails
    → For each recipient:
      → MailBalancer::configureForNext()
      → Mail::send() with template + variables
      → EmailLog::create(direction: outbound, status: sent/failed)
```

### Logging

All sent/received emails stored in `email_log`:
- direction (inbound/outbound), to_email, from_email, subject, body (truncated 5000 chars)
- status (sent, failed, forwarded, rejected, pending_review)
- event_id (if related to an event)
- provider (which `MailBalancer` relay — resend/mailjet/brevo — handled this send; nullable)

Inbound forwarding (alias resolution and `MailForwardingRule` redirects alike)
writes **one row per actual recipient**, not one row for the whole batch — a
failure on one address doesn't obscure whether the others went through, and
each row's `to_email`/`status`/`provider` traces that specific send. All rows
from one inbound message share a `batch_id` (`PollInboundMail.php:259,312`) so
the Communications panel still treats them as a single thread.

## Inbound (receiving emails to club aliases)

### Architecture

`PollInboundMail` job (runs every minute):
- Mode 1: **Maildir** — reads files from `/home/inbound/Maildir/new/`
- Mode 2: **IMAP** — polls a mailbox via IMAP (legacy host)

### Alias Resolution (MailAliasService)

| Alias Format | Resolves To | Auth Required |
|---|---|---|
| `members@clubcep.eu` | All active members | Bureau only |
| `bureau@clubcep.eu` / `board@` / `members.b@` | Bureau members | Bureau only |
| `instructors@clubcep.eu` / `members.m@` | Active instructors | Bureau or instructor |
| `event-{id}@clubcep.eu` / `members.s{id}@` | Event participants | Bureau, instructor, or participant |
| `members.pn1/2/3@` | Training groups (self-enrolled level, N1-3 mutually exclusive) | Bureau or instructor |
| `members.rifap/nitrox/qualifs@` | Self-enrolled training flags (independent of each other and of the level) | Bureau or instructor |
| `cep+{tag}@clubcep.eu` | Plus-addressing (any of above) | Per-alias |
| `sas.{name}@clubcep.eu` | Vanity alias → bureau member's personal email + CC club Gmail | Bureau |

### Forwarding Rules (admin/settings → Technical → Email & Forwarding)

`App\Models\MailForwardingRule` (table `mail_forwarding_rules`, managed on
that admin page) lists addresses that aren't club-internal aliases — e.g.
the public contact address, `config('club.contact_email')` — where the
sender comes from the public, who aren't `users` rows and would otherwise
be rejected by the sender-authorization check below. If an enabled rule's
`from_address` matches the message's `to`, `PollInboundMail` forwards it
to the rule's `to_addresses` unconditionally, bypassing alias resolution
and the bureau/instructor sender check entirely, before any of the steps
below run.

### Processing Pipeline

```
PollInboundMail fetches message
  → Extract from, to, subject, body (handles MIME multipart, base64, QP)
  → (forwarding-rule check — see above — short-circuits here if a rule matches)
  → Check subject for (recipients: ...) directive override
  → MailAliasService::resolve(to) → get recipient list
  → Auth check: sender must be bureau or instructor (else → rejected, logged)
  → InboundMailFilter::filter(body, eventId, senderEmail):
    1. DOM-based HTML signature stripping (XPath + config anchors)
    2. Plain text signature dictionary (config/mail_signatures.php)
    3. Global device footers ("Sent from my iPhone"...)
    4. Standard delimiters ("-- \n", "Cordialement", "Best regards")
    5. Quoted reply removal ("On ... wrote:" + blockquotes)
    6. Corporate disclaimer stripping (EU Commission, confidentiality)
    7. Optional AI moderation (flags private/irrelevant content)
  → Forward cleaned body to all resolved recipients
  → Send confirmation to sender ("Your message was sent to N recipients")
  → Log to email_log
```

### Signature Stripping (config/mail_signatures.php)

Per-domain exact anchors to prevent false positive truncation:
```php
'tti-network.com' => ['text_anchor' => 'Keran CHAUSSARD'],
'ec.europa.eu' => ['text_anchor' => 'European Commission'],
'eib.org' => ['text_anchor' => 'European Investment Bank'],
```

### Simulation Mode

Subject contains `(recipients: simulate, bureau)` → sends back a preview of who would receive the email instead of actually forwarding.

## Newsletters

Separate from the email system. Rich HTML newsletters with themed templates:
- `newsletters` table: title, month, status (draft/approved/sent), slots (JSON)
- Approval workflow: `newsletter_approvals` table
- Themes: `bulles`, `abyss`, `coral`, `arctic` — named stencil-image sets, matched from `background_image` (`NewsletterController::buildEmailData()`), default `bulles`
- `background_image` is either a direct custom-image upload (`storage('newsletters')`) or one of the 4 preset theme names, matched via `str_contains()` in `NewsletterController::buildEmailData()` — no slicing/cropping and no AI image generation involved (`App\Services\NewsletterStencilSlicer` exists in the codebase but has zero callers — dead code)
- Rendered HTML is stored directly on the `newsletters.published_html` column, not as a file on disk

### Key decisions

- **Durable per-day send counts, not cache.** `MailSendStat` rows (`date`, `provider`, `count`) back `MailBalancer::nextProvider()` instead of a cache counter, because `optimize:clear` runs on every deploy and flushes the cache — a cache-backed counter would silently reset rotation or blow past a free-tier cap right after a deploy (`app/Services/MailBalancer.php:30-36`).
- **`resend_secondary` is its own mailer name, not a swapped API key.** Laravel caches a resolved mailer per name and the Resend client is registered as an app singleton, so reusing the `resend` mailer name with a different key would keep returning the first client (`config/mail.php:68-74`).
- **`isConfigured()` gates rotation separately from the daily cap.** A provider under its cap but missing credentials would otherwise be selected and fail synchronous sends (password reset, etc.) with a 401 (`app/Services/MailBalancer.php:58-63,64-72`).
- **One `EmailLog` row per recipient, sharing a `batch_id`.** A single failure must not obscure whether the other recipients' sends succeeded, and the `provider` column must trace the relay that handled each specific send — grouping is reconstructed from `batch_id`, not from one combined row (`app/Jobs/PollInboundMail.php:251-257,306-311`).
- **`MailForwardingRule` bypasses alias resolution and the sender-authorization check entirely.** It exists for addresses the public writes to (e.g. the contact mailbox) where the sender is never a `users` row and would otherwise be rejected by `MailAliasService::authorizedFor()` (`app/Models/MailForwardingRule.php:11-16`, `app/Jobs/PollInboundMail.php:299-304`).
- **Signature stripping prefers DOM/XPath over regex for HTML bodies**, falling through to text-pattern matching only when no HTML anchor/separator is found (`app/Services/InboundMailFilter.php:62-71`) — regex-only stripping on arbitrary client HTML (Outlook's blue divider, nested tables) was unreliable enough to need structural matching.
- **AI moderation is best-effort and fails open.** `InboundMailFilter::aiFilter()` only flags `needs_review`; on any provider error, timeout, or missing key it returns `needs_review = false` rather than blocking the forward (`app/Services/InboundMailFilter.php:267-301`).

### Test coverage

- `tests/Unit/MailBalancerHistoryTest.php` — rotation order, daily-limit exhaustion, missing-credentials skip, durability across a cache flush, `resend_secondary`'s distinct mailer name, `currentProviderLabel()`.
- `tests/Unit/MailAliasServiceResolveTest.php`, `tests/Unit/MailAliasServiceMailtoAddressTest.php` — alias synonym resolution; bare vs plus-addressed `mailto:` generation.
- `tests/Feature/PollInboundMailAuthLevelTest.php` — sender authorization per `auth_level` (open, bureau, bureau_or_instructor, group_or_bureau, including verified secondary addresses).
- `tests/Feature/PollInboundMailBccSplitTest.php` — per-maildir-file `X-Original-To` resolution so a Bcc'd copy resolves to its own alias.
- `tests/Feature/PollInboundMailCommunicationDisplayTest.php` — shared `batch_id` across forwarded copies; stored body is plain text, not double-escaped HTML.
- `tests/Feature/PollInboundMailUnsubscribeFooterTest.php` — unsubscribe footer appended only for `MailListContact` recipients, not members.
- `tests/Feature/InboundMailContactRedirectTest.php` — `MailForwardingRule` unconditional forwarding, multi-target rules, disabled rules, no-match no-op.
- `tests/Feature/EmailLogUpdateTest.php` — bulk-editing a communication updates every row sharing its thread; access restricted to bureau.
- `tests/Feature/EmailSendTest.php` — compose-page access control, target-group recipient counts, 30-day log window, dry-run mode.
- `tests/Feature/EventParticipantEmailTest.php` — event alias `mailto:` generation (plus-addressed vs bare).
- `tests/Feature/PersonalAliasTest.php` — vanity `sas.{name}@` alias activation and collision handling.
- `tests/Feature/MailReplyToDefaultTest.php` — default `Reply-To` applied only when the message doesn't already set one.
