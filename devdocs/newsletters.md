## newsletters.md — Newsletter System

### Why this exists

The club sends a monthly newsletter to the whole membership, but no single person should be able to blast every member's inbox unreviewed — hence the 3-approval gate before `send()` is even callable (`NewsletterController::send()` aborts unless `status === 'approved'`). Content is composed from existing `Article` rows (not written from scratch in the newsletter form) so the same article can be reused on the homepage, in the newsletter, and translated once for both. Pre-2026-07 issues were produced outside this Laravel app as hand-built static HTML pages (mirrored at `clubcep.ecb.pm`); `ImportPastNewsletters` backfills those into the same `newsletters` table so they show up in the admin history alongside newsletters composed natively.

## Overview

Rich HTML newsletters composed from article slots, with themed backgrounds, approval workflow, and multi-language delivery. Separate from the email system — newsletters are content publications, not transactional emails.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `newsletters` | Newsletter issues | id, title, month (YYYY-MM), background_image, slots (JSON), decorations (JSON), status, created_by, sent_at |
| `newsletter_approvals` | Bureau approval records | newsletter_id, user_id, approved, comment |

### Status Flow

```
draft → pending → approved → sent
         ↓
       draft (withdrawn)
```

### Slots Schema (JSON)

Each newsletter has 1–5 content slots:
```json
[
  {"position": 1, "article_id": 42, "article_type": "news", "teaser": "Short preview...", "custom_url": "", "slug": "spring-dive-recap"}
]
```

## Controllers

