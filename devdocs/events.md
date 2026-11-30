## events.md — Event Lifecycle

### Why this exists

A dive club's calendar mixes activities with very different registration, safety, and money rules under one "event": a pool session a kid can join with no checks, an open-water dive that needs a valid medical certificate and federation licence, and a multi-day trip with deposits and shared-cost settlement. Modelling all of these as one `Event` with per-type behaviour (medical gate, licence gate, gear lending, trip settlement) lets the club run one calendar and one registration flow instead of separate systems per activity, while each type still gets only the checks that actually apply to it.

## Event Types (13 + `closed`)

`pool`, `pool_kids`, `pool_pn1`, `pool_pn23`, `pool_swimming`, `training`, `apnea`, `fosse`, `quarry`, `long_trip`, `trip`, `theory`, `social` — defined in `config/activity_types.php`, which also carries a non-selectable `closed` entry used purely for calendar/badge styling. `trip` was added alongside `dive` to cover multi-day trips that aren't single open-water `dive` sessions but still need gear lending (see Event Gear below).

## Event Fields

Core: title, event_type, event_date, end_date, event_time, end_time, location, description, max_participants, status (scheduled/published/cancelled), dive_site_id.

Financial: estimated_cost, deposit_1/2/3_date + amount.

Settlement: trip_settlement_enabled, driver_bounty_total, local_daily_charge, settlement_status (open/closed).

Federation: is_federated, external_slots.

Links: whatsapp_group_url, participant_email (auto-generated via `MailAliasService::eventMailto()`, e.g. `cep+event.42@clubcep.eu` — see Event Email below).

## Registration Flow

`EventController::register()`/`cancelRegistration()`/`recheckLicence()` are thin wrappers that delegate to `App\Services\EventRegistrationService` (extracted out of the controller to keep registration logic testable):

```
Member clicks "Register"
  → EventController::register() → EventRegistrationService::registerMember()
    → Check isRegistrationOpen()
    → Reject if already confirmed/waiting/pending_licence
    → For event types pool/dive/training: require hasDiveProfile() (hard block if missing),
      then MedicalComplianceService::isCompliant() — non-compliant does NOT block, it only
      attaches a warning message; registration still proceeds
    → Federation licence gate: if the event has a required_federation_id and the target has
      no active licence for it, create the registration as status=pending_licence and return
      early — held out of confirmed/waiting entirely until a bureau/instructor action
      (EventController::recheckLicence() → EventRegistrationService::recheckLicence())
      re-checks and promotes it
    → If event full + waiting_list_enabled: create with status=waiting, assign position
    → Else: create with status=confirmed, generate deposit PaymentExpected if configured
    → If trip_settlement_enabled: auto-create TripParticipant
    → Flash success message (+ warning if medical compliance failed)
```

Bureau can also register a non-member directly (`registerNonMember()` — no `user_id`, just a `non_member_name`; creates a confirmed registration and, if trip-settlement is enabled, a `TripParticipant` with no user).

## Participant Roster Display

On the event detail page, confirmed registrations are split into an "Instructors" group and a plain participant group (`resources/views/events/show.blade.php:382-390`) — except on `social` events, which stay as one plain list since nobody leads a social get-together. The split checks the user's **live** Spatie role (`hasAnyRole(['instructor', 'instructor_apnea'])` or `detail->active_instructor`), not the legacy `users.role_id` column — a member once promoted to instructor and later demoted used to keep showing under "Instructors" forever because `role_id` was never updated on demotion.

## Waiting List Auto-Promotion

When a confirmed member cancels:
1. Find next waiting registration (lowest `waiting_list_position`, via `EventRegistrationService::cancel()`)
2. Update to `status=confirmed`, clear position
3. (Positions of the remaining waiting entries are not renumbered — only the promoted one changes)

## Medical Gate

