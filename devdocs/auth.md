## auth.md — Authentication & Authorization

### Why this exists

CEP migrated off a legacy site whose members log in by a free-text username that may contain spaces, plus secondary email addresses accumulated over years of address changes — none of that can be thrown away without locking people out. On top of that, a multi-club open-source product needs a login path that doesn't assume Google/Microsoft accounts (EU institution staff use CAS/EU Login) and a licensing mechanism that lets the free tier stay genuinely free while still metering larger installs. The role system exists to let bureau members delegate narrow admin slices (e.g. federation management) without handing out full `bureau_master` access.

## Authentication Methods

| Method | Implementation | Endpoint |
|--------|---------------|----------|
| Email **or username** / password | `DivingClubUserProvider` resolves the identifier to `primary_email` (ci), a *verified* `user_emails` address (ci), or the legacy `users.username` (ci, spaces allowed) — unverified secondary emails are excluded so an unclaimed inbox can't be used to log in. Passwordless accounts can't use this path. | `/login` |
| OAuth (Google, Microsoft, Facebook, X) | laravel/socialite | `/auth/{provider}/redirect` → `/auth/{provider}/callback` |
| EU Login (CAS) | Custom CAS client | `/eulogin/redirect` → `/eulogin/callback` |
| API key | Custom header-based | `X-Club-Key-Id` + `X-Club-Secret` |

## Login Security

- Rate limiting: `LoginController::store()` (`app/Http/Controllers/Auth/LoginController.php:35-59`) throttles by `identifier|ip` via `RateLimiter` — 5 attempts, 600s (10 min) decay — plus `throttle:5,1` on the route itself. **Corrected**: there is no account lockout. `failed_login_attempts` is an insert-only audit log (read by `Admin\LoginHistoryController`) — it does not feed the throttle decision.
- Password requirements: enforced at registration (min 8, complexity)
- `must_change_password` flag forces redirect to profile on first login
- Email verification required for all actions (EnsureEmailVerified middleware)

## Roles (Spatie Permission)

6 seeded roles (`database/seeders/RoleSeeder.php` seeds the unrelated legacy `legacy_roles` lookup table; the roles below are the real Spatie `roles` table, created by `database/migrations/2026_03_31_102903_migrate_roles_to_spatie_permissions.php`), plus one delegated role added later:

| Role | Slug | Access Level |
|------|------|-------------|
| Public | `public` | Unauthenticated visitors |
| Member | `member` | Profile, events, documents, classifieds, votes |
| Instructor | `instructor` | + Instructor calendar, event management, email to participants |
| Bureau Finance | `bureau_finance` | + Payments, bank reconciliation, fees |
| Bureau Technical | `bureau_technical` | + Equipment, dive sites, medical compliance |
| Bureau Master | `bureau_master` | Full access (super admin) |
| Technical Director | `technical_dir` | Delegated-only: `manage federations` permission (`database/migrations/2026_09_10_190000_add_manage_federations_permission_and_technical_dir_role.php:19`), added without the broader `bureau_technical` grant set |

## Role Checks in Code

```php
// Middleware (routes)
Route::middleware('role:bureau_master,bureau_finance,bureau_technical')->...

// Controller
$this->authorize('...');
abort_unless(auth()->user()->isBureau(), 403);

// Model helpers (User model)
$user->isBureau()          // any bureau_* role
$user->hasRole('instructor')
$user->hasRole('bureau_master')
```

## Member Statuses (10, from member_statuses table, seeded by MemberStatusSeeder)

| Status | Slug | Effect |
|--------|------|--------|
| Membre de droit | `membre_de_droit` | Full rights member |
| Actif | `actif` | Active member (external) |
| Externe | `externe` | External member |
| Fonctionnaire | `fonctionnaire` | Civil servant (fee modifier) |
| Associé | `associe` | Associate member |
| Assimilé | `assimile` | Assimilated member |
| Honoraire | `honoraire` | Honorary (active, no fee) |
| Sympathisant | `sympathisant` | Supporter (lighter membership) |
| Famille | `famille` | Family member (discounted) |
| Ancien membre | `former` | Former / lapsed member (inactive) |

No `junior` status exists on `member_statuses`. A separate, newer layer — the `status_sets` table / `StatusSet` model (`database/seeders/StatusSetSeeder.php`) — groups statuses into eligibility sets (e.g. `fonctionnaire`/`externe`/a "Jeune" set covering enfant+junior ages) on top of this table; see data-model.md.

## Middleware Stack

| Middleware | Class | Purpose |
|-----------|-------|---------|
| `role:{roles}` | CheckRole | Abort 403 if user lacks any of the listed roles |
| `verified.email` | EnsureEmailVerified | Redirect if email not verified OR must_change_password |
| SetLocale | SetLocale | Detects/sets user's preferred locale |
| EnsureInstalled | EnsureInstalled | Redirects to /install if no users exist |
| TrackActivity | TrackActivity | Keeps `users.last_seen_at` fresh; logs page views to `page_visits` when enabled |
| StagingBasicAuth | StagingBasicAuth | HTTP basic auth for staging (skipped if no creds configured) |
| CheckLicense | CheckLicense | Blocks registration if license invalid and >200 members |
| ParseEuropeanDates | ParseEuropeanDates | Converts dd/mm/yyyy inputs to Y-m-d before validation |