### `Admin\NewsletterController` (Bureau only)

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /admin/newsletters` | List all newsletters with approvals |
| `create` | `GET /admin/newsletters/create` | Compose form — select articles for slots |
| `store` | `POST /admin/newsletters` | Save draft |
| `show` | `GET /admin/newsletters/{id}` | Preview with rendered HTML |
| `edit` | `GET /admin/newsletters/{id}/edit` | Edit draft (blocked if sent) |
| `update` | `PUT /admin/newsletters/{id}` | Update draft |
| `destroy` | `DELETE /admin/newsletters/{id}` | Delete a newsletter |
| `submit` | `POST /admin/newsletters/{id}/submit` | Submit for approval (draft → pending) |
| `withdraw` | `POST /admin/newsletters/{id}/withdraw` | Creator pulls back (pending → draft) |
| `approve` | `POST /newsletters/{id}/approve` | Bureau member approves (3 required) — note: this one route lives in `routes/web.php`, not `admin.php` |
| `send` | `POST /admin/newsletters/{id}/send` | Send to all verified members |
| `preview` | `GET /admin/newsletters/{id}/preview-email` | Render the email HTML standalone, for review |
| `testSend` | `GET /admin/newsletters/{id}/test-send` | Send a one-off test copy |

## Approval Workflow

1. Creator composes newsletter (selects articles, background, decorations)
2. Creator submits for approval → status becomes `pending`
3. Three different bureau members must approve (creator cannot self-approve)
4. Once 3 approvals reached → status becomes `approved`
5. Any bureau member sends → queues emails for all verified users

## Sending

- `NewsletterController::send()` renders HTML per-user at send time (`renderEmailHtml()` / `buildEmailData()`) — it does not reuse a pre-rendered `published_html`; that column is only ever populated by the legacy import (see Key decisions).
- French version always included; if the user's `preferred_locale` isn't `fr`, a translated version of the *same rendered article content* is appended below a `<hr>` separator — so a non-French reader always gets French first, never only their own language.
- One `EmailLog` row per recipient is created with `status: queued` first, then an `afterResponse()` closure sends each queued row and updates its status — so the HTTP request returns immediately instead of blocking on hundreds of sends.
- In staging mode (`config('app.staging_mode')` true, `app.staging_use_smtp` false) each queued row is marked `staging_captured` instead of actually sent (`NewsletterController.php:188-191`) — visible on `/staging-mail`, same convention as the rest of the app's staging-mail capture.
- Each email logged in `email_log` with `template_slug` `newsletter-{id}`.

## Background Images

- **Presets**: stored in `public/images/newsletter/<theme>/` (git-tracked)
- **Custom uploads**: stored via `Storage::disk('public')` in `newsletters/`
- **Generated artwork**: stored in `storage/app/public/newsletters/` — never in `public/`

## Services

### `NewsletterStencilSlicer`
Exists in the codebase (`app/Services/NewsletterStencilSlicer.php`) but has **zero callers** — dead code. The actual rendering path is `NewsletterController::buildEmailData()` + `renderEmailHtml()`, which render the `admin.newsletters.themes.email` Blade view directly (theme folder picked by `str_contains()` matching against `background_image`, no slicing).

## Model: `Newsletter`

- Casts: `slots` → array, `decorations` → array, `sent_at` → datetime
- `creator()` → BelongsTo User
- `approvals()` → HasMany NewsletterApproval
- `approvalCount()` → count of approved=true
- `slotArticles()` → resolves article_ids from slots JSON, eager-loads translations and images

### Key decisions

- **Dual storage is legacy-import-only, not a feature of regular sends.** `published_html` (`database/migrations/2026_06_16_070907_add_published_html_to_newsletters.php:14`) is only ever written by `ImportPastNewsletters` (`app/Console/Commands/ImportPastNewsletters.php:58,75,92`), backfilling the exact static HTML of three pre-Laravel issues. A newsletter composed and sent through `NewsletterController` keeps `published_html` null and is rendered fresh from `slots` + the Blade email theme every time `preview()`/`send()` runs (`NewsletterController.php:224-230`) — the `slots` JSON is the only durable record of a native newsletter's content.
- **Content comes from existing `Article` rows, not newsletter-specific text.** `slots` stores `article_id` references (`Newsletter::slotArticles()`); this reuses the article translation pipeline instead of building a second one for newsletter copy. Per-article translations are produced by `TranslateArticle`, dispatched with a 2-minute delay after any article save (`app/Http/Controllers/Admin/ArticleController.php:131-134`) — the debounce isn't a cancelled timer but a hash check: the job carries the `source_hash` at dispatch time and no-ops if the article changed again before it runs (`app/Jobs/TranslateArticle.php:26-29`), so only the final edit in a rapid-edit burst actually gets translated.
- **Three-approval threshold, enforced server-side on every approve.** `approve()` recomputes `approvalCount() >= 3` rather than trusting a client-sent flag, and explicitly blocks the creator from approving their own issue (`NewsletterController.php:132-144`) — a documented anti-self-publish control, not just a UI nicety.
- **Sends are fire-and-forget after the response, not a queued job class.** `send()` dispatches an inline closure `->afterResponse()` rather than a `ShouldQueue` job (`NewsletterController.php:184-204`), so the admin's "Send" request returns immediately while hundreds of per-user sends run in the same PHP process after the HTTP response is flushed.
- **Theme is inferred from the `background_image` string, not a separate column.** `buildEmailData()` matches `bulles`/`abyss`/`coral`/`arctic` via `str_contains()` against whatever string is stored (preset name or uploaded file path), defaulting to `bulles` (`NewsletterController.php:257-263`) — avoids a migration for a 4-value enum at the cost of a fragile substring match.

### Test coverage

- `tests/Feature/NewsletterWorkflowTest.php` — bureau-only access to the newsletter admin pages; `send()` rejected (403) unless `status === 'approved'`.
- `tests/Feature/AdminNewsletterTest.php` — listing, creation, and that a `sent` newsletter can no longer be updated.
- `tests/Feature/NewsletterFontTest.php` — the `newsletter_font` theme setting (clean/classic/sharp/modern) is validated and restricted to bureau.
- No test currently exercises the 3-approval counting, the staging-capture send path, or `ImportPastNewsletters` — flagged as a coverage gap rather than assumed covered.
