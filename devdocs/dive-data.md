## dive-data.md — Dive Data Import & Export

### Why this exists

Members already log their real dive depth and duration on their dive computer, and re-typing it into the club's planned-dive records is friction nobody wants — UDDF import closes that gap by letting a computer's native export populate the actual numbers against the matching club event. DAN DL7 export exists for a different audience entirely: it's the pipe-delimited format the DAN Project Dive Exploration research program expects, so the club can contribute anonymized dive-profile data to diving-safety research without building a custom integration per request.

## Overview

Members upload UDDF files from dive computers to populate actual dive parameters (depth, duration). Bureau exports club dive data as UDDF or DAN DL7 format for research programs.

## Formats

| Format | Standard | Direction | Audience |
|--------|----------|-----------|----------|
| UDDF 3.2.1 | Universal Dive Data Format (XML) | Import + Export | Individual members |
| DAN DL7 | DAN Project Dive Exploration (pipe-delimited text) | Export only | Bureau → DAN research |

## Controller: `DiveDataController`

| Method | Route | Purpose |
|--------|-------|---------|
| `importUddf` | `POST /dive-data/import-uddf` | Upload UDDF XML, match dives to events |
| `exportUddf` | `GET /dive-data/export-uddf` | Generate UDDF from user's dive log |
| `exportDan` | `GET /admin/export-dan?year=2026` | DAN DL7 export (bureau only — admin-prefixed, not under `/dive-data/`) |

## UDDF Import Flow

```
Member uploads .uddf/.xml file (max 10MB)
  → UddfService::parse() extracts dive profiles
  → For each dive:
    1. Match to Event by date (event_date = dive date)
    2. Find user's DiveGroupMember for that event
    3. Update dive_group with actual_depth and actual_duration
  → Return count of matched dives
```

## `UddfService`

### `parse(string $xmlContent): array`

Returns:
```php
[
  'dives' => [
    ['datetime' => Carbon, 'max_depth' => float, 'duration_minutes' => int, 'min_temperature' => float, 'deco_stops' => [...], 'safety_stop' => bool, ...]
  ],
  'divers' => [],   // initialized but never populated — parse() has no code path that fills this key
  'sites' => ['site_id' => ['name', 'latitude', 'longitude', 'max_depth']]
]
```

Parses UDDF 3.2.x XML structure:
- `<divesite>` → site metadata
- `<profiledata><repetitiongroup><dive>` → individual dives
- `<informationbeforedive>` → date, time, site reference
- `<samples><waypoint>` → profile data (depth, time, temp)

### `export(User $user, iterable $diveGroupMembers): string`

Generates complete UDDF 3.2.1 XML document with:
- Generator metadata (DivingClub Manager)
- Diver profile from user details
- Dive sites from associated events
- Dive profiles (one per group membership)

## `DanExportService`

### `export(Collection $diveGroupMembers): string`

Generates DAN DL7 pipe-delimited text with three record types:

**File Header:**
```
DL7|20260604|DivingClub Manager 1.0|
```

**ZDH (Diver Header)** — one per member:
```
ZDH|user_id|last_name|first_name|date_of_birth|sex||
```

**ZDL (Dive Log)** — one per dive:
```
ZDL|date|time|max_depth||site_name|country|water_type|dive_mode||||
```

**ZDT (Diver Trailer)** — dive count, one per diver:
```
ZDT|dive_count|
```

**DLT (File Trailer)** — **missing from the previous version of this doc**: the file ends with one summary line, diver count and total dive count across all divers (`DanExportService.php:86`):
```
DLT|diver_count|total_dive_count|
```

## Data Dependencies

Import relies on:
- Events existing with correct dates
- User being assigned to a DiveGroup for that event
- DiveGroupMember linking user → group → event

Export relies on:
- DiveGroupMember records with loaded diveGroup.event.diveSite
- User detail for demographic data (DAN format)

## Validation

- Upload: `mimes:xml,uddf`, max 10MB
- DAN export: filtered by year parameter (defaults to current year)

### Key decisions

- **Dive-to-event matching is by date only, scoped to the importing member's own dive group membership.** `DiveDataController::importUddf()` (`app/Http/Controllers/DiveDataController.php:35-41`) matches `Event::whereDate('event_date', $dive['datetime']->toDateString())` then requires a `DiveGroupMember` row for `auth()->id()` on that event. Why: there's no dive-computer-to-club-dive correlation beyond the calendar date, so a member diving twice in one day on their own (not at a club event) can't be disambiguated — the import silently skips dives with no matching event/group.
- **`safety_stop` detection is a heuristic, not read from an explicit UDDF field when absent.** `detectSafetyStop()` (`UddfService.php:148-164`) only triggers if `informationafterdive/safetystop` is missing, checking for ≥2 minutes held at 3–6m during ascent. Why: not every dive computer populates the explicit UDDF safety-stop field, so the importer infers it from the depth/time samples instead of losing the data point.
- **Temperature conversion assumes UDDF's Kelvin convention.** `parseDive()` subtracts 273.15 from `<temperature>` (`UddfService.php:101`) and divides tank pressure by 100000 assuming Pascals (`UddfService.php:141-142`). Why: this is the UDDF 3.2.x spec's unit convention — a dive computer exporting non-compliant units would silently produce wrong values, since there's no unit-attribute check.
- **DAN export fields the system doesn't track are left as empty pipe-delimited placeholders** (height/weight in `ZDH`, bottom time/surface interval/tank pressures in `ZDL` — `DanExportService.php:51-52,70,75-77`) rather than omitting the columns. Why: DL7 is a fixed-column pipe format — dropping a column would shift every subsequent field and corrupt the row for DAN's parser.

### Test coverage

- `tests/Unit/UddfServiceTest.php` — `parse()` on a minimal UDDF document, a dive missing `<datetime>` being skipped, depth/temperature extraction from `<waypoint>` samples, and `detectSafetyStop()` (via `ReflectionMethod`, since it's private) across held-at-5m, too-short, no-ascent, and 3m-boundary cases.
- No test exists for `DanExportService::export()`, nor a feature test for `DiveDataController`'s import/export/`export-dan` HTTP endpoints (event matching, dive-group update, authorization on `/admin/export-dan`).
