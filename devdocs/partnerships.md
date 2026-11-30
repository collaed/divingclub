## partnerships.md — Inter-Club Federation API

### Why this exists

DivingClub-Manager is multi-tenant by *instance*, not by database — each club (CEP, a partner club in Alsace, etc.) runs its own installation with its own members and events. Clubs still want to pool dive trips with limited external slots (a quarry outing, a boat trip) without merging member databases or giving outsiders accounts. The federation API lets one club's instance publish selected events and accept registrations from another club's members purely over HTTP, keeping each club's membership data in its own database. Not to be confused with `App\Models\Federation` (FFESSM/CMAS/etc. certifying bodies, see `devdocs/medical.md`) — same word, unrelated concept.

## Overview

Bidirectional partnership system allowing clubs to share events and register external members across instances. Each club runs its own DivingClub-Manager instance; they exchange data via a REST API authenticated with shared API keys.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `club_partnerships` | Partner club definitions | id, name, base_url, api_key_id, api_secret_hash (bcrypt), their_api_key_id, their_api_secret (encrypted), is_active, last_sync_at |
| `external_registrations` | External member registrations for our events | event_id, partnership_id, external_member_name, external_member_email, external_member_phone, external_member_federation, external_member_licence_no, external_member_emergency_contact, external_member_iban, external_cert_level, external_medical_valid_until, status, notes, external_ref |

## Credential Architecture

Each partnership stores **two** credential sets:

1. **Inbound** (our side, for partner to call us):
   - `api_key_id` — plain text identifier
   - `api_secret_hash` — bcrypt hash of the secret (we never store the raw secret)
   
