## license.md — RSA License System

### Why this exists

DivingClub-Manager is open-source and self-hostable, but the project still
needs a sustainable way to fund development for larger clubs — the free tier
(≤200 active members) covers CEP itself and clubs of similar size at no cost,
while bigger installations are asked to buy a license. The design in
`LicenseService` is explicit about its own limits (see the class docblock):
this is PHP running on an operator-controlled server, so a determined admin
can always patch around it; the goal stated in the code is only to make
bypassing it more effort than buying a license, via several independent,
individually weak checks rather than one strong gate.

## Overview

Free tier allows up to 200 members. Beyond that, an RSA-signed license key is required. The system uses defense-in-depth: asymmetric signatures, cross-verification from multiple call sites, and watermark injection on unlicensed installs. (Self-integrity checking is designed in but currently a no-op — see Defense Layers below.)

## Architecture

| Component | Location | Purpose |
|-----------|----------|---------|
| `LicenseService` | `app/Services/LicenseService.php` | Core verification logic |
| `CheckLicense` | `app/Http/Middleware/CheckLicense.php` | Per-request gate |
| License key storage | `theme_settings` table, key `license_key` | Persisted key value |
| Key generation | `scripts/generate-license.php` | Offline tool (private key held by developer) |

## License Format

```
base64(payload).base64(signature)
```

Payload JSON:
```json
{
  "domain": "clubcep.lu",
  "max_members": 200,
  "expires": "2027-06-01"
}
```

Signed with RSA-2048 (OPENSSL_ALGO_SHA256). Public key embedded in LicenseService.

## `LicenseService` Methods

| Method | Purpose |
|--------|---------|
| `memberCount()` | Returns the count of active, classified members only (excludes `former`/other inactive statuses and unclassified users) — not `User::count()` |
| `freeTierLimit()` | Decodes obfuscated limit (base64 of `free_200` → extracts `200`) |
| `needsLicense()` | True if member count exceeds free tier |
| `isValid()` | Primary validation: integrity check → free tier check → verify key |
| `verify(string $license)` | Cryptographic verification: decode, verify RSA signature, check domain/cap/expiry |
| `licenseDetails()` | Decoded payload of the configured key (domain/max_members/expires), for admin display even if expired/invalid |
| `watermark()` | Returns "UNLICENSED — {url}" if invalid, null if valid |
| `flushCache()` | Clears cached result (call after key changes) |
| `status()` | Returns array with member_count, free_tier_limit, needs_license, is_valid, integrity_ok, license_details |

## Verification Flow

```
isValid()
  1. Per-request cache hit? → return cached
  2. Integrity check (SHA-256 of critical files) → fail closed if tampered
  3. needsLicense()? → if ≤200 members, return true (no license needed)
  4. Load license_key from theme_settings
  5. Cache::remember(15 min) → verify(key)
  6. verify():
     a. Split on "." → payload + signature
     b. Base64-decode both
     c. openssl_verify(payload, signature, PUBLIC_KEY, SHA256) === 1?
     d. JSON-decode payload
     e. Check domain binding (config('club.domain'))
     f. Check member cap (max_members >= current count)
     g. Check expiry (expires >= now)
```

## Defense Layers

1. **Asymmetric RSA signature** — can't forge without private key
2. **Self-integrity check** — designed as SHA-256 of LicenseService.php, CheckLicense.php, routes/web.php, but `integrityOk()` is currently a hard `return true;` — `INTEGRITY_HASHES` is defined but never read, so this layer provides no actual protection today, in any environment
3. **Cross-verification** — middleware, boot check, and view-level all verify independently
4. **Watermark injection** — unlicensed installs get visible "Unlicensed" text in PDF output
5. **Audit trail** — failed checks logged with stack trace
6. **Obfuscated constants** — tier limit encoded as base64, not a plain integer

## Middleware: `CheckLicense`

Applied to registration routes. If `needsLicense()` and `!isValid()`, blocks new user registration with an appropriate error. Does not block login or existing member access.

## Caching

- Result cached for 900 seconds (15 minutes) keyed on `lic_v_{xxh3(key)}`
- Per-request static cache avoids repeated checks within one HTTP request
- `flushCache()` called when admin updates the license key

## Admin UI

Bureau can view license status and enter/update the license key via Admin → Settings. Shows member count, free tier limit, and current validity.

## Key decisions

- **`memberCount()` counts only active, classified members**, excluding `former` and any other `MemberStatus::inactiveSlugs()` status and unclassified (`status_id = null`) rows (`app/Services/LicenseService.php:76-84`) — the same exclusion the rest of the app already uses for default member listings (`MailAliasService::allActive()`), so a club that loses members over time isn't held to a licensed cap based on historical headcount.
- **The free tier limit is obfuscated (base64 of `free_200`), not a plain `200` constant** (`app/Services/LicenseService.php:67-68, 86-92`) — one of several "casual patching" deterrents listed in the class docblock; the code is explicit that this is a speed bump, not real protection.
- **Self-integrity checking is designed but currently disabled.** `integrityOk()` is a hard `return true;` and `INTEGRITY_HASHES` is an empty array never populated or read (`app/Services/LicenseService.php:65, 104-107`) — the docblock and `tests/Unit/LicenseServiceTest.php::test_integrity_ok_returns_true_when_hashes_empty` both confirm this is deliberate/known, not an oversight to "fix" without first deciding whether to actually wire it up.
- **Verification result is cached for 15 minutes, keyed by a hash of the license key**, not the request (`app/Services/LicenseService.php:70-71, 133-154`) — avoids an RSA `openssl_verify()` call on every request while still picking up a newly-entered key quickly; `flushCache()` is called explicitly after an admin edits the key so the 15-minute window never has to be waited out.
- **`CheckLicense` only gates new registration, never login or existing usage** (`app/Http/Middleware/CheckLicense.php:26-34`) — an over-limit club keeps working for its current members; only growth past the cap is blocked, which matches a "pay when you outgrow the free tier" model rather than locking out an installation that's already running.
- **The watermark is injected via a shared view variable in `AppServiceProvider::boot()`, independent of the registration middleware** (`app/Providers/AppServiceProvider.php:40-47, 132`) — the docblock notes this is deliberate cross-verification: removing `CheckLicense` alone does not remove the "UNLICENSED" watermark from generated PDFs.

## Test coverage

- `tests/Unit/LicenseServiceTest.php` — pure, no-database unit tests for `verify()`'s rejection of malformed/empty/tampered license strings, the decoded free-tier limit (`200`), and the current `integrityOk()` no-op.
- `tests/Feature/LicenseServiceMemberCountTest.php` — `memberCount()` against a real database: active members count, former members don't, unclassified members don't.
