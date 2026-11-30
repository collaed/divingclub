## documents.md — Document Library & Photo Gallery

### Why this exists

Club admin handles several unrelated kinds of paper that all arrive the same informal way — handed over, emailed, or uploaded ad hoc — and each used to need a human to sort it. Personal certificates (medical, licence, insurance) belong on one member's profile and must stay private; shared club files (rules, minutes, forms) should be browsable by role; event photos need GDPR consent before anyone sees them. The **Document Intake** pipeline (below) tackles a fourth, back-office-only case: scanned federation licence cards and bank statement exports that bureau used to upload to separate screens by hand — now dropped on one shared intake point that OCRs, classifies, and routes each file to whichever existing review pipeline (licence verification, bank reconciliation, FFESSM brevet import) actually handles it, leaving a human to fix only the ones it couldn't confidently classify. Each of these document kinds uses a different table/disk/visibility model because each solves a different access-control problem, not by accident.

## Overview

Two-tier file system: admin full management (LibraryController) and member-facing browsing with visibility filtering (DocumentBrowserController). Also includes event photo gallery with quality scoring.

Separately, each member has **personal documents** (medical certificates,
certification scans, insurance) — a different table, disk and controller from
the club library. See below.

## Personal Documents (`documents` table)

Per-member files: medical certificates, certification scans, insurance papers.
Not part of the club library and never browsable by other members.

| | |
|---|---|
| Table | `documents` — `user_id`, `category` (`certification` / `medical` / `insurance` / `other`), `cert_type`, `file_path`, `original_filename`, `mime_type`, `size_bytes`, `date_established`, `expiry_date`, `is_verified` / `verified_by` / `verified_at`, `is_current`, `superseded_by`, `is_compliant`, `compliance_notes`, `reminder_{30,15,7,0}_sent_at`. `SoftDeletes` + `Auditable`. |
| Disk | `Storage::disk('local')` — root `storage_path('app/private')` (→ `/mnt/data/<env>/pics/private/` on the servers). **Not** symlinked from `public/`; Caddy cannot reach it. |
| Path | `documents/{user_id}/{filename}` |
| Filename | `Str::slug("{last_name} {first_name} {cert_type ?? category} {date}").{ext}` — deterministic, but a second upload for the same person/type/date does **not** overwrite: a `-2`, `-3`, … suffix is appended when the name is already taken, so an earlier `Document` row never ends up pointing at the wrong file's content (`ProfileDocumentController.php:43-49`). |
| Legacy | `storage/app/private/medical/` holds imported certs with no `documents` row (per-member sub-dirs). |
| Upload | `POST /profile/document` — `auth` + `verified.email`; `mimetypes:application/pdf,image/jpeg,image/png`, `max:10240` KB. Bureau may upload for another member via `target_user_id`. |
| Download / view | `GET /profile/document/{document}` and `…/view` — 403 unless `$document->user_id === $viewer->id` **or** `$viewer->isBureau()`. |
| Verify | `POST /profile/document/{document}/verify` — bureau only. |
| `serve => true` route | `local` disk registers `GET /storage/{path}`, but for a private-visibility disk `ServeFile` demands a valid signed URL → unsigned = **404 (prod)** / 403 (staging). The app never generates one for docs. |
| GDPR erasure | `GdprController::confirmErasure()` deletes the physical file for every **DB-tracked** doc then soft-deletes the rows. Legacy `private/medical/` files without a row are **not** touched. |

Medical-specific flow (compliance evaluation, OCR, reminders, federation
export) is in `medical.md`.

## Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `library_files` | Club documents/files | id, filename, original_name, path, mime_type, size, folder, visibility, description, uploaded_by |
| `event_photos` | Event photo gallery | id, event_id, uploaded_by, path, file_hash, thumbnail_path, caption, quality_score, view_count, has_faces, approved, gdpr_consent |

## Visibility Levels (4)

| Level | Who can see |
|-------|-------------|
| `public` | Everyone (including guests) |
| `members` | Authenticated members |
| `instructors` | Instructors + bureau |
| `bureau` | Bureau roles only |

Enforced via `LibraryFile::visibleTo($user)` scope.

## Storage

- **Library files**: `Storage::disk('local')` in `library/` — NOT publicly accessible, served via download controller
- **Event photos**: `Storage::disk('public')` in `event-photos/{event_id}/`