## Impersonation

Bureau Master can impersonate any member:
- Start: `POST /admin/members/{user}/impersonate` → stores original user in session
- Stop: `GET /admin/stop-impersonation` → restores original user
- UI shows yellow banner during impersonation

## Privacy Rules

- Regular members cannot see other members' email or phone
- Only profile owner + bureau roles can view private contact info
- Member directory shows name + certification level only
- Emergency contacts visible only to bureau and event instructors

## OAuth Provider Config

`App\Http\Controllers\Auth\SocialAuthController::$providers = ['google', 'microsoft', 'facebook', 'x']`. Configured via `.env`:
- `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET`
- `MICROSOFT_CLIENT_ID` / `MICROSOFT_CLIENT_SECRET`
- `FACEBOOK_CLIENT_ID` / `FACEBOOK_CLIENT_SECRET`
- `X_CLIENT_ID` / `X_CLIENT_SECRET` (config key `services.x`)

No GitHub or LinkedIn provider exists (`config/services.php` has no such keys).

EU Login uses CAS protocol with `EULOGIN_BASE_URL`.

## License System

- RSA-signed license key stored in the `license_key` theme setting (`ThemeSetting::get('license_key', '')`), not a file — only the public key is a file: `scripts/license-public.pem`
- `LicenseService::needsLicense()` → true if member count > 200 (`TIER_SEED` decodes to `free_200`). `memberCount()` counts only non-inactive members (`LicenseService.php:81-84`) — a club approaching the cap can delete former members instead of paying, by design.
- `LicenseService::isValid()` → verifies RSA signature + expiry
- `CheckLicense` middleware blocks new registrations if invalid
- Free tier: unlimited features, ≤200 members
- `LicenseService::integrityOk()` is currently a hardcoded `return true;` — no actual self-integrity check runs in any environment

### Key decisions

- **Login throttling is per-request RateLimiter, not an account-lockout table.** `LoginController.php:35-59` keys on `identifier|ip` with a 10-minute decay; `failed_login_attempts` (`LoginController.php:61-65`) is written for the `/admin/logins` audit view only, read by `LoginHistoryController.php:46`, and never consulted to decide whether a login should be blocked. Why: resetting the throttle on the *pair* rather than a durable per-account flag avoids permanently locking a member out from a shared club IP after a few mistyped passwords.
- **Username login requires an exact single match, case-insensitive.** `DivingClubUserProvider.php:48-65` runs a `limit(2)` query and refuses to authenticate (`$matches->count() === 1 ? … : null`) the moment two rows match. Why: the legacy import could leave case-variant duplicate usernames/emails; failing closed beats guessing which row is "the real" account.
- **`+`-tag email addresses are treated as distinct identifiers, never normalized away.** `DivingClubUserProvider.php:36-41,45-47` validates the literal string with `FILTER_VALIDATE_EMAIL` and matches it verbatim. Why: stripping `+tag` would let `user+anything@domain` collide with `user@domain`, silently granting access to a different verified identity.
- **`CheckLicense` only gates new registrations, not day-to-day use.** `app/Http/Middleware/CheckLicense.php:28-31` and its route placement (`routes/web.php:113`) apply solely to `POST /register`. Why: an installation that outgrows the free tier must not lock out its existing members mid-season — only growth is blocked until a license is bought.
- **Role data lives in two unrelated tables.** `App\Models\Role` reads the renamed `legacy_roles` table (pre-Spatie `role_id` FK, kept for historical reference — `app/Models/Role.php:21`), while live authorization uses Spatie's own `roles`/`model_has_roles` tables populated by `database/migrations/2026_03_31_102903_migrate_roles_to_spatie_permissions.php`. Why: the migration preserved the old per-user `role_id` lookup for audit/rollback instead of deleting it outright.

### Test coverage

- `tests/Feature/LoginWithUsernameTest.php` — identifier resolution: primary email, verified vs. unverified secondary email, legacy username (case/space handling), `+`-tag addressing, ambiguous case-variant duplicates, passwordless accounts, malformed identifiers, and that failed attempts are logged for admin visibility.
- `tests/Feature/LoginHistoryTest.php` — `/admin/logins` audit page: login record creation, impersonation exclusion, activity-trail/path search, failed-attempt and password-reset-request visibility, access restricted to `bureau_master`.
- `tests/Feature/ImpersonationTest.php` — start/stop impersonation, original-user restoration, non-admins blocked from impersonating.
- `tests/Feature/SocialAuthCreateNewTest.php` — OAuth "I'm new" account-creation path pending bureau approval.
- `tests/Feature/Admin/TechnicalDirRoleTest.php` — the delegated `technical_dir` role reaches only its permitted areas and is blocked elsewhere; `bureau_master` retains full access.
- `tests/Unit/LicenseServiceTest.php` — license signature verification (malformed/tampered/invalid payloads), free-tier limit decoding, integrity-check stub.
- `tests/Feature/LicenseServiceMemberCountTest.php` — `memberCount()` excludes former/unclassified members from the license cap.
