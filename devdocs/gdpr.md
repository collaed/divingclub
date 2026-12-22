## gdpr.md — GDPR & Privacy Compliance

### Why this exists

The club processes special-category health data (medical certificates), minors' data, and emergency contact details for a multi-country membership — GDPR isn't optional, and the free/open-source nature of the product means any adopting club inherits the same legal exposure. Consent has to distinguish what's mandatory to be a member (`data_processing`) from what's genuinely optional (marketing, photo publication in newsletters/social posts), and erasure has to delete personal data while still leaving the club's accounting and event history intact — a member leaving doesn't retroactively make past payments or dive rosters disappear.

For a field-by-field inventory of what's collected across the whole schema,
its purpose, legal basis, and retention — see
[`gdpr-data-inventory.md`](gdpr-data-inventory.md). This file covers the
consent/export/erasure *mechanism*; that one covers *what data exists*.

## Overview

Three GDPR rights implemented: consent management, data portability (JSON export), and right to erasure (anonymization). Member-facing controller at `/privacy/*`.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `gdpr_consents` | Per-user consent records | user_id, consent_type, granted (bool), granted_at, revoked_at |

## Consent Types (3)

| Type | Purpose |
|------|---------|
| `data_processing` | Required for membership — processing personal data for club operations |
| `marketing` | Optional — receiving promotional emails, newsletters |
| `photo_publication` | Optional — publishing photos/videos containing the member |

## Controller: `GdprController`

| Method | Route | Purpose |
|--------|-------|---------|
| `consents` | `GET /privacy` | View current consent status |
| `updateConsent` | `POST /privacy/consent` | Toggle a consent type |
| `exportData` | `GET /privacy/export` | Download all personal data as JSON |
| `requestErasure` | `GET /privacy/erasure` | Confirmation page for erasure |
| `confirmErasure` | `POST /privacy/erasure` | Execute erasure (requires password) |

## Consent Update

Uses `updateOrCreate` on `(user_id, consent_type)`:
- `granted = true` → sets `granted_at = now()`, clears `revoked_at`
- `granted = false` → sets `revoked_at = now()`, clears `granted_at`

## Data Export (Article 20 — Portability)

Exports a JSON file containing all user data:

```json
{
  "user": {"id", "username", "primary_email", "created_at"},
  "detail": {full member_details record},
  "emails": [secondary emails],
  "licences": [federation memberships],
  "documents": [{"category", "original_filename", "date_established", "created_at"}],
  "consents": [gdpr_consents records],
  "event_registrations": [{"event", "event_date", "status", "registered_at"}],
  "payments": [{"type", "season_year", "amount_due", "amount_paid", "status", "communication"}],
  "exported_at": "ISO8601 timestamp"
}
```

Served as attachment download: `gdpr-export-{user_id}-{date}.json`

## Right to Erasure (Article 17)

### Preconditions
- User must confirm via checkbox (`confirm = accepted`)
- User must provide current password (`current_password` validation) — not required for a socialite-only account that never set one (`$user->password ? 'required|current_password' : 'nullable'`)

### Erasure Steps (in order)

1. **Delete all documents**: iterate the user's `documents` rows, delete each physical file from `Storage::disk('local')` (`storage/app/private/documents/{user_id}/…`), then `->delete()` the rows (soft delete — trashed rows remain for the audit trail, file is gone). **Corrected**: legacy certs in `storage/app/private/medical/` with **no `documents` row** *are* reached — `deleteLegacyMedicalFiles()` (`GdprController.php` — matches `LASTNAME_Firstname.<ext>` by fold-matching both name parts before the anonymization step overwrites them) hard-deletes them. A name-only match (no DB key) is why both first and last name must fold-match — a shared surname alone must never delete another member's certificate.
2. **Delete avatar**: remove from `Storage::disk('public')`
3. **Anonymize member_details**: set personal fields to `'ERASED'` or null:
   - `first_name` → "ERASED", `last_name` → "ERASED"
   - Nulled: birth_name, all phones, date_of_birth, place_of_birth, address fields, emergency contacts, avatar_path
4. **Anonymize user**: `primary_email` → `erased-{id}@erased.local`, `password` → null, `username` → null
5. **Delete secondary emails**: `user_emails` records removed
6. **Delete OAuth accounts**: `user_social_accounts` records removed
7. **Audit log**: create entry with `action = 'gdpr_erasure'`, records erased_at timestamp
8. **Soft-delete the user record**: `$user->delete()` (`User` uses `SoftDeletes`) — drops the account from the normal member list; recoverable only by `bureau_master` via a "Show erased" toggle
9. **Logout**: force session termination

### What is NOT deleted
- Event registrations (retained for club records, but person is now anonymous)
- Payment records (retained for accounting, person anonymized)
- Audit log entry (proof of erasure for compliance)
- The user record itself (soft-deleted, not hard-deleted — see step 8)
- Soft-deleted `documents` rows (metadata only — the files are gone)

## Model: `GdprConsent`

- Fillable: user_id, consent_type, granted, granted_at, revoked_at
- Casts: `granted` → boolean, `granted_at`/`revoked_at` → datetime
- Relationship: `user()` → BelongsTo User
- User relationship: `User::gdprConsents()` → HasMany GdprConsent

### Key decisions

- **Password confirmation for erasure is conditional on the account having one.** `GdprController::confirmErasure()` validates `'password' => $user->password ? 'required|current_password' : 'nullable'` — a socialite-only account has no password to confirm with, so the "I understand" checkbox (`confirm = accepted`) is its only confirmation. Why: requiring a password that doesn't exist would make erasure impossible for OAuth-only members.
- **The erased account is soft-deleted, not hard-deleted.** `$user->delete()` at the end of `confirmErasure()` relies on `User`'s `SoftDeletes`; recovery/permanent purge is a separate `bureau_master`-only "Show erased" toggle + force-delete action. Why: gives the club a recoverable undo window for an accidental or mistaken erasure request while still meeting the "member disappears from the normal list" requirement immediately.
- **Legacy medical files are matched by folded first+last name, not a foreign key, because none exists.** `deleteLegacyMedicalFiles()` reads the name *before* the anonymization block runs, then folds both name parts (`Str::ascii` + uppercase) and requires both to match. Why: these files predate the `documents` table and have no `user_id` to join on — a single-field match (surname only) risks deleting another member's certificate who shares it.
- **Financial and event history survive erasure; only the person's identity is scrubbed.** Payments and event registrations are explicitly listed as retained, with the user's own fields anonymized instead. Why: accounting records need to balance regardless of whether a member exercised their right to erasure — GDPR permits retaining what's necessary for legal/financial obligations.
- **Consent toggling is a single `updateOrCreate` keyed on `(user_id, consent_type)`**, not an append-only history table — flipping a consent overwrites `granted_at`/`revoked_at` on the same row rather than inserting a new record. Why: the schema (one row per type) only tracks current state, not a consent history/audit trail beyond the single `granted_at`/`revoked_at` pair.

### Test coverage

- `tests/Feature/GdprErasureTest.php` — only the password-requirement branching is covered: a socialite-only account can erase without a password, and a regular (password-holding) account still needs to supply one. No feature test currently exercises the full erasure pipeline (document deletion, legacy file matching, anonymization fields, audit log entry) or the consent/export endpoints directly.
- `tests/Feature/AdminMemberControllerTest.php` — covers the post-erasure admin side: erased members are hidden from the normal member list but visible via the `erased=1` view, and `bureau_master` can permanently purge an erased member (including one with audit-log entries, without violating the FK).
