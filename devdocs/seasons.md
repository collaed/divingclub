## seasons.md — Season & Event Generation

### Why this exists

The club's activity follows the academic year, not the calendar year: the same
weekly pool slots, trainings and theory sessions repeat week after week, minus
school holidays and the odd ad-hoc closure. Creating ~40 weekly recurring
events by hand every September (and re-touching them whenever a pattern
changes mid-season) doesn't scale. Seasons let the bureau define the weekly
pattern and holiday calendar once, generate the whole year's events in one
pass, and safely re-run that generation later to apply a schedule fix without
disturbing events members have already registered for.

## Overview

Academic-year seasons define recurring weekly event patterns (e.g. "pool every Wednesday 18:30"). Bureau configures patterns and holidays, then bulk-generates events for the entire season. Clone from previous season for quick setup.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `seasons` | Season definitions | id, year, name, start_date, end_date, is_active, fee_taper_tiers (JSON), minor_fee_below_age, minor_fee_percent |
| `season_patterns` | Recurring event templates | season_id, day_of_week (0=Mon..6=Sun), start_time, end_time, event_type, title, location, description, max_participants, estimated_cost, registration_opens_days_before, registration_closes_days_before, color_hex, whatsapp_group_url, dive_site_id |
| `season_holidays` | Skip periods | season_id, name, start_date, end_date, is_adhoc |

## Active Season

Only one season is active at a time. `activate()` deactivates all others in a transaction.

## Controller: `Admin\SeasonController`

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /admin/seasons` | List seasons with event counts |
| `create` | `GET /admin/seasons/create` | Form with clone-from dropdown |
| `store` | `POST /admin/seasons` | Create + optionally clone patterns/holidays |
| `show` | `GET /admin/seasons/{season}` | Detail with patterns and holidays |
| `destroy` | `DELETE /admin/seasons/{season}` | Soft-delete a season |
| `activate` | `POST /admin/seasons/{season}/activate` | Set as active season |
| `updateTaper` | `POST /admin/seasons/{season}/taper` | Set the fee taper schedule (`fee_taper_tiers`) |
| `updateMinorFee` | `POST /admin/seasons/{season}/minor-fee` | Set the under-age fee rule (`minor_fee_below_age`/`minor_fee_percent`) |
| `storeHoliday` | `POST /admin/seasons/{season}/holidays` | Add holiday (AJAX-capable) |
| `destroyHoliday` | `DELETE /admin/seasons/holidays/{holiday}` | Remove holiday |
| `storePattern` | `POST /admin/seasons/{season}/patterns` | Add recurring pattern (AJAX-capable) |
| `destroyPattern` | `DELETE /admin/seasons/patterns/{pattern}` | Remove pattern |
| `updatePattern` | `PUT /admin/seasons/patterns/{pattern}` | Edit a recurring pattern |
| `previewGeneration` | `GET /admin/seasons/{season}/preview` | Preview all events that would be created |
| `generateEvents` | `POST /admin/seasons/{season}/generate` | Bulk-create Event records |

## Fee Taper & Under-Age Fee Rules

- **Fee taper** (`fee_taper_tiers`, JSON array of `{from: 'MM-DD', pct: 0-100}`): lets a season discount cotisation by a percentage depending on when in the year a member joins/renews (e.g. joining after a given month-day pays a reduced percentage). Sorted by `from` for a stable, readable schedule; cleared by submitting an empty set.
- **Under-age fee rule** (`minor_fee_below_age`, `minor_fee_percent`): a flat percentage fee for members under a given age (e.g. under 18 pays 50%).
- Both require the `manage seasons` permission. Neither is covered by the Clone Feature below (clone only copies holidays/patterns).

## Clone Feature

When creating a new season with `clone_from` set to a previous season ID:
1. All holidays from source are copied with dates shifted by `(new_year - source_year)` years
2. All patterns are copied verbatim (day_of_week, times, types, locations)

## Event Generation Algorithm (`buildSchedule()`)

```
For each pattern:
  1. Convert day_of_week (0=Mon) to Carbon dayOfWeek (0=Sun)
  2. Find first matching weekday >= season.start_date
  3. Step weekly until season.end_date
  4. For each date, check if it falls within any holiday period
     → If yes: mark skip=true with holiday name
     → If no: include in schedule