## Controllers

### `Admin\LibraryController` (Bureau — full management)

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /admin/library` | Browse/search files by folder |
| `upload` | `POST /admin/library/upload` | Upload multiple files (max 50MB each) |
| `update` | `PUT /admin/library/{file}` | Change visibility, folder, description |
| `destroy` | `DELETE /admin/library/{file}` | Delete single file |
| `download` | `GET /admin/library/{file}/download` | Download file |
| `downloadZip` | `GET /admin/library/download-zip` | Download selected files as ZIP |
| `createFolder` | `POST /admin/library/folder` | Create folder (redirect) |
| `bulkDelete` | `POST /admin/library/bulk-delete` | AJAX bulk delete |
| `rename` | `POST /admin/library/{file}/rename` | Rename file |
| `move` | `POST /admin/library/{file}/move` | Move to another folder |
| `copy` | `POST /admin/library/{file}/copy` | Duplicate a file |
| `renameFolder` | `POST /admin/library/folder/rename` | Rename a virtual folder |
| `deleteFolder` | `DELETE /admin/library/folder` | Delete a virtual folder |

### `DocumentBrowserController` (Member-facing)

| Method | Route | Purpose |
|--------|-------|---------|
| `index` | `GET /documents` | Browse library with visibility filtering |
| `upload` | `POST /documents/upload` | Upload (instructors/bureau only) |
| `createFolder` | `POST /documents/folder` | Create folder with placeholder |
| `updateFile` | `PUT /documents/{file}` | Update visibility/folder |
| `destroy` | `DELETE /documents/{file}` | Delete file |
| `download` | `GET /documents/{file}/download` | Download with access check |
| `gallery` | `GET /gallery` | Photo gallery grouped by event |
| `galleryEvent` | `GET /gallery/{event}` | Single event photos |
| `galleryUpload` | `POST /gallery/{event}/upload` | Upload event photos (images, videos, or a `.zip` of either) |
| `thumb` | `GET /documents/{file}/thumb` | Library file thumbnail |

## Folder System

- Virtual folders stored as `library_files.folder` string (e.g. `/Training/PN1`)
- Sidebar shows folder tree built from distinct folder values
- Empty folders use a `.folder` placeholder file (`original_name = '.folder'`, `mime_type = 'inode/directory'`)
- Placeholder auto-deleted when real files are uploaded to the folder

## Incoming Folder

Files uploaded to a folder containing "incoming" in its name are auto-copied to `storage/app/incoming/` for processing by the `incoming:process` scheduled command (document matching, import processing).

## Document Intake (Licence Scans, Bank Statements, FFESSM Brevets)

The automated, OCR-driven counterpart to the manual flows above. A bureau back-office intake point — distinct from the personal `documents` table and the club library: these files aren't member-facing records to browse, they're source documents for two or three *other* pipelines (federation licence verification, bank reconciliation, FFESSM certification import) that each used to have their own upload screen. `Admin\DocumentIntakeController` is now the single drop point for all of them; it classifies what was dropped and routes it, and leaves each target pipeline's own review flow untouched.

| | |
|---|---|
| Table | `document_intakes` — `original_filename`, `file_path`, `detected_type` (`licence_scan` / `bank_statement` / `ffessm_brevet`), `detection_reason`, `federation_id`, `status` (`processing` / `routed` / `needs_review` / `failed`), `error`, `licence_scan_id`, `transactions_created`, `import_result` (JSON), `uploaded_by`. |
| Upload | `POST /admin/document-intake` (bureau). The generic drop zone sends no `intake_type` and lets `ClassifyDocumentIntake` guess; three dedicated zones (licence scan, bank statement, FFESSM brevet XLSX) declare their type up front and skip guessing, each with its own narrower `mimetypes` rule (`DocumentIntakeController.php:44-61`). |
| Classification | `DocumentClassifierService::classify()` tries keyword rules first — IBAN/"RELEVÉ DE COMPTE" wording ⇒ bank statement, a known federation acronym or "LICENCE" wording ⇒ licence scan — and only calls Cloudflare Workers AI (`llama-3.1-8b-instruct`) when neither ruleset is confident, since the two document types "don't actually look alike" and the AI call is the expensive path (`DocumentClassifierService.php:12-20`). |
| Non-PDF uploads | A non-PDF (photo) can only sensibly be a licence card, so it's flagged `needs_review` immediately rather than guessed — there's no text to classify without running OCR first (`ClassifyDocumentIntake.php:83-91`). |
| Routing | `licence_scan` → creates a `LicenceScan` row and dispatches `ProcessLicenceScan` (extract-and-match pipeline, unchanged). `bank_statement` → `BankReconciliationService::parseStatement()` (PDF text) or `parseXlsxStatement()` (the bank's XLSX export, no OCR) creates `BankTransaction` rows. `ffessm_brevet` → `FfessmBrevetImportService::import()` applies certification levels to matched members. |
| Manual review | `needs_review` when the type/federation couldn't be determined, a PDF had no extractable text, or an FFESSM import had unmatched names/levels. A bureau member picks the real type (and federation, if `licence_scan`) via `reclassify()`, which re-dispatches `ClassifyDocumentIntake` with the forced type and skips the guesser entirely (`DocumentIntakeController.php:83-95`). |
| Replaced | A standalone "FFESSM Brevets Import" page existed before this and was removed in favor of routing XLSX brevet exports through this one drop zone instead (noted in `DocumentIntakeFfessmBrevetTest.php:26-30`). |

## Document Dispatch (Tracked PDF Sends)

A one-off send of a single club-library PDF to a chosen set of members, with a unique per-recipient open-tracking link (e.g. bylaws, AGM minutes, or a form bureau needs confirmation was read). Separate from both personal documents and Document Intake above — it only sends an existing `library_files` PDF (`DocumentDispatchController.php:46`), never a personal document.

| | |
|---|---|
| Tables | `document_dispatches` (`library_file_id`, `created_by`, `subject`, `message`, `recipient_summary`); `document_dispatch_recipients` (`dispatch_id`, `user_id`, `email`, `token`, `sent_at`, `send_error`, `first_opened_at`, `opens_count`); `document_dispatch_opens` (one row per open: IP, user-agent, async geo-resolved by `ResolveDocOpenGeo`). |
| Send | `POST /admin/document-dispatch` creates one `DocumentDispatchRecipient` per selected member with its own random 40-char token, then dispatches `SendTrackedDocumentEmail` staggered 150ms apart per recipient (`DocumentDispatchController.php:99-114`) — fast enough for a real batch, slow enough to stay under the mail provider's per-second rate limit; the job swallows send failures into `send_error` with no retry, so a rate-limit rejection would otherwise be a silent, permanent miss for that recipient. |
| Addressing | Sent to every verified address the member has opted into club mail at (primary email + any `UserEmail` with `receive_mail = true`), as one message with one token — so an open counts against the member regardless of which mailbox they opened it from (`SendTrackedDocumentEmail.php:68-80`). |
| Open tracking | `GET /d/{token}` (`TrackedDocumentController::open`, throttled 30/min) needs no login — the token *is* the authorization. Records a `DocumentDispatchOpen`, increments `opens_count`/`first_opened_at`, then streams the PDF from the `local` disk. |
| Access | `admin.document-dispatch.*` routes are gated `role:bureau_master` only — tracking who-opened-what is treated as more sensitive than the rest of bureau-level admin (`routes/admin.php:307`, comment: "tracking data is sensitive"). |

## Photo Gallery

- Photos require `approved = true` and `gdpr_consent = true` to display
- `quality_score` (0–100) used for ordering (best photos first)
- `has_faces` flag for GDPR face detection awareness
- `file_hash` (`hash_file('xxh3', ...)`) for deduplication — but only on the `EventController` upload path (`EventController::processMediaFile`); `DocumentBrowserController::galleryUpload` (including its `.zip` extraction) never computes it, so files uploaded through that path aren't deduplicated
- Accepts images (jpg/jpeg/png/gif/webp/heic/heif) and video (mp4/mov/avi/webm), up to 100MB each; a `.zip` of either is extracted server-side and each image/video inside is imported individually (`DocumentBrowserController::galleryUpload`)
- Member view groups photos by event with cover image + count
- Paginated at 12 events per page

## Access Control

- `LibraryFile::canManage($user)` — returns true for bureau/instructors
- `LibraryFile::visibleTo($user)` — scope filtering by user's role level
- Download route verifies visibility before serving file

### Key decisions

- **Personal docs live on the private `local` disk (`storage/app/private`) with no signed URL ever generated**, not the `public` disk — `config/filesystems.php:33-39` sets `serve => true` on `local`, which only exposes `GET /storage/{path}` behind a required signature; since the app never calls `temporaryUrl()`/`signedRoute()` for a `Document`, the generic route 404s on every request and the only real path in is `ProfileDocumentController`'s own ownership check. Why: medical certs and insurance papers must never be guessable or world-reachable, even by URL.
- **Re-upload for the same person/type/date suffixes the filename (`-2`, `-3`, …) instead of overwriting** (`ProfileDocumentController.php:43-49`). Why: the slug is deterministic by design (easy to audit on disk), but overwriting would leave an *older* `Document` row's `file_path` silently pointing at whatever was uploaded next.
- **`DocumentClassifierService` only calls Cloudflare Workers AI when keyword rules disagree or find nothing** (`DocumentClassifierService.php:12-20`, `48-56`). Why: the two intake document types have distinctive, cheap-to-match vocabulary (IBAN/"RELEVÉ DE COMPTE" vs. a federation acronym/"LICENCE") almost all the time — the AI call is a fallback for the rare ambiguous case, not the default path.
- **A non-PDF intake upload is never run through the classifier at all** — it's immediately flagged `licence_scan` + `needs_review` (`ClassifyDocumentIntake.php:83-91`). Why: a bank statement is always exported as PDF, so a photographed image can only be a licence card; OCR-ing it just to confirm that would be wasted work, but the federation still needs a human pick.
- **`file_hash` dedup exists only on the `EventController` event-photo upload path, not on `DocumentBrowserController::galleryUpload`** (`EventController.php:429-431` vs. no `hash_file`/`xxh3` reference anywhere in `DocumentBrowserController.php`) — confirmed gap, not a design choice; photos (including everything extracted from a `.zip`) uploaded via the member-facing gallery page are never deduplicated.
- **Document Dispatch is gated `role:bureau_master`, one level tighter than the rest of bureau admin** (`routes/admin.php:307`). Why: per-recipient open tracking (IP, timestamp, geo) is more sensitive than the documents being sent, so access to *who opened what* is restricted beyond ordinary bureau roles.

### Test coverage

- `tests/Feature/DocumentUploadTest.php` — personal document upload/download (incl. the overwrite-avoidance suffix behavior), library thumbnail/visibility-badge rendering, folder-tree active-path state.
- `tests/Feature/ProfileMedicalDocumentDeleteTest.php` — bureau vs. member deletion rights on medical certs, blocking deletion of the current cert, and that force-deleting a superseded doc from trash also removes its file from disk.
- `tests/Feature/Admin/LibraryFolderTest.php` — virtual folder lifecycle: create/rename/delete, placeholder-row hide/auto-removal, recursive rename/delete of nested files, file copy, thumbnail fallback.
- `tests/Feature/EventPhotoUploadTest.php` — event photo/video upload, `.zip` extraction, `file_hash` duplicate-skip on the `EventController` path, GDPR-consent requirement, guest rejection.
- `tests/Feature/Admin/DocumentIntakeTest.php` — generic vs. dedicated intake zones, auto- and forced-classification routing to `LicenceScan`/`BankTransaction`, `needs_review` triggers (missing federation, unreadable PDF, missing file on disk), `reclassify()` validation and re-dispatch, XLSX bank-statement parsing.
- `tests/Feature/Admin/DocumentIntakeFfessmBrevetTest.php` — FFESSM brevet XLSX import routed through intake: clean import applies certification levels, unmatched member names land in `needs_review` with names recorded, bad header fails cleanly, non-XLSX upload rejected by validation.
- `tests/Feature/Admin/TrackedDocumentDispatchTest.php` — `bureau_master`-only access, per-recipient token creation, open-link recording + PDF serving, 404 on a bad token, recipient-group parity with the "Send Email" tool.
- `tests/Feature/SendTrackedDocumentEmailAddressesTest.php` — recipient address resolution (primary + verified `receive_mail` secondaries only), sending from the club contact address rather than the app default, admin-configured override precedence.
