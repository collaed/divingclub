## cms-articles.md — Content Management System

### Why this exists

The club writes content once, in French, but the membership spans 15 locales — a bureau volunteer shouldn't have to write (or pay to translate) 15 versions of every news post, safety notice, or trip report. `ArticleTranslationService` automates that, with a free-tier-first provider chain (Cloudflare before DeepL) and a staleness model so an edit to the French source doesn't silently leave other locales showing outdated text. The same `Article` model also covers member-run classifieds (gear for sale, buddy requests) and trip-proposal articles with an embedded vote — reusing one content/translation/comment pipeline instead of building a separate one per content type.

## Overview

13 article types with image galleries, threaded comments, auto-translation to 15 locales, soft deletes, and classifieds with 30-day auto-expiry. Articles can embed votes (trip proposals).

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `articles` | Content entries | id, title, slug (unique), article_type, body (longtext), featured_image, is_published, is_public, expires_at, author_id, vote_id, sort_order, deleted_at |
| `article_translations` | Per-locale translations | article_id, locale, title, body, auto_translated, stale, source_hash, source_word_count, translated_word_count, retries, flagged_at, flag_reason |
| `article_images` | Gallery images | article_id, file_path, alt_text, caption, layout_hint, sort_order — **note**: `caption`/`layout_hint` are real DB columns but are missing from `ArticleImage::$fillable` (`app/Models/ArticleImage.php:22`), so the values `ArticleController::storeGallery()` (`app/Http/Controllers/Admin/ArticleController.php:164-171`) tries to set for them are silently dropped on `::create()` — observed inconsistency, left as-is since this pass is docs-only |
| `article_comments` | Threaded comments | article_id, user_id, parent_id (self-ref), body |

## Article Types (13)

| Slug | Icon | Color | Label |
|------|------|-------|-------|
| `news` | 📰 | #0d6efd | News |
| `history` | 🏛️ | #6f42c1 | Club History |
| `safety` | 🛟 | #dc3545 | Safety |
| `training` | 🎓 | #198754 | Training |
| `regulation` | 📋 | #6c757d | Regulation |
| `trip_report` | 🌊 | #0dcaf0 | Trip Report |
| `trip_proposal` | 🗺️ | #fd7e14 | Trip Proposal |
| `environment` | 🌿 | #20c997 | Environment |
| `gear` | 🤿 | #0077be | Gear |
| `classified` | 🏷️ | #ffc107 | Classified |
| `faq` | ❓ | #adb5bd | FAQ |
| `newsletter` | 📬 | #e83e8c | Newsletter |
| `video` | 🎬 | #e74c3c | Video |

Defined in `Article::TYPES` constant (`app/Models/Article.php:72-86`, verified still 13 entries). `Article::MEMBER_TYPES = ['classified']` (`Article.php:88`) — only classifieds can be created by regular members; everything else needs `manage articles` (bureau), checked in `Article::canBeEditedBy()` (`Article.php:142-149`).

## Controllers

### `Admin\ArticleController` (Bureau)
Full CRUD for all article types. On update, sanitizes the body (`HtmlSanitizer::clean`), calls `ArticleTranslationService::markStaleIfChanged()`, then dispatches `TranslateArticle` delayed 2 minutes (`app/Http/Controllers/Admin/ArticleController.php:131-134`) — see Translation Pipeline below. Note staleness-marking already happens automatically from a model event (`Article::booted()`, `Article.php:63-70`) on any save that changes title/body, regardless of the code path (console command, tinker, this controller) — the explicit controller call is redundant but kept so intent is obvious at the call site.

### `HomeController` (Public/Member)
Displays published articles on the homepage and individual article pages. Shows translations in tabbed UI matching user's preferred locale.

### Member classifieds
Members can create/edit/delete their own classified ads via `ClassifiedController`. New ads get `expires_at = now()->addDays(30)` (`app/Http/Controllers/ClassifiedController.php:54`); a member can self-extend by another 30 days (`ClassifiedController.php:97`). `CleanupClassifieds` job (monthly, 1st at 05:00 — `routes/console.php:33`) unpublishes expired ads immediately-eligible ones and hard-deletes (plus their stored image) any classified expired more than 3 months, to bound storage growth from abandoned ads (`app/Jobs/CleanupClassifieds.php:19-43`).

## Translation Pipeline

### `ArticleTranslationService`