Sort all entries by date ascending
```

### Preview vs Generate
- `previewGeneration()` → calls `buildSchedule()`, renders table showing all dates (skipped ones highlighted in grey with reason)
- `generateEvents()` → calls `buildSchedule()`, then is **idempotent**: re-running it is expected and safe
  (`app/Http/Controllers/Admin/SeasonController.php:301-411`). For each non-skipped entry it looks for an
  existing `Event` matched by `season_pattern_id` + date (falling back to `season_id` + date + time for
  legacy events created before `season_pattern_id` existed):
  - **No match** → creates a new event.
  - **Match, status `cancelled`** → left untouched (details and status), only its pattern/season link is
    backfilled so future runs keep matching it the strong way instead of re-evaluating the weekday fallback.
  - **Match, any other status** → descriptive fields (title, type, time, location, …) are synced from the
    pattern; registration state (`inscriptions_closed`, `inscription_open_at`, participants, `status`)
    is left alone, so fixing a pattern never reopens or resets an event members already interacted with.

### Generated Event Fields
A newly-created event gets: title, color_hex, event_type, event_date, event_time, end_time, location,
description, max_participants, estimated_cost, whatsapp_group_url, dive_site_id,
waiting_list_enabled=true, `inscription_open_at`/`inscription_close_at` (from
`registration_opens_days_before`/`registration_closes_days_before`, parsed in
`config('club.timezone')` since the registration window is meant to open/close at
day boundaries in club-local time, then converted to UTC for storage), **status =
`'scheduled'`** (not `'published'` — this is what lets registration open; see
`test_generated_events_use_scheduled_status_so_registration_can_open`), season_id,
season_pattern_id, created_by.

## Holidays

### Types
- **Recurring** (`is_adhoc = false`): School breaks (Toussaint, Noël, Carnaval, Pâques, summer)
- **Ad-hoc** (`is_adhoc = true`): One-off closures (pool maintenance, public holidays)

### Effect
Any date falling within `[holiday.start_date, holiday.end_date]` (inclusive) is skipped during generation. Already-generated events are not affected.

## Pattern Event Types

`StoreSeasonPatternRequest` validates `event_type` dynamically against **all** of `config('activity_types')` — not a fixed subset. Any configured activity type/subtype (e.g. `pool_kids`, `pool_swimming`, `apnea`) can be set directly on a pattern.

## Relationships

- `Season` → hasMany patterns, hasMany holidays, hasMany events
- `Event.season_id` → links generated events back to their season
- `SeasonPattern.dive_site_id` → optional FK to dive_sites

## Key decisions

- **Generation matches on *when* an event happens, never on its mutable details.** `generateEvents()` keys the existing-event lookup on `season_pattern_id` + date only (`app/Http/Controllers/Admin/SeasonController.php:322-331`) — matching on `event_type`/`title` too would orphan old events and create duplicates the moment a pattern's type changes, which the test `test_regenerating_after_type_change_updates_not_duplicates` exists specifically to guard.
- **Cancelled occurrences are permanently excluded from regeneration, not just skipped once.** Line 352-364: a cancelled event is left alone and only gets its `season_pattern_id`/`season_id` backfilled, so a bureau member's cancellation survives every future re-generation instead of being silently reopened.
- **Registration state is never touched on update, only descriptive fields are.** Lines 366-373 — editing a pattern (fixing a typo'd title, changing the time) must not reset `inscriptions_closed` or wipe existing registrations; the update payload is built from a fixed `$details` array that excludes those fields entirely.
- **Day-boundary registration windows are computed in club-local time, then stored in UTC.** `Event::parseClubLocalToUtc()`-equivalent logic at `app/Http/Controllers/Admin/SeasonController.php:386-391` parses `config('club.timezone')` before converting — a UTC-only calculation would open/close registration at the wrong wall-clock hour for the club's own timezone.
- **Fee taper and under-age fee rules are deliberately left out of the Clone feature.** Cloning only copies holidays/patterns (`store()`, lines 52-74); taper tiers and the minor-fee rule require their own `manage seasons`-gated endpoints (`updateTaper`/`updateMinorFee`) each new season, so a club that changes its discount schedule year to year doesn't silently inherit last year's numbers.

## Test coverage

- `tests/Feature/AdminSeasonTest.php` — season/pattern/holiday CRUD, activity-type validation on patterns, soft-delete + restore, and the generation idempotency guarantees: `test_generating_events_twice_does_not_duplicate`, `test_regenerating_updates_details_without_touching_registration_state`, `test_regenerating_after_type_change_updates_not_duplicates`, `test_cancelled_occurrence_is_not_reopened_by_regeneration`, `test_generated_events_use_scheduled_status_so_registration_can_open`.
