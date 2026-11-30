## medical.md — Medical Compliance System

### Why this exists

Each diving federation (FFESSM, LIFRAS, FLASSA, …) sets its own legally-driven medical-certificate validity rules — some by rolling months from the exam date, others by a fixed annual calendar cutoff — and a club with members holding licences in several federations can't apply just one. The system can't afford to hard-block registration on a medical technicality (a member a week past expiry still needs to see the warning and decide, not be locked out of club life), so compliance is enforced as a visible warning at registration time plus proactive reminders, backed by a reviewable upload/verification trail bureau can act on before a cert lapses.

## Overview

Diving requires valid medical certificates. Rules vary by federation, age, and certification level. The system enforces compliance at event registration time and sends automated expiry reminders.

## Data Model

- `medical_compliance_rules` — one row per federation/age-bracket/cert-type: `federation_id`, `age_bracket_low`, `age_bracket_high`, `cert_type` (gp/ent/cardio/ophthalmologist/other), `validity_months`. Normalized rows, not a JSON blob.
- `documents` — uploaded personal documents (see **File storage** below). A
  medical certificate is a row with `category = 'medical'`; the important
  columns are `file_path`, `original_filename`, `mime_type`, `size_bytes`,
  `date_established`, `expiry_date`, `is_verified` / `verified_by` /
  `verified_at`, `is_current`, `superseded_by`, `is_compliant`,
  `compliance_notes`, and `reminder_{30,15,7,0}_sent_at`. `SoftDeletes` +
  `Auditable`.
- `member_licences` — federation membership with expiry_date

## File storage

| | |
|---|---|
| Disk | `local` — root `storage_path('app/private')` (a symlink to `/mnt/data/<env>/pics/private/` on the servers). **Not** under `public/`, so not web-served. |
| Path | `documents/{user_id}/{filename}` |
| Filename | `Str::slug("{last_name} {first_name} {cert_type ?? category} {date}").{ext}` — e.g. `kraemer-roger-medical-2026-01-15.pdf`. `{date}` is the form's `date_established` or today; `{ext}` is the uploaded file's client extension (fallback `pdf`). Deterministic → re-uploading for the same person/type/date **overwrites the previous file** (a new `documents` row is still created). |
| Legacy certs | `storage/app/private/medical/` (→ `/mnt/data/<env>/pics/private/medical/`), imported files with no `documents` row, in per-member subdirectories. |
| Serving | Only via `ProfileDocumentController::download()` / `view()` — `auth` + `verified.email` + `abort` unless the viewer owns the doc or `isBureau()`. The framework `serve => true` route (`GET /storage/{path}`) requires a signed URL for this private disk and the app never mints one, so it returns 404 (prod) for these files. |
| At rest | Files are `clubcep:clubcep`, mode ~0664/0775, **not encrypted**. Health data (GDPR Art. 9) — see `gdpr.md`. |

## Federation Rules

Not a fixed per-federation table — `medical_compliance_rules` rows are matched by `federation_id` + the member's age against `age_bracket_low`/`age_bracket_high`, giving a `validity_months`. On top of that, `MedicalComplianceService::computeExpiry()` hardcodes two federation-specific calendar overrides instead of a straight issue-date-plus-months calculation:
- **LIFRAS**: expires Jan 31, two years out if issued Sep+, one year out otherwise (not a rolling 12 months).
- **FLASSA**: expires Dec 31, with a different year offset depending on whether the member is aged 18–45 and whether the cert was issued before/after September.
- **FFESSM** and everyone else: straight `issue_date + validity_months`.

There is no PADI waiver-only or CMAS passthrough special case in code — every active federation with matching rules is evaluated the same way (bracket + validity_months, plus the two overrides above).

## MedicalComplianceService

A member's compliance is evaluated **per federation independently, not against one "primary" federation** — `isCompliant()`/`getStatus()` just check the document's own `expiry_date`, which `evaluateCertificate()` already set to the **most generous (latest) expiry across every active federation with matching rules** for that member. A per-federation breakdown is stored in `compliance_notes` (`"FFESSM: 15/01/2027 | LIFRAS: 31/01/2028"`) so `getStatus()` can still flag federations where the cert has individually expired, even while the document overall is marked compliant by the most generous one.

### `isCompliant(User $user, ?Carbon $atDate): bool`

True if the member has a current medical document (`is_current = true`) with no `expiry_date` or an `expiry_date` in the future relative to `$atDate`.

### `getStatus(User $user, ?Carbon $atDate): array`

Returns `{status, badge, label, days, cert, warnings}` — `status` is one of `missing`/`expired`/`expiring`/`compliant`; `warnings` lists any federation whose own expiry (parsed back out of `compliance_notes`) has passed even though the document as a whole hasn't.

