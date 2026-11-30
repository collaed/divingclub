## audit.md — Audit Logging

### Why this exists

Bureau roles have broad CRUD access over member, financial, and medical records, and can impersonate any member's session. Without a durable "who changed what, and acting as whom" trail, a disputed change or a GDPR erasure request is unverifiable after the fact. `AuditLog` rows are the club's record of accountability: automatic for ordinary model edits (`Auditable` trait), and manually written for actions that don't correspond to a model mutation at all — impersonation start, SSO account creation/linking, and GDPR erasure — because the trait only observes Eloquent `created`/`updated`/`deleted` events, not arbitrary controller actions.

## Overview

Automatic change tracking via the `Auditable` trait. Records who changed what, with old/new values as JSON. Tracks impersonation. Admin UI for browsing, filtering, exporting, and purging with configurable retention.

## Data Model

### `audit_logs` Table

| Column | Type | Purpose |
|--------|------|---------|
| `id` | bigint | PK |
| `user_id` | bigint | Who made the change |
| `impersonated_user_id` | bigint | Non-null if the row happened during an impersonation session (holds the target member's own id, not the admin's — see below) |
| `action` | varchar | `created`, `updated`, `deleted` (automatic); `gdpr_erasure`, `impersonate_start`, `sso_registration`, `sso_linked` (manual, see Key decisions) |
| `model_type` | varchar | Full class name (e.g. `App\Models\User`) |
| `model_id` | bigint | ID of the affected record |
| `old_values` | json | Previous field values (null for create) |
| `new_values` | json | New field values (null for delete) |
| `ip_address` | varchar(45) | Request IP |
| `user_agent` | text | Browser user-agent string |
| `created_at` | timestamp | When the change happened |

**Note**: `$timestamps = false` on the model — only `created_at` is set manually, no `updated_at`.

## Auditable Trait (`App\Traits\Auditable`)

Applied to models that need change tracking via `use Auditable;`.

### Boot Method

Listens to three Eloquent events on the model:

| Event | old_values | new_values |
|-------|-----------|------------|
| `created` | null | all attributes |
| `updated` | original values of changed fields only | changed fields only |
| `deleted` | all original attributes | null |

### Conditions
- Skips if `$auditingDisabled = true`
- Skips if no authenticated user (`auth()->check()`)
- Skips `updated` if no actual changes (`getChanges()` empty)

### Impersonation Tracking
If `session('impersonating')` is set, its value is stored in `impersonated_user_id`. That session value is the **target member's own id**, set in `MemberController::impersonate()` (`app/Http/Controllers/Admin/MemberController.php:251`) just before `auth()->login($user)` swaps the authenticated user — so while impersonating, `user_id` (via `auth()->id()`) and `impersonated_user_id` are the same value (the member), and the column's real purpose is to flag that a row happened under impersonation at all, not to record which admin did it. To find the admin, look at the one-off `impersonate_start` row written immediately before the swap (`MemberController.php:239`), whose `user_id` is still the admin's own id.

### Disabling Auditing
```php
// Temporarily disable for bulk operations
User::disableAuditing();
// ... bulk import ...
User::enableAuditing();

// Or with auto-restore
User::withoutAuditing(function () {
    // ... bulk operations ...
});
```

## Controller: `Admin\AuditLogController`

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /admin/audit-logs` | Filterable list (user, model, action, date range) |
| `show` | `GET /admin/audit-logs/{id}` | Detail view with full JSON diff |
| `purge` | `POST /admin/audit-logs/purge` | Delete entries older than N years |
| `updateRetention` | `POST /admin/audit-logs/retention` | Set retention policy (months) |
| `export` | `GET /admin/audit-logs/export` | CSV stream download |

### Filters
- By user (user_id)
- By model type (ILIKE search)
- By action (created/updated/deleted)
- By date range (from/to)
- Sortable columns: created_at, action, model_type

### Retention
- Configurable via `theme_settings` key `audit_retention_months` (default 24)
- `PurgeAuditLogs` job runs monthly, deletes entries older than retention period
- Manual purge available via admin UI (by years: 1–5)

### Export
Streamed CSV with chunked queries (500 per batch). Columns: Time, User, Action, Model, Model ID, IP, Old Values, New Values.

## Usage Pattern

Models that use the trait:
- `User`, `MemberDetail`, `Event`, `EventRegistration`
- `Document`, `GuardianLink`, `ParentalConsent`, `UserEmail`
- Any model where bureau needs an audit trail

## AuditLog::create Convention

When manually creating audit entries (e.g., GDPR erasure), always include `'created_at' => now()` since the model has `$timestamps = false`.

### Key decisions

- **`$timestamps = false` + manual `created_at`** (`app/Models/AuditLog.php:28`, set explicitly in every `AuditLog::create()` call, e.g. `app/Traits/Auditable.php:47`) — an audit row is an immutable, append-only fact; there's no "updated_at" to track because rows are never edited, so Eloquent's auto-timestamp machinery is turned off rather than left to populate a column nothing reads.
- **Manual `AuditLog::create()` calls outside the trait** for `impersonate_start` (`app/Http/Controllers/Admin/MemberController.php:239`), `gdpr_erasure` (`app/Http/Controllers/GdprController.php:116`), and `sso_registration`/`sso_linked` (`app/Http/Controllers/Auth/SocialAuthController.php:228,267`) — the `Auditable` trait only hooks Eloquent `created`/`updated`/`deleted` events, so actions that aren't themselves a model mutation (starting an impersonation session, an SSO account being created/linked) need an explicit log call naming the real action instead of a generic `created`/`updated`.
- **`audit_logs.user_id` has a `nullOnDelete` FK, added after the fact** (`database/migrations/2026_09_15_161024_make_audit_logs_user_id_nullable_on_delete.php`) — purging a GDPR-erased member (hard delete) was originally blocked by an implicit `RESTRICT` FK even though the column was nullable; the log entry (action, old/new values) is the record worth keeping, so the link to a now-gone user is nulled instead of blocking the purge.
- **Retention is admin-configurable via `theme_settings`, not a config constant** (`AuditLogController::updateRetention()` at `app/Http/Controllers/Admin/AuditLogController.php:68-74`, read by `PurgeAuditLogs::handle()` at `app/Jobs/PurgeAuditLogs.php:20`) — lets bureau_master change the retention window from the UI without a deploy.
- **`disableAuditing()` / `withoutAuditing()` escape hatch** (`app/Traits/Auditable.php:53-72`) — bulk imports/migrations (e.g. legacy data import) would otherwise write one audit row per field per record; the static flag lets bulk operations opt out, with `withoutAuditing()` guaranteeing re-enable via `finally` even if the callback throws.
- **Streamed, chunked CSV export** (`AuditLogController::export()`, `app/Http/Controllers/Admin/AuditLogController.php:93-111`, `chunk(500)`) — avoids loading the full `audit_logs` table into memory when a bureau member exports a large date range.

### Test coverage

There is no dedicated test file for the `Auditable` trait or `Admin\AuditLogController` (no audit-log index/filter/export/purge/retention test exists). The only coverage is incidental, in `tests/Feature/AdminMemberControllerTest.php::test_purging_a_member_with_audit_log_entries_does_not_violate_the_foreign_key` — it creates an `AuditLog` row referencing an erased member, hard-deletes the member via the admin trash "purge" action, and asserts the delete succeeds and the log row's `user_id` is nulled (the `nullOnDelete` FK behavior above). No test exercises the trait's `created`/`updated`/`deleted` hooks, impersonation tracking, retention update, or purge/export endpoints directly.
