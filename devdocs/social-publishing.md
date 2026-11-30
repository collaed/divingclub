## social-publishing.md — Social Media Auto-Publishing

### Why this exists

Members expect event photos to show up on the club's Facebook group and Instagram without someone manually re-uploading them after every dive trip, but a public Instagram feed can't carry the same photos as a closed Facebook group — faces of members who never consented to public exposure need to stay off Instagram. `SocialPublishService` encodes that split as two independent eligibility checks (`isEligibleForFacebook` / `isEligibleForInstagram`) so the same photo can legitimately go to one platform and not the other.

## Overview

Automatically publishes approved event photos to Facebook (closed group) and Instagram (public). Different eligibility rules per platform: Facebook allows faces (private group), Instagram excludes faces (public). Uses Meta Graph API v19.0. **Only the Facebook path is actually wired up today** — see Key decisions.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `social_publish_logs` | Publication tracking | id, platform, publishable_type, publishable_id, external_post_id, status, error_message, published_at |
| `event_photos` (fields) | Source content | has_faces, approved, gdpr_consent |

## Platforms

### Facebook (Closed Group)
- Publishes to club's private Facebook group
- **Allows photos with faces** (group is closed, members only)
- Config: `fb_group_id`, `fb_publish_enabled`, `fb_group_is_closed` (must be '1')
- Credentials: `config('services.facebook.page_token')`

### Instagram (Public)
- Publishes to club's Instagram account
- **Excludes photos with faces** (`has_faces = true` → ineligible)
- Uses two-step container→publish flow (Graph API requirement)
- Config: `ig_account_id`, `ig_publish_enabled`
- Credentials: `config('services.instagram.access_token')`
- Requires publicly accessible image URL for container creation

## Eligibility Rules

### Base Eligibility (both platforms)
1. `photo.gdpr_consent = true`
2. `photo.approved = true`
3. `ThemeSetting::get('social_auto_publish') = '1'`
4. Uploader has not set `public_photos_banned`

### Facebook-specific
5. `fb_publish_enabled = '1'`
6. `fb_group_is_closed = '1'` (safety check — only post to closed groups)
7. `page_token` configured
8. Not already published to Facebook

### Instagram-specific
5. `ig_publish_enabled = '1'`
6. `access_token` configured
7. `ig_account_id` configured
8. **`photo.has_faces = false`** (critical — public platform, no faces without explicit consent)
9. Not already published to Instagram

## Service: `SocialPublishService`

| Method | Purpose |
|--------|---------|
| `isEligibleForFacebook(EventPhoto)` | Check FB eligibility |
| `isEligibleForInstagram(EventPhoto)` | Check IG eligibility |
| `publishToFacebook(EventPhoto)` | Upload photo to FB group |
| `publishToInstagram(EventPhoto)` | Two-step IG publish |
| `processQueue()` | Batch publish up to 10 eligible photos |

### `processQueue()` Flow
1. Query up to 10 approved+consented EventPhotos
2. For each photo, check Facebook eligibility → publish if eligible
3. For each photo, check Instagram eligibility → publish if eligible
4. Return count of successful publications

### Facebook Publish Flow
```
POST https://graph.facebook.com/v19.0/{group_id}/photos
  - multipart: source (file contents), message (caption), access_token
  → Success: save external_post_id, status=published
  → Failure: save error_message, status=failed
```

### Instagram Publish Flow (two-step)
```
Step 1: POST /v19.0/{account_id}/media
  - image_url (public URL), caption, access_token
  → Returns container_id

Step 2: POST /v19.0/{account_id}/media_publish
  - creation_id (container_id), access_token
  → Returns published media_id
```

## Log Status Flow

```
pending → published (success)
pending → failed (API error, not eligible)
```

## Caption Format

```
{event.title}
{photo.caption}   ← if present
```

## Configuration (theme_settings keys)

| Key | Purpose |
|-----|---------|
| `social_auto_publish` | Master switch (1/0) |
| `fb_publish_enabled` | Facebook toggle |
| `fb_group_id` | Facebook group ID |
| `fb_group_is_closed` | Safety flag — only publish to closed groups |
| `ig_publish_enabled` | Instagram toggle |
| `ig_account_id` | Instagram Business Account ID |

## Scheduled Execution

Corrected: `processQueue()` has **no callers anywhere in the codebase** — it is not wired to a scheduled task or console command (checked `routes/console.php` and `app/Console/Commands/`). The real trigger is synchronous: `EventController` calls `SocialPublishService::publishToFacebook($photo)` directly, inline, right after a non-video `EventPhoto` is created from an upload (`EventController.php:481-483`) — not batched, not queued, and Instagram is never called from application code at all. `processQueue()` and `publishToInstagram()` exist and are exercised by nothing; treat them as available-but-unused rather than an active pipeline.

### Key decisions

- **Photos are approved and GDPR-consented by default, not opt-in.** `EventPhoto.approved` defaults to `true` in the schema (`database/migrations/2026_03_17_234400_add_event_photos_and_club_iban.php:20`), and `EventController` hardcodes `'gdpr_consent' => true` on every upload (`EventController.php:477`) — eligibility is effectively gated by `social_auto_publish` + `public_photos_banned` + face detection alone, not by an explicit per-photo consent step.
- **Facebook publish fires synchronously at upload time**, not via the `processQueue()`/batch path the service also exposes (`EventController.php:481-483`) — simplest-thing-that-works for the one path actually used; `processQueue()` looks designed for a scheduled batch but nothing schedules it.
- **Instagram is implemented but dead.** `publishToInstagram()` and the Instagram branch of `processQueue()` are unreachable from any controller, command, or route — the eligibility rules (no faces, `ig_publish_enabled`, `ig_account_id`) are correct as documentation of intent but describe code that never runs today.
- **Face detection, not a manual flag, drives the Instagram face exclusion.** `isEligibleForInstagram()` checks `$photo->has_faces` (set by `FaceDetectionService` at upload — see `EventController.php:465`), so the public/private split is automatic rather than requiring a human to tag which photos show faces.
- **`fb_publish_enabled` defaults to enabled, `ig_publish_enabled` does not.** `ThemeSetting::get('fb_publish_enabled', '1')` vs `ThemeSetting::get('ig_publish_enabled')` with no default (`SocialPublishService.php:46,71`) — Facebook auto-publish is on unless explicitly turned off; Instagram requires explicit opt-in (consistent with it being the public-facing, higher-risk platform).

### Test coverage

No automated tests exist for `SocialPublishService`, `SocialPublishLog`, or the Facebook/Instagram eligibility and publish flows — confirmed via a repo-wide search of `tests/Feature` and `tests/Unit` for `SocialPublish*` and the `*_publish_enabled` theme-setting keys. This is a coverage gap, not an area already proven by tests.
