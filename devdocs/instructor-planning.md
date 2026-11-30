## instructor-planning.md — Instructor Availability Calendar

### Why this exists

Pool and training sessions need a known instructor present before members can be told the session is happening — the old process was a Google Sheet the instructors filled in by hand every week. This replaces that sheet with a calendar instructors mark themselves, and ties marking "available" directly to actually registering for the session, so the bureau doesn't have to cross-reference two systems to know who's running Wednesday's pool session.

## Overview

Weekly calendar where instructors mark their availability for training events. Uses AJAX toggle — clicking an event cell adds/removes availability instantly. Marking available auto-registers the instructor for the event.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `instructor_availabilities` | Instructor↔event availability | user_id, event_id, date, slot, activity_type, note |
| `member_details` (fields) | Instructor display config | instructor_initial (varchar 3), instructor_color (hex), active_instructor (bool) |

Unique constraint: `(user_id, date, slot, activity_type)` — one entry per instructor per timeslot per activity. This predates the `event_id` column (added later by `2026_03_24_180529_add_event_id_to_instructor_availabilities.php`); in practice `InstructorAvailabilityController::applyToggle()` looks rows up by `(user_id, event_id)`, not the original unique key, and always writes `slot = 'evening'` — see Key decisions.

## Activity Types (14, 13 selectable)

| Slug | Color | Icon | Label |
|------|-------|------|-------|
| `pool` | #4a86c8 | 🏊 | Pool |
| `pool_kids` | #2ecc71 | 👶 | ↳ Kids |
| `pool_pn1` | #1a237e | 1️⃣ | ↳ PN1 |
| `pool_pn23` | #e74c3c | 🔴 | ↳ PN2+ |
| `pool_swimming` | #ff9800 | 🏊‍♂️ | ↳ Swimming |
| `training` | #5c6bc0 | 🤿 | Training |
| `apnea` | #00c853 | 🫁 | Apnea |
| `fosse` | #00695c | 🕳️ | Fosse |
| `quarry` | #00bcd4 | 🪨 | Quarry/Lake |
| `long_trip` | #f9a825 | ✈️ | Long Trip |
| `trip` | #6a1b9a | 🚐 | Trip |
| `theory` | #78909c | 📖 | Theory |
| `social` | #e91e63 | 🎉 | Social |
| `closed` | #9e9e9e | 🚫 | Closed |

Colors defined in `config/activity_types.php` (the single source of truth, per its own docblock) and rendered in `_planning.scss`.

## Controller: `InstructorAvailabilityController`

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /availability?month=YYYY-MM` | Monthly calendar view |
| `toggle` | `POST /availability/toggle` | AJAX: add/remove availability for an event |
| `toggleFor` | `POST /availability/toggle-for` | Bureau-only "stamp": toggle availability for another instructor on a session |

### Access Roles
- **View**: all authenticated members
- **Toggle**: instructor, instructor_apnea, bureau_master, bureau_technical, assistant
- **Toggle for others (`toggleFor`)**: bureau_master, bureau_technical, bureau_finance only

## Toggle Behavior

```
POST /availability/toggle {event_id}
  → If past event: 422 error
  → If already available:
      → Delete availability
      → Cancel event registration (if any)
      → Return {status: "removed"}
  → If not available:
      → Create InstructorAvailability record
      → Auto-register for event (if registration open, not already registered)
      → Return {status: "added"}
```

Auto-registration respects waiting list logic (confirmed vs waiting) — but writes the `EventRegistration` directly rather than calling `EventRegistrationService::registerMember()`, so it skips the medical-compliance warning, federation-licence gate, and deposit-payment creation that a member's own registration goes through (see Key decisions).

## Calendar View

- Month-based grid showing all events in the period
- Multi-day events expanded into each calendar day
- Events grouped by date, sorted by time
- Each instructor shown with their `instructor_initial` and `instructor_color`
- Side-by-side display when multiple events fall on the same day

## Wednesday Pool Blocks

Two timeslots per Wednesday (17:00–18:30 and 18:30–20:00), created as separate events. The `event_type` determines which group gets tank priority (PN1, kids, or generic pool). Both blocks typically share the same type each week.

## Instructor Initials (Stable, Manually Assigned)

Stored in `member_details.instructor_initial`. Not auto-generated — they match the legacy Google Sheet planning, one-time-assigned by `database/seeders/PopulateInstructorInitials.php`. Notable disambiguation (from that seeder's own comments):
- Jerome Samson = J, Jerome Tongio = T, Jérôme Boisseau = B — "Jerome Samson was first → gets J"
- Pietro = O (not P, which is Pascale)
- Manuel = U, Valérie = A, Luc = C

## Legend

Displayed below the calendar (`resources/views/availability/index.blade.php:215-228`). Two categories:
1. **Instructors** — members with Spatie role `instructor` or `instructor_apnea`
2. **Bureau non-instructors** — `bureau_master`/`bureau_technical`/`bureau_finance` roles without either instructor role

Each shown with their initial + color badge.

### Key decisions

- **Auto-registration bypasses `EventRegistrationService`** — `InstructorAvailabilityController::applyToggle()` (`InstructorAvailabilityController.php:148-176`) creates the `EventRegistration` row directly instead of calling `EventRegistrationService::registerMember()`. Marking available never shows a medical-compliance warning, never gets held as `pending_licence`, and never generates a deposit `PaymentExpected` — those checks only apply to a member registering for themselves through the normal event page.
- **Toggle identity is `(user_id, event_id)`, not the DB's unique key** — the original `instructor_availabilities` unique index is `(user_id, date, slot, activity_type)` (pre-`event_id`), but `applyToggle()` (`InstructorAvailabilityController.php:132-134`) looks up and deletes by `(user_id, event_id)` and always writes `slot = 'evening'` (`InstructorAvailabilityController.php:153`). The unique index is now only a backstop, not the lookup key the app actually uses.
- **"Stamp" mode is a separate, more privileged endpoint** (`toggleFor`, `InstructorAvailabilityController.php:90-121`) rather than reusing `toggle` with an optional target user — restricted to the three bureau roles (`bureau_master`, `bureau_technical`, `bureau_finance`), excluding `assistant`, which can use the instructor's own `toggle` endpoint but not stamp others.
- **Past events can't be toggled either way** — `$event->event_date->lt(today())` returns a 422 in both `toggle()` and `toggleFor()` (`InstructorAvailabilityController.php:78-80, 104-106`), so history can't be edited retroactively through this UI.

### Test coverage

- `tests/Feature/InstructorAvailabilityTest.php` — page access for members/guests, an instructor toggling their own availability, a plain member being rejected, bureau stamping another instructor onto a session and un-stamping them, and a non-bureau instructor being forbidden from stamping others.
