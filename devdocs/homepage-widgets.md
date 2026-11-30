## homepage-widgets.md — Homepage Widget System

### Why this exists

A single-club-admin homepage layout (hardcoded Blade) can't serve both a public marketing page for prospective divers and a members' portal with event/classified/buddy-request content — and a volunteer bureau shouldn't need a deploy to reorder or hide a section. Storing the layout as JSON lets bureau admins rearrange, enable/disable, and configure sections themselves (drag-and-drop, no code change), while per-widget `visibility` keeps member-only content (classifieds, buddy requests, upcoming events) off the page guests see. First-time guests still get a separate, fixed marketing landing page rather than this configurable homepage — see Key decisions.

## Overview

Configurable widget layout with drag-and-drop for the club homepage. Widgets have per-role visibility (public/members/instructors/bureau). Layout stored as JSON in `theme_settings`.

## Data Model

Layout stored in `theme_settings` table under key `homepage_layout` as a JSON array of widget objects.

### Widget Object Schema
```json
{
  "type": "articles",
  "enabled": true,
  "zone": "main",
  "visibility": "public",
  "config": {"limit": 10}
}
```

## Widget Types (9)

| Type | Icon | Label | Allowed Zones | Config |
|------|------|-------|---------------|--------|
| `hero` | 🖼️ | Hero Slideshow | top | height, title, subtitle |
| `welcome` | 👋 | Welcome Text | main, top | text |
| `articles` | 📰 | Article Stream | main | limit |
| `upcoming_events` | 📅 | Upcoming Events | main, sidebar | limit |
| `quick_links` | 🔗 | Quick Links | sidebar | — |
| `photos` | 📸 | Photo Gallery | sidebar, main | count |
| `classifieds` | 🏷️ | Classifieds | sidebar, main | limit |
| `buddy_requests` | 🤝 | Buddy Requests | sidebar, main | limit |
| `custom_html` | ✏️ | Custom HTML | main, sidebar, top | html |

## Zones

- **top** — Full-width above content (hero slideshow)
- **main** — Primary content column
- **sidebar** — Right sidebar column

## Visibility Levels

| Value | Who sees it |
|-------|-------------|
| `public` | Everyone (guests + members) |
| `members` | Authenticated users only |
| `instructors` | Bureau + instructors |
| `bureau` | Bureau roles only |

## Controller: `HomepageLayoutController`

| Method | Purpose |
|--------|---------|
| `defaultLayout()` | Returns factory-default widget array (`app/Http/Controllers/HomepageLayoutController.php:30-43`) |
| `getLayout()` | Loads saved layout, merges any new default widget types (`HomepageLayoutController.php:62-76`) |
| `saveLayout(Request)` | AJAX endpoint — saves layout JSON to theme_settings (`HomepageLayoutController.php:79-91`) |
| `isVisibleTo(widget, user)` | Checks if widget should render for current user (`HomepageLayoutController.php:94-105`) |
| `loadWidgetData(widget)` | Resolves widget's data (articles, events, photos, links) for 7 of the 9 types (`HomepageLayoutController.php:108-138`) — `welcome` and `custom_html` fall through to `default => []` since their content is static `config`, not a query |

### Save Route
`POST /admin/homepage-layout` — requires `manage settings` permission, checked inline with `abort_unless(...)` inside `saveLayout()` (`HomepageLayoutController.php:81`), not route middleware.

### Who reaches this homepage
`HomeController::index()` (`app/Http/Controllers/HomeController.php:40-68`) is the only caller of `getLayout()`/`loadWidgetData()`. A first-time guest (no `cep_seen_landing` cookie) is routed to a separate, fixed marketing landing page instead (`HomeController.php:44-46`); this configurable widget system is what returning guests and all authenticated members see.

## Data Loading per Widget Type

| Widget | Data Source |
|--------|-------------|
| `hero` | `EventPhoto::randomForMembers()` or `randomPublic()` — same `has_faces` exclusion as `SocialPublishService`'s Instagram eligibility: `randomPublic()` only returns faceless photos, `randomForMembers()` allows faces (`app/Models/EventPhoto.php:84-110`) |
| `articles` | `Article::active()->excludingSystem()->where('is_public', true)->where('article_type', '!=', 'classified')->where('sort_order', '>=', 0)`, ordered by `created_at` (`HomepageLayoutController.php:114-117`) — the same negative-`sort_order`-hides-from-homepage convention documented in `cms-articles.md` |
| `quick_links` | `Link::where('is_public', true)->orderBy('sort_order')` |
| `photos` | Same as hero (EventPhoto random selection) |
| `upcoming_events` | `Event::notCancelled()->where('event_date', '>=', now())->withCount('registrations')->orderBy('event_date')` — guests get an empty collection, not just a hidden widget (`HomepageLayoutController.php:122-126`) |
| `classifieds` | `Article::where('article_type', 'classified')->active()` — guests get an empty collection (`HomepageLayoutController.php:127-131`) |
| `buddy_requests` | `BuddyRequest::active()`, ordered by `dive_date` — guests get an empty collection (`HomepageLayoutController.php:132-135`) |
| `custom_html` | Raw HTML from the widget's own `config.html`, rendered directly by `resources/views/home/_custom_html.blade.php` (not through `loadWidgetData()`) |
| `welcome` | Static text from the widget's own `config.text`, rendered directly by `resources/views/home/_welcome.blade.php` (not through `loadWidgetData()`) |

