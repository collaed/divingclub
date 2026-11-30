## buddy-system.md — Buddy Finder

### Why this exists

Club-organized events (`EventController`) cover planned outings, but a lot of real diving happens outside them: a member wants to dive on a free weekend and just needs a partner, or — per FFESSM/Belgian federation safety rules baked into the UI copy — specifically needs a *Guide de Palanquée* (dive guide, required for level 1/2 divers) or a *Directeur de Plongée* (DP, required on-site unless every diver is N3+). Without a shared board, that coordination happened over WhatsApp/email and was invisible to the rest of the club. Buddy Finder is a lightweight classified-ads board (see `database/migrations/2026_03_18_130000_add_buddy_requests_and_food_options.php:11`, added alongside the classifieds feature) so these ad-hoc, safety-relevant requests are visible to everyone who might be able to help.

## Overview

Members post requests to find dive buddies, guides, or dive directors for specific dates and sites. Other members respond with interest. Simple board-style system — no automatic matching algorithm: matching requires judgment (certification level, personality, schedule) that a human reviewing the responder list is better placed to make than a rule engine, so the controller only records interest (`app/Http/Controllers/BuddyController.php:54-57`) and leaves the poster to pick.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `buddy_requests` | Posted requests | user_id, dive_site_id, location_text, dive_date, dive_time, need_type, description, max_depth, desired_cert_level, max_buddies, is_active |
| `buddy_responses` | Interest replies | buddy_request_id, user_id, message, status |

## Need Types (3)

| Slug | Icon | Label |
|------|------|-------|
| `buddy` | 🤝 | Buddy (equal-level dive partner) |
| `guide` | 👑 | Guide de Palanquée / Divemaster |
| `dp` | 📋 | Directeur de Plongée (dive director) |

## Controller: `BuddyController`

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /buddies` | List all active requests (future date + is_active) |
| `store` | `POST /buddies` | Create a new buddy request |
| `respond` | `POST /buddies/{buddyRequest}/respond` | Express interest (updateOrCreate per user) |
| `close` | `POST /buddies/{buddyRequest}/close` | Deactivate request (owner or bureau) |

## Active Scope

`BuddyRequest::active()` returns requests where:
- `is_active = true`
- `dive_date >= today()`

Expired requests (past date) automatically drop off the board without cleanup job — the date filter is applied on every read, so there's nothing to deactivate server-side once `dive_date` is in the past.

## Validation Rules

- `dive_date`: required, must be today or future
- `need_type`: required, must be in [buddy, guide, dp]
- `dive_site_id`: optional FK to `dive_sites`
- `location_text`: optional free-text alternative to dive_site_id
- `max_depth`: optional, 1–300m
- `desired_cert_level`: optional free-text (e.g. "N2+", "PA40")
- `max_buddies`: optional, 1–10

## Response Behavior

- One response per user per request (updateOrCreate on `buddy_request_id + user_id`)
- Status set to `interested` on create
- Users cannot respond to their own request
- Responders visible to request owner with their cert levels and message

## Relationships

- `BuddyRequest` → belongsTo User, belongsTo DiveSite (nullable), hasMany BuddyResponse
- `BuddyResponse` → belongsTo BuddyRequest, belongsTo User

## View

Single page (`buddies.index`) showing:
- All active requests sorted by dive_date ascending
- Each request card shows: poster's name + cert level, date, site, need_type, depth, description
- Response form inline (message textarea)
- Close button for request owner / bureau (bureau can intervene — e.g. to shut down a stale or problematic post — without having to ask the original poster)
- New request form (selects from active dive sites)

## Key decisions

- **No Form Request class — validation inline in the controller.** `app/Http/Controllers/BuddyController.php:29-39` validates `store()` with `$request->validate([...])` directly, and `respond()` at line 48 does the same for its single `message` field. This deviates from the project convention (`devdocs/conventions.md`) of a dedicated Form Request for all validation — worth fixing if this controller is touched again, but documented here as the current reality rather than silently "corrected" in this doc.
- **One response per user per request, enforced at the DB level.** `database/migrations/2026_03_18_130000_add_buddy_requests_and_food_options.php:34` adds `unique(['buddy_request_id', 'user_id'])` on `buddy_responses`, and `respond()` relies on this via `BuddyResponse::updateOrCreate(['buddy_request_id' => ..., 'user_id' => ...], [...])` (`app/Http/Controllers/BuddyController.php:54-57`). Why: a member re-submitting interest (e.g. editing their message) should update their existing response, not create a duplicate row.
- **`need_type` is a plain string column, not an enum, constrained only by controller validation.** `in:buddy,guide,dp` (`app/Http/Controllers/BuddyController.php:34`) and the `BuddyRequest::NEED_TYPES` constant (`app/Models/BuddyRequest.php:66-70`) are the only places the three values are enforced; the migration (`...add_buddy_requests_and_food_options.php:19`) just stores `need_type` as a `string`. Why: keeps the board schema-flexible if a club needs a fourth role (e.g. "photographer") without a migration, at the cost of no DB-level guarantee.
- **Close is owner-or-bureau only, checked in the controller, not a policy.** `abort_unless($buddyRequest->user_id === auth()->id() || auth()->user()->isBureau(), 403)` (`app/Http/Controllers/BuddyController.php:64`). Why: this is a simple two-case rule (self-service cleanup, or bureau moderation of a low-stakes classified-style post) that doesn't warrant a full `BuddyRequestPolicy`.
- **Self-response is blocked in the controller, not validation.** `app/Http/Controllers/BuddyController.php:50-52` returns an error flash rather than a validation error if `$buddyRequest->user_id === auth()->id()`. Why: it's a business rule about *who* can act on the resource, not a shape-of-the-input rule, so it doesn't belong in `$request->validate()`.
- **`max_depth`, `desired_cert_level`, and `max_buddies` are all optional.** Validation (`app/Http/Controllers/BuddyController.php:36-38`) allows null on all three; only `dive_date` and `need_type` are required. Why: the board needs to work for a casual "anyone want to dive Saturday?" post as well as a detailed technical-dive callout — forcing depth/level fields on every post would raise friction for the common case.

## Test coverage

No dedicated test file exists for this feature (no `BuddyControllerTest`, no model test for `BuddyRequest`/`BuddyResponse`). The only automated coverage is incidental: `tests/Feature/HomeFeedWidgetsTest.php` creates `BuddyRequest` fixtures to verify the home-page "Buddy Requests" widget (`resources/views/home/_buddy_requests.blade.php`) shows active requests and hides expired ones (`test_member_home_shows_compact_classifieds_and_buddy_widgets`, `test_expired_classified_and_past_buddy_request_are_not_shown`). None of `index`, `store`, `respond`, or `close` on `BuddyController` — nor the uniqueness/self-response/owner-or-bureau rules above — are directly tested.