- `translate(Article, targetLocale, sourceLocale='fr', force=false)` → creates/updates ArticleTranslation. `force=true` (the per-locale "Regenerate with AI" action, gated behind explicit UI confirmation) is the only way to overwrite a hand-edited (`auto_translated=false`) translation or a non-stale one with an unchanged source hash (`app/Services/ArticleTranslationService.php:46-67`) — protects a bureau member's manual fix from being clobbered by the hourly sweep, the bulk "Generate translations" button, or the article's own save event.
- `translateAll(Article, locales[], sourceLocale, force=false)` → translates to all given locales; one locale failing (provider hiccup) doesn't abort the rest — logged and left for the next gap-fill pass (`ArticleTranslationService.php:148-162`).
- `markStaleIfChanged(Article)` → thin wrapper around `App\Helpers\ArticleTranslationStaleness::markIfChanged()`, which lives in `Helpers` rather than here specifically so `Article`'s own model event can call it directly without violating the Deptrac rule that Models may depend on Helpers but not Services (`app/Helpers/ArticleTranslationStaleness.php:9-17`).
- `translateText(text, from, to)` → routes to the provider chain below.

### Translation Logic
1. Compute `source_hash` = `hash('xxh3', title.'|'.body)` (`ArticleTranslationStaleness.php:26`).
2. Skip if existing translation is not stale and (hand-edited, or hash matches) — see force-override rule above.
3. Call **Cloudflare Workers AI** (`@cf/meta/m2m100-1.2b`) first — it's tried first because its quota resets daily (effectively free) versus DeepL's lifetime character quota (`ArticleTranslationService.php:166-167`); plain text direct, HTML split into tag/text segments translated per-segment then reassembled, with a 100ms pause between calls to avoid rate-limiting (`ArticleTranslationService.php:355-410`). If every segment fails, the whole call reports failure rather than silently returning the untranslated body as a "success" (`ArticleTranslationService.php:403-407`).
4. Fall back to **DeepL** (`tag_handling=html`, native HTML support) if Cloudflare fails — **except for `lb`** (Luxembourgish): `translateText()` explicitly skips calling DeepL when `$to === 'lb'` (`ArticleTranslationService.php:173-176`), so the `DEEPL_LANG_MAP['lb'] => 'DE'` entry (`ArticleTranslationService.php:24`, commented "Luxembourgish not supported — fall back to German") is actually unreachable dead code — DeepL is never invoked for `lb` at all, Cloudflare (which does support `luxembourgish` as a full-name target) is the only real path.
5. A field that comes back null from both falls back to the source text so the row is never blank, but the translation is marked `stale=true` and `retries` incremented so the next sweep retries just that gap rather than treating it as done (`ArticleTranslationService.php:77-96`).
6. Validate word count ratio via `ArticleTranslation::hasPlausibleWordCount()` — flags (`flagged_at`/`flag_reason`) if the translated word count is <30% or >300% of the source (`app/Models/ArticleTranslation.php:50-59`).
7. Map `pt` → `PT-PT` for DeepL (European Portuguese, per project convention) and to the full word `portuguese` for Cloudflare, which uses language names rather than ISO codes (`ArticleTranslationService.php:19-35`, `267-283`).

### `ProcessTranslations` Job
Runs **hourly** (`routes/console.php:29`) but only does **one unit of work per run** — new article, then partial/gap-fill, then one stale retry — and re-dispatches itself with a 5-10s delay after each unit instead of looping over everything in one pass (`app/Jobs/ProcessTranslations.php:35-100`). The job's own `$timeout` is set generously to 1800s (30 min) because a real production incident showed a 9KB article's HTML-segment translation (100+ sequential Cloudflare calls, no batching) blowing past a smaller timeout mid-`translate()`, before the code that increments `retries` ever ran — so the job just got killed and retried forever without ever recording a retry (`ProcessTranslations.php:21-33`).
Translations are also triggered per-article outside this sweep: `TranslateArticle` (`app/Jobs/TranslateArticle.php`) is dispatched from `ArticleController::update()` with a 2-minute delay, carrying the source hash at dispatch time; when it finally runs it re-checks the hash and no-ops if the article changed again in the meantime (`TranslateArticle.php:26-29`) — this is the debounce that keeps rapid successive edits from firing a translation pass per keystroke/save.

## Comments