2. **Outbound** (their side, for us to call them):
   - `their_api_key_id` — plain text
   - `their_api_secret` — encrypted with `Crypt::encryptString()` (reversible, needed for outbound calls — it must be decrypted again to put in the `X-Club-Secret` header when we call them, so a one-way hash like the inbound side can't be used here)

## Authentication

All API requests carry two headers:
```
X-Club-Key-Id: <key_id>
X-Club-Secret: <raw_secret>
```

Server looks up `club_partnerships` by key_id, then `Hash::check(secret, api_secret_hash)`.

## API Endpoints (Inbound — `FederationApiController`)

| Method | Route | Purpose |
|--------|-------|---------|
| `GET` | `/api/federation/events` | List federated events with slot availability |
| `POST` | `/api/federation/register` | Register external member for an event |
| `DELETE` | `/api/federation/register/{id}` | Cancel a registration |
| `GET` | `/api/federation/register/{id}` | Check registration status |

### GET /api/federation/events Response
```json
{
  "events": [{
    "id": 42,
    "title": "Quarry Dive Remerschen",
    "event_date": "2026-07-15",
    "event_time": "09:00",
    "location": "Remerschen quarry",
    "event_type": "quarry",
    "external_slots": 5,
    "slots_taken": 2,
    "estimated_cost": 25.00
  }]
}
```

Only returns events where `is_federated = true`, `status = 'published'`, `event_date >= today`.

### POST /api/federation/register
Creates an `ExternalRegistration` with `status = 'pending'`. Checks slot availability (`external_slots - slots_taken > 0`). Returns 409 if no slots.

### Registration Status Flow
```
pending → approved (by host club bureau)
pending → rejected (by host club bureau)
pending → cancelled (by sending club via DELETE)
```

## Admin UI (`Admin\PartnershipController`)

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /admin/partnerships` | List partners with registration counts |
| `create` | `GET /admin/partnerships/create` | Form with auto-generated key pair |
| `store` | `POST /admin/partnerships` | Save partnership credentials |
| `destroy` | `DELETE /admin/partnerships/{id}` | Remove partnership |
| `remoteEvents` | `GET /admin/partnerships/{id}/remote-events` | Fetch and display partner's federated events |
| `registrations` | `GET /admin/partnerships/registrations` | List all external registrations |
| `approveRegistration` | `POST /admin/partnerships/registrations/{id}/approve` | Approve + email notification |
| `rejectRegistration` | `POST /admin/partnerships/registrations/{id}/reject` | Reject + email notification |

All routes above are gated behind the `manage partnerships` permission, not the general bureau role — called out in `routes/web.php:445-446` as "not open to the whole bureau yet, its own permission so it can be delegated once the feature is ready" (the routes themselves live in `routes/web.php:447-455`, moved out of `routes/admin.php` for that reason — see the pointer comment left at `routes/admin.php:349-350`).

## Email Notifications

When bureau approves/rejects an external registration, the external member gets an email (if email provided) with event details and status.

## Event Federation Fields

On `events` table:
- `is_federated` (bool) — whether event is visible to partner clubs
- `external_slots` (int) — how many spots reserved for external members (0 = unlimited)

## Security

- Inbound secrets are bcrypt-hashed (irreversible)
- Outbound secrets are Laravel-encrypted (reversible, needed for HTTP calls)
- Key pair generated via `ClubPartnership::generateKeyPair()` at creation time
- `is_active` flag allows disabling a partnership without deleting
- All requests timeout at 10 seconds

## Key decisions

- **Asymmetric credential storage by direction, not a single shared secret**: inbound secrets are bcrypt-hashed (`Hash::make`, app/Http/Controllers/Admin/PartnershipController.php:50) while outbound secrets are reversibly encrypted (`Crypt::encryptString`, same file:52) — the inbound side only ever needs to *verify* a secret presented to us (`Hash::check`, app/Http/Controllers/Api/FederationApiController.php:30), the outbound side needs to *send* ours, so one direction can afford a one-way hash and the other can't.
- **Partnerships are a flat API-key pair, not OAuth/JWT**: `X-Club-Key-Id`/`X-Club-Secret` headers checked per-request (app/Http/Controllers/Api/FederationApiController.php:20-35) — adequate for a handful of manually-provisioned club pairs, avoids running a token-issuing/refresh flow between independent Laravel installs.
- **External registrations are their own table, not `event_registrations` rows**: `ExternalRegistration` (app/Models/ExternalRegistration.php) duplicates member-shaped fields (`external_member_name`, `external_cert_level`, etc.) as plain columns rather than FKs, because the external member has no `User` row in this instance at all — there's nothing to foreign-key to.
- **Slot capacity is checked, then re-checked**: both the admin-visible count (`devdocs` events response) and `register()` independently recompute `externalRegistrations()->whereIn('status', ['pending','approved'])->count()` against `external_slots` (app/Http/Controllers/Api/FederationApiController.php:99-101) rather than trusting a cached counter — avoids overselling the handful of external slots a club offers, at the cost of a race window between two near-simultaneous registrations (no DB lock taken).
- **`manage partnerships` is its own permission, not bundled into the bureau role**: routes live under `can:manage partnerships` in `routes/web.php:447`, deliberately separated from the rest of `/admin` so the feature can be delegated to one person without opening it to the whole bureau (comment at `routes/web.php:445-446`).
- **No automated retry/reconciliation for outbound sync**: `remoteEvents()` makes a single synchronous `Http::timeout(10)` call (app/Http/Controllers/Admin/PartnershipController.php:78) and shows a flash error on failure — there's no background job retrying a down partner, so a partner outage is a manual "try again later" for the admin, not a queued retry.

## Test coverage

- `tests/Feature/FederationSyncIntegrityTest.php` — the only automated coverage of this feature: `POST /api/federation/register` date parsing/coercion (null, zero-dates, malformed strings), unicode member names, and the external-slot capacity limit (409 on overflow). The rest of the file (legacy-sync date helpers, `member_details` JSON columns) is unrelated legacy-import testing bundled into the same file.
- **Gap**: no automated test exercises `PartnershipController` (create/store/destroy/approve/reject), the `X-Club-Key-Id`/`X-Club-Secret` authentication failure paths, or `remoteEvents()`/outbound calls — only `tests/e2e/screenshot_partnership.py` (a manual screenshot script, not a PHPUnit assertion) touches the admin UI.