### `evaluateCertificate(Document $document): void`

Called when a medical cert is uploaded:
- Demotes any other `is_current` medical doc for the same user up front (`is_current = false`, `superseded_by` set) — a member has exactly one current cert at a time.
- Computes expiry per active federation independently (see above), stores the latest as the document's `expiry_date`, and the per-federation breakdown in `compliance_notes`.
- If no federation has matching rules, falls back to a flat 12 months from issue date with `is_compliant = null`.

## Event Registration Gate

In `EventRegistrationService::registerMember()` — non-compliance does **not** block registration, it only attaches a warning message; the registration still succeeds:
```php
if (in_array($event->event_type, ['pool', 'dive', 'training'])) {
    if (! $this->medicalService->isCompliant($target, $event->event_date)) {
        $warning = __('Warning: your medical certificate will not be valid on the event date. ...');
        // registration proceeds regardless
    }
}
```

Social, theory, and long_trip events do NOT require medical compliance.

Separately, there's a federation-**licence** gate (not medical) right below it: if the event has a `required_federation_id` and the member has no active licence for it, the registration is still created but held as status `pending_licence` instead of `confirmed`/`waiting`, until a bureau member reconciles it (`recheckLicence()`).

## Automated Reminders

`SendMedicalReminders` job (daily at 08:00):
- Queries members with medical certs expiring in 30, 15, 7, or 0 days
- **Corrected**: sends a push notification (`PushNotificationService::sendToUser()`, `app/Jobs/SendMedicalReminders.php:40-47`), not an email — plus a `Log::info()` line. There is no reminder email.
- Sets `reminder_{days}_sent_at` on the document (`SendMedicalReminders.php:49`) to prevent duplicate sends on the next run.

## Document Upload Flow

1. Member (or a bureau member, via `target_user_id`) POSTs a PDF/JPEG/PNG
   (`max:10240` KB, `category in certification,medical,insurance,other`) to
   `POST /profile/document`.
2. `ProfileDocumentController::upload()` — `storeAs('documents/{user_id}', …, 'local')`,
   creates the `Document` row with `is_current = true`.
3. For `category = 'medical'`: `MedicalComplianceService::evaluateCertificate()`
   sets `expiry_date` / `is_compliant` from the federation rule.
4. If no `date_established` was supplied: dispatch `OcrMedicalCert` (background
   OCR to detect the establishment date, then re-evaluate).
5. Plain-text (`Mail::raw`) notification with member name + cert type + date to
   `bureau_master` + `bureau_technical`.

### Bureau verification

Two overlapping routes exist:

- `POST /profile/document/{document}/verify` (`ProfileDocumentController::verify()`, bureau only) — generic verify for any document category; sets `is_verified`, `verified_by`, `verified_at`, optionally corrects `date_established` / `cert_type`, and re-runs `evaluateCertificate()` for `category = 'medical'`.
- `/admin/medical-review` (`MedicalReviewController`) — the dedicated medical worklist: every current medical document with neither `verified_at` nor `rejected_at` set, alongside the certificate it superseded for comparison. Two actions, each with an optional/required free-text or preset comment (`MedicalReviewComment` presets, managed from the same page) and an optional `date_established` correction (never cleared by a blank submit — `MedicalReviewController.php:58-60`):
  - **Validate** (`validateCert()`) — sets `is_verified`/`verified_by`/`verified_at`, re-runs `evaluateCertificate()`, dispatches `SendMedicalCertificateApprovedEmail`.
  - **Reject** (`reject()`) — requires a comment, sets `rejected_at`/`rejected_by`/`review_comment`, dispatches `SendMedicalCertificateRejectedEmail`. A rejected document is not re-evaluated for compliance.
- `Document::isPendingReview()` (`app/Models/Document.php:93-96`) checks `verified_at === null && !isRejected()`, deliberately **not** `is_verified` — some legacy/imported documents have `is_verified = true` with `verified_at` still null, which previously made them appear in the review queue yet 404 the moment validate/reject was attempted.

### Federation export — `Admin\MedicalExportController`

| Route | Output |
|-------|--------|
| `GET /admin/medical-export` (`exportList`) | CSV of members + `date_established` of their current medical doc, for federation submission (semicolon-separated, BOM, FR headers). Optional `?federation_id=`. |
| `GET /admin/medical-certificates` (`downloadCertificates`) | ZIP of the actual files: DB-tracked current medical docs **plus** legacy files from `private/medical/` that have no DB match. Entries named `"{LASTNAME} {Firstname} {member_id} {TYPE}.{ext}"`. |

## Known limitations

- Deterministic filenames overwrite silently (see **File storage**).