- Threaded via `parent_id` self-referencing FK
- Sanitized with `HtmlSanitizer::clean($body, 'comment')` preset
- Indexed on `(article_id, created_at)` for efficient loading

## Image Gallery

- `layout_hint` field: controls display (full-width, thumbnail, inline) — see the fillable-mismatch note in the Data Model table above.
- Images ordered by `sort_order`
- Stored via Storage disk

## Vote Embedding

Articles with `vote_id` display an inline voting widget. Used for trip proposals where members vote on destination preferences directly within the article, before the club commits to booking/paying for a trip.

## Visibility

- `is_published` — draft vs live
- `is_public` — visible to guests vs members-only
- `expires_at` — auto-hides after date (classifieds use 30-day default)
- `sort_order` — the homepage `articles` widget filters `sort_order >= 0` (`app/Http/Controllers/HomepageLayoutController.php:114-117`), so a negative value is the convention for "exists, but keep off the homepage stream" without a separate boolean column
- Soft deletes (`SoftDeletes` trait, `Article.php:39`) — deleted articles stay recoverable/auditable rather than being purged outright

### Key decisions

- **Model-event staleness, not just a controller call** — `Article::booted()` hooks `saved` to mark translations stale whenever `title`/`body` changes (`app/Models/Article.php:63-70`). Why: a direct DB edit, console command, or tinker fix bypassing `ArticleController::update()` would otherwise leave stale text live indefinitely; the controller's own call to the same logic is now redundant but kept for call-site clarity.
- **`force` is the only override for a hand-edited translation** — `ArticleTranslationService::translate()` (`app/Services/ArticleTranslationService.php:61-67`). Why: automatic sweeps must never silently clobber a bureau member's manual correction; the UI gates `force=true` behind an explicit "Regenerate with AI" confirmation.
- **Cloudflare first, DeepL fallback** (`ArticleTranslationService.php:166-179`). Why: Cloudflare Workers AI's quota resets daily (cheap to retry), DeepL's is a lifetime cap — spend the free resource first and reserve the paid/limited one for what Cloudflare can't do.
- **`lb` never reaches DeepL** (`ArticleTranslationService.php:174`). Why: DeepL has no Luxembourgish target language; the `DEEPL_LANG_MAP['lb']` entry is vestigial from before this guard existed (or defensive dead code) — Cloudflare's `luxembourgish` support is the only real path.
- **30-day classified expiry + 3-month hard delete** (`app/Http/Controllers/ClassifiedController.php:54`, `app/Jobs/CleanupClassifieds.php:27-28`). Why: keeps the marketplace feed current without staff moderation, while still giving a cleanup grace period before permanently deleting the ad and its image.
- **`ProcessTranslations` processes one item per run, not a batch** (`app/Jobs/ProcessTranslations.php:35-100`). Why: translation is explicitly low-priority/non-synchronous, so spreading work thinly with self-redispatch avoids one long-running job holding a worker and timing out mid-batch (see the `$timeout` comment for the incident that motivated the generous 1800s budget).

### Test coverage

- `tests/Unit/ArticleModelTest.php` — `typeMeta()` fallback, `isExpired()`, `renderedBody()` YouTube/Vimeo embedding, `TYPES` constant shape (still 13 entries).
- `tests/Feature/AdminArticleTest.php` — bureau CRUD (list/create/update/delete) on articles.
- `tests/Feature/ArticleImageUploadTest.php` — inline image upload re-encoding, non-image rejection, member upload denial.
- `tests/Feature/ArticleTranslationManagementTest.php` — translation status grid, manual-translation save/sanitize, the force-override rule, non-bureau access denial.
- `tests/Feature/ArticleTranslationUpsertTest.php` — `translate()` updates the existing locale row instead of duplicating, failure path reuses the row without throwing.
- `tests/Feature/TranslationGapFillTest.php` — `translateAll()` keeps going after one locale fails; `ProcessTranslations` backfills missing locales on a partially-translated article.
- `tests/Feature/ArticleCardLocaleTest.php` — homepage article card shows the viewer's locale, falls back to source when no translation exists.
- `tests/Feature/ClassifiedsTest.php` / `tests/Feature/ClassifiedControllerTest.php` — classified creation, 30-day expiry, owner-only edit/delete, guest access denial.
- `tests/Feature/SystemArticlesNotInFeedTest.php` — `excludingSystem()` scope keeps `sys-*` shell articles out of feeds/home.