For event types `pool`, `dive`, `training` (note: `dive` is checked in code but isn't itself a configured activity type — see Event Types above):
- Missing profile fields (`hasDiveProfile()`) hard-blocks registration with an error.
- `MedicalComplianceService::isCompliant(user, event_date)` — see `devdocs/medical.md` for the real per-federation evaluation. A **false** result does not block registration; it only adds a warning flash message, and registration proceeds.
- Separately, a **federation licence gate** (not medical) can hold a registration as `pending_licence` — see Registration Flow above.

## Dive Groups (Palanquées)

Per-event buddy group management:
- `DiveGroup` has name, planned_depth, dive_mode, belongs to event
- `DiveGroupMember` links user to group via a `role` column (`leader`/`diver`)
- 39 rules in `dive_group_rules` table, scoped per federation (global/FFESSM/LIFRAS/PADI/BSAC) — see `devdocs/dive-groups.md`
- `DiveGroupProposalService::propose()` auto-generates valid groups
- `SwapSuggestionService::suggest()` recommends member swaps
- Print view: `fiche-securite-pdf.blade.php` (A4 safety sheet with emergency info)

## Event Photos

- Members upload photos to events (`event_photos` table)
- Gallery component with fullscreen viewer
- `SocialPublishService` auto-posts eligible photos to Facebook/Instagram
- Quality check via `ImageQualityService::score()`

## Calendar

- Month/week/day views
- Color-coded by event_type (configurable hex per type)
- iCal feed at `/calendar/feed` (CalendarFeedController)
- Recurring patterns via `season_patterns` table

## Instructor Calendar

- Weekly grid showing instructor availability
- Activity types/colors come from `config/activity_types.php` (13 selectable + `closed` for styling) — see Event Types above
- `InstructorAvailability` model: user_id, event_id, date, slot, activity_type, note — see `devdocs/instructor-planning.md`
- AJAX toggle (click to add/remove availability)
- Auto-registers instructor for the event when marking available
- Instructor initials + colors stored in `member_details.instructor_initial` / `instructor_color`

## Event Email

- `participant_email` is set after creation via `MailAliasService::eventMailto($event->id)` (`EventController.php:186`) — plus-addressed by default (`cep+event.42@clubcep.eu`, RFC 5233, works with zero mail-server config), or a bare `event-42@clubcep.eu` form once the admin confirms the domain is a catch-all (`ThemeSetting` `mail_bare_aliases`)
- Bureau/instructors can email all confirmed participants via a `mailto:` link
- Visible at bottom of event detail page (only for bureau/instructors)
- Inbound mail to that alias is resolved back to the event's confirmed participants by `MailAliasService::resolveEventParticipants()`; a legacy `members.s{id}@` form from the old CEP system is also still recognized

## External Registrations (Federation API)

- Partner clubs can register external divers via API
- `external_registrations` table tracks these separately
- Status flow: pending → approved/rejected (by bureau)
- Slot limit: `external_slots` on event

### Key decisions

- **Federation licence gate holds instead of rejecting** — `EventRegistrationService.php:101-118` creates a `pending_licence` row rather than blocking registration outright or silently waitlisting. Why: the bureau can still see the member intends to come and re-check once the licence is sorted (`EventController::recheckLicence()`), instead of the attempt disappearing.
- **Medical non-compliance warns, doesn't block** — `EventRegistrationService.php:91-96`. Why: a lapsed medical certificate is something the member must fix before the event, not a reason to refuse the registration attempt now; missing profile fields (`hasDiveProfile()`) *do* hard-block, since there's no data to evaluate compliance against at all.
- **Waiting-list positions aren't renumbered on promotion** — `EventRegistrationService::cancel()`, lines 240-246. Only the promoted registration's position is cleared; the rest keep their original gapped numbers. Simpler than a full renumber and the position is only ever used to pick "next" via `orderBy`.
- **Gear lending restricted to `dive`/`trip` events** — `EventController.php:295` and `resources/views/events/_participant_row.blade.php:97`. Why: tanks/BCDs/weights are only meaningful to lend for diving occasions, not pool/social/theory sessions.
- **Instructor roster split uses the live Spatie role, not `users.role_id`** — `resources/views/events/show.blade.php:389`. The legacy `role_id` column was never updated on demotion, so a former instructor kept showing under "Instructors" on every event; checking the live role fixed that (commit `0fdced2`).
- **`typeColor()` prefers an explicit `color_hex` over the config-driven colour** — `app/Models/Event.php:267-282`. Why: `config/activity_types.php` is the single source of truth shared with the instructor-planner legend, but a per-event override must still be possible without touching config.

### Test coverage

- `tests/Feature/EventRegistrationWorkflowTest.php` — registration/cancellation, waiting-list promotion and ordering, duplicate-registration rejection, the instructor-bucket live-role split, who can unregister whom, the registered-by/unregistered-by audit line.
- `tests/Feature/EventFederationLicenceTest.php` — `pending_licence` gate on registration, `recheckLicence()` promotion (including falling back to waiting if the event filled up meanwhile), licence-lapse flags shown to bureau for confirmed members/instructors/assistants.
- `tests/Feature/EventGearLoanTest.php` — gear-loan shorthand parsing/lending/returning, and that lending is blocked outside `dive`/`trip` events even for bureau.
- `tests/Unit/EventModelTest.php` — `typeColor()` resolution order, `isRegistrationOpen()` gating, `mapsUrl()`/`mapsEmbedUrl()`, club-timezone handling in `startsAt()`/`parseClubLocalToUtc()`.
- `tests/Feature/CalendarTodayHighlightTest.php` — today's cell marked in the month grid, never marked outside the current month.
- `tests/Feature/CancelledEventsHiddenTest.php` — `scopeNotCancelled()` visibility rules across the admin dashboard, member calendar, and instructor planning.
- `tests/Feature/EventChangeRecapTest.php`, `tests/Feature/EventCommunicationHistoryTest.php` — bureau/instructor-only change recap and per-event communication history.
- `tests/Feature/EventParticipantEmailTest.php` — `participant_email` plus-addressed vs. bare-alias generation.
- `tests/Feature/EventPhotoUploadTest.php`, `tests/Feature/EventFocusGroupTest.php`, `tests/Feature/EventTimezoneTest.php`, `tests/Feature/EventRoutineFoldTest.php` — photo/video/zip upload handling, focus-group tagging on the calendar, UTC storage of inscription open/close times, and the "routine" venue-details folding UX.