Each widget type has a matching partial at `resources/views/home/_{type}.blade.php`, included per zone via `@include('home._' . $widget['type'], ['widget' => $widget, 'zone' => ...])` (`resources/views/home.blade.php:28,54,80`).

## Drag-and-Drop

Bureau admins enter edit mode on the homepage. Widgets can be:
- Reordered within their zone
- Enabled/disabled (toggle)
- Configured (per-widget settings modal)

Changes saved via AJAX to `theme_settings.homepage_layout`.

## Default Layout Merging

When new widget types are added to `defaultLayout()`, `getLayout()` automatically appends them to saved layouts that don't include them. This ensures upgrades add new widgets without losing existing configuration.

### Key decisions

- **Layout is one JSON blob in `theme_settings`, not a dedicated table/model.** `saveLayout()` does `ThemeSetting::set('homepage_layout', json_encode($layout))` (`HomepageLayoutController.php:79-91`) — no migration needed to add a widget type or reorder zones, at the cost of no referential integrity (a bad `config` value fails silently per-widget at render time, not at save time) and no per-widget history.
- **`getLayout()` self-heals new default widget types into existing saved layouts** by diffing `defaultLayout()`'s types against what's saved and appending any missing ones (`HomepageLayoutController.php:67-73`) — otherwise shipping a new widget type would be invisible on every club with an already-saved `homepage_layout` row until someone manually re-added it.
- **`isVisibleTo()` fails open (`default => true`) on an unrecognized visibility value** (`HomepageLayoutController.php:94-105`) — a typo'd or legacy visibility string shows the widget rather than silently hiding it, favoring a visible bug over a silently-disappearing section.
- **Member-only widget data is gated twice.** `HomeController::index()` skips `loadWidgetData()` entirely for a widget `isVisibleTo()` rejects (`HomeController.php:52-64`), but `upcoming_events`/`classifieds`/`buddy_requests` *also* independently guard with `auth()->check() ? ... : collect()` inside `loadWidgetData()` itself (`HomepageLayoutController.php:122-135`) — belt-and-suspenders so a guest-rendered widget never runs a member-data query even if the visibility check were bypassed or misconfigured upstream.
- **`welcome`/`custom_html` bypass `loadWidgetData()` entirely** (no case in its `match`, falls to `default => []`) and render straight from `$widget['config']` in their own partials — they're config-only widgets with no backing query. `custom_html`'s stored HTML renders unescaped (`{!! !!}`, `resources/views/home/_custom_html.blade.php:3`) and is not passed through `HtmlSanitizer::clean()`; the only safeguard is that editing the layout requires `manage settings` (`HomepageLayoutController.php:81`) — trusted-bureau input, not sanitized input.
- **Hero/photo widgets reuse the same face-privacy signal as social auto-publishing.** `EventPhoto::scopeRandomPublic()` excludes `has_faces`, `scopeRandomForMembers()` allows it (`app/Models/EventPhoto.php:84-110`) — the same `FaceDetectionService` result set at upload drives both "safe for the public homepage" and "safe for Instagram" (see `social-publishing.md`).

### Test coverage

- `tests/Feature/HomeFeedWidgetsTest.php` — the `classifieds` and `buddy_requests` widgets on the member home: active listings render, expired/past ones are filtered out. Doesn't exercise `HomepageLayoutController` directly.
- `tests/Feature/PublicLandingTest.php` — `test_returning_guest_gets_the_widget_home_not_the_landing` covers the landing-vs-widget-home routing split.
- `tests/Feature/HomeControllerTest.php` — the widget homepage route loads for both a guest and an authenticated user.
- No test covers `HomepageLayoutController` directly — `saveLayout()`'s permission gate, `getLayout()`'s default-widget merge, `isVisibleTo()` per visibility level, or the `hero`/`photos`/`welcome`/`custom_html` data loading. A repo-wide search for `HomepageLayoutController`, `homepage-layout`, `saveLayout`, `getLayout`, `widgetTypes`, `defaultLayout`, and `loadWidgetData` under `tests/` turns up no real hits (the one incidental match, `tests/Feature/MenuItemTest.php`, tests an unrelated `MenuItem::isVisibleTo()`). Flagged as a coverage gap, not an area already proven correct.
