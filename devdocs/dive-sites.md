## dive-sites.md — Dive Site Database

### Why this exists

If a dive goes wrong, the dive director needs the nearest hospital, hyperbaric chamber, and emergency VHF channel on paper in seconds, not looked up mid-emergency — that's why this is a structured record per site rather than free-text in the event description. Centralizing site data also means an event just links to a site instead of every organizer re-typing depth limits, access directions, and facilities each time the club returns to the same quarry or reef.

## Overview

Admin-managed database of dive sites with rich metadata covering location, diving conditions, safety infrastructure, logistics, and media. Used by events, buddy requests, and dive groups. Access is gated by the `role:bureau_master,bureau_finance,bureau_technical` middleware on `routes/admin.php` (any bureau role, not a dedicated permission).

## Data Model

### `dive_sites` Table (32 columns: 29 listed below + `id`/`created_at`/`updated_at`)

#### Location
| Column | Type | Purpose |
|--------|------|---------|
| `name` | varchar | Site name |
| `country` | varchar | Country |
| `region` | varchar | Region/area |
| `latitude` | decimal(10,7) | GPS latitude |
| `longitude` | decimal(10,7) | GPS longitude |

#### Diving Conditions
| Column | Type | Purpose |
|--------|------|---------|
| `max_depth` | int | Maximum depth in meters |
| `water_type` | varchar | One of 6 types (see below) |
| `conditions` | text | Current/visibility/thermocline info |
| `marine_life` | text | Notable flora/fauna |

#### Safety Infrastructure
| Column | Type | Purpose |
|--------|------|---------|
| `nearest_hospital` | text | Hospital name + address |
| `emergency_phone` | varchar | Local emergency number |
| `vhf_channel` | varchar | VHF radio channel for coast guard |
| `required_safety_equipment` | text | Mandatory equipment (e.g. SMB, DSMB) |
| `nearest_hyperbaric_chamber` | varchar | Chamber name + address |
| `hyperbaric_phone` | varchar | Chamber phone number |
| `hospital_distance_km` | smallint | Distance to nearest hospital |
| `hyperbaric_distance_km` | smallint | Distance to nearest chamber |
| `safety_notes` | text | Additional safety information |

`emergency_phone`, `vhf_channel`, `required_safety_equipment`, `nearest_hyperbaric_chamber`, `hyperbaric_phone`, `hospital_distance_km`, and `hyperbaric_distance_km` are printed on the fiche de sécurité and populated by the seed data (`CepSeeder.php`), but none of them appear in the admin create/edit form (`resources/views/admin/dive-sites/form.blade.php`) or its `validate()` allowlist (`DiveSiteController.php:78-101`) — there is currently no admin UI to set or change them for a new site.

#### Logistics
| Column | Type | Purpose |
|--------|------|---------|
| `entry_fee` | decimal(8,2) | Access cost |
| `booking_url` | varchar | Online reservation URL |
| `food_options` | text | Nearby restaurants/shops |
| `facilities` | text | Showers, parking, compressor, etc. |
| `access_notes` | text | How to get there, parking tips |
| `website_url` | varchar | Official site URL |

#### Media
| Column | Type | Purpose |
|--------|------|---------|
| `image_path` | varchar | Site photo (stored in `dive-sites/` on public disk) |
| `map_image_path` | varchar | Map/satellite image |
| `site_plan_path` | varchar | Underwater site plan (image or PDF) |
| `safety_docs_folder` | varchar | Folder path for related safety documents |

#### Status
| Column | Type | Purpose |
|--------|------|---------|
| `is_active` | bool | Whether site appears in selections |

## Water Types (6)

`sea`, `lake`, `quarry`, `river`, `pool`, `cenote`

## Controller: `Admin\DiveSiteController`

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /admin/dive-sites` | List all sites |
| `create` | `GET /admin/dive-sites/create` | Create form |
| `store` | `POST /admin/dive-sites` | Save new site with file uploads |
| `edit` | `GET /admin/dive-sites/{diveSite}/edit` | Edit form |
| `update` | `PUT /admin/dive-sites/{diveSite}` | Update with file replacement |
| `destroy` | `DELETE /admin/dive-sites/{diveSite}` | Delete site + remove stored image |

### File Uploads
- Image, map, and site plan stored via `Storage::disk('public')` in `dive-sites/`
- On update, old file is deleted before storing replacement
- Max sizes: images 5MB, site plan 10MB (supports PDF)

## Model: `DiveSite`

- `events()` → HasMany Event (sites linked via `events.dive_site_id`)
- `scopeActive()` → filters `is_active = true`
- `mapsUrl()` → generates Google Maps URL (uses lat/lng if available, falls back to name search)
- Casts: `latitude`/`longitude` → decimal:7, `is_active` → boolean
- The model's PHPDoc declares a `water_temperature` property (`DiveSite.php:15`), and `DiveGroupController`/`SwapSuggestionService` read `$event->diveSite?->water_temperature` for cold-water homogeneity penalties — but no migration ever added this column and it isn't in `$fillable`, so it is always `null` and those callers always fall back to their hardcoded `15.0` default (see `devdocs/dive-groups.md`).

## Usage Across the App

| Context | How dive sites are used |
|---------|------------------------|
| Events | `events.dive_site_id` FK — shows site info on event detail page |
| Buddy requests | `buddy_requests.dive_site_id` FK — optional site for buddy search |
| Dive groups | Planned depth validated against `dive_sites.max_depth` |
| Weather widget | Lat/lng used to fetch Open-Meteo forecast |
| Safety sheet (PDF) | Hospital/chamber distances and emergency phones printed on fiche de sécurité |

### Key decisions

- **Controller-level `validate()` instead of a Form Request** — `DiveSiteController.php:76-102`. Every other admin controller in the project uses a dedicated Form Request class (per `AGENTS.md`/`CLAUDE.md` convention); dive sites validate inline instead — a deviation worth fixing if this controller is touched again, not a deliberate pattern to copy.
- **Safety-contact fields have no admin UI** — `emergency_phone`, `vhf_channel`, `nearest_hyperbaric_chamber`, `hyperbaric_phone`, `hospital_distance_km`, `hyperbaric_distance_km`, `required_safety_equipment` are absent from both `form.blade.php` and the `validate()` allowlist, even though they're printed on the safety PDF. They're currently only populated by seed data (`CepSeeder.php`), so a newly created site has no safety-contact info until someone adds it directly to the database.
- **`is_active` soft-hides rather than deletes** — `scopeActive()` (`DiveSite.php:65-68`) filters inactive sites out of selection lists while `destroy()` still hard-deletes the row and its image. The two aren't symmetric: deactivating is reversible, deleting isn't.
- **Access is role-based, not permission-based** — unlike the dive-group planner and partnerships (gated by dedicated `can:` permissions so they can be opened to specific people later), dive sites are gated by the blanket `role:bureau_master,bureau_finance,bureau_technical` middleware on all of `routes/admin.php` — any bureau role can manage them.

### Test coverage

- `tests/Feature/DiveSiteTest.php` — admin index loads, bureau can create/update a site, a plain member is forbidden from the admin routes. Does not cover file uploads (image/map/site-plan storage or replacement-on-update) or the `mapsUrl()` fallback behaviour.