Two previously-listed limitations are now fixed and no longer apply: `evaluateCertificate()` demotes the previous current doc up front (see above), and `downloadCertificates()` guards with `is_file()` before adding to the zip, skipping legacy sub-directories instead of 500ing.

## OCR Processing

`OcrMedicalCert` job:
- Extracts text from PDF/image
- Attempts to parse establishment date from common medical cert formats
- Updates `documents.date_established` if found
- Re-evaluates compliance

## Bureau Worklist

Dashboard (`Admin\DashboardController`) shows:
- Members with expired medical certs
- Members with certs expiring within 30 days
- Members with no cert on file who are registered for upcoming dive events
- Unverified current certs (`DashboardController.php:70`) — separate from the `/admin/medical-review` worklist above; this is a dashboard count, not the review action itself.

### Key decisions

- **Compliance is evaluated per federation independently, and a member is compliant if *any* active federation's rule still covers them.** `MedicalComplianceService::evaluateCertificate()` stores the latest (most generous) expiry across federations as the document's own `expiry_date` (`MedicalComplianceService.php:73-81`), with a per-federation breakdown kept in `compliance_notes` for `getStatus()` to re-derive warnings. Why: a dual-licensed member shouldn't be told their single uploaded certificate is "expired" because the stricter of two federations' rules lapsed first — the warning (`getStatus()`) surfaces that nuance without blocking them outright.
- **LIFRAS and FLASSA get hardcoded calendar-cutoff overrides instead of rolling `validity_months`.** `computeExpiry()` (`MedicalComplianceService.php:90-110`) special-cases these two acronyms with fixed Jan 31 / Dec 31 expiry dates depending on issue month and (for FLASSA) age bracket. Why: these federations' real-world rules expire certificates on a fixed annual date, not N months after the exam — a straight `issue_date + months` calculation would silently misdate members near the cutoff.
- **Medical non-compliance is a warning, never a registration block.** `EventRegistrationService::registerMember()` (`app/Services/EventRegistrationService.php:91-96`, quoted above) still creates the registration when `isCompliant()` is false, attaching a warning string instead. Why: a cert expiring the week of an event is common and the club would rather have the member registered (and chased by bureau) than silently dropped from the roster.
- **Federation licence gaps, by contrast, do block confirmation** — held as `status = 'pending_licence'` (`EventRegistrationService.php:98-107`) until a bureau member reconciles it. Why: a missing licence is an administrative gap the club can resolve before the event, unlike a medical expiry that's the member's own problem to fix.
- **`evaluateCertificate()` demotes the prior current cert unconditionally, before checking whether any federation rule even matches.** `MedicalComplianceService.php:35-39` runs this `update()` ahead of the no-match fallback branch. Why: a member must have exactly one `is_current` medical document at all times regardless of whether the upload matched a federation rule, otherwise `isCompliant()`/`getStatus()` could see two "current" certs.
- **The review queue keys off `verified_at`, not `is_verified`.** See `Document::isPendingReview()` above (`Document.php:93-96`) — a deliberate fix for legacy-imported rows that had `is_verified = true` without ever going through the review flow.
- **Deterministic, overwriting filenames.** Uploaded files are named `{last_name}-{first_name}-{cert_type}-{date}.{ext}` (`ProfileDocumentController`, see **File storage**), so re-uploading the same person/type/date silently replaces the previous file on disk even though a new `documents` row is created. Known, documented limitation — not yet fixed.

### Test coverage

- `tests/Unit/MedicalComplianceServiceTest.php` — `isCompliant()`/`getStatus()` across missing/valid/expired/expiring certs, `evaluateCertificate()` setting expiry and superseding the previous cert (with and without matching federation rules), compliance checks at an arbitrary future date.
- `tests/Feature/MedicalCertificateUploadTest.php` — upload form defaults.
- `tests/Feature/ProfileMedicalDocumentDeleteTest.php` — only superseded (not current) certs are deletable, bureau-only, force-delete from trash removes the physical file.
- `tests/Feature/MedicalExportZipTest.php` — `downloadCertificates()` ZIP: legacy-subdirectory handling without 500ing, filename convention, exporting only the current (not superseded) doc, de-duplication between legacy files and DB-tracked documents, renaming an untracked legacy file to the standard convention.
- `tests/Feature/ProcessIncomingFilesMedicalTest.php` — an imported medical certificate becomes current and demotes the prior one.
- `tests/Feature/Admin/MedicalReviewTest.php` — the `/admin/medical-review` worklist: access control, pending-list filtering, validate with/without comment, date-established correction (including the blank-submit-doesn't-wipe-it case), reject requires a comment and emails the member, the legacy `is_verified=true`/no-`verified_at` edge case, predefined-comment management.
