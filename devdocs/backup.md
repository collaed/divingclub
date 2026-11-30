## backup.md — Backup System

### Why this exists

The club's only copy of member medical certificates, financial/trip-settlement records, and certification data lives on one Hetzner host with no in-house IT ops team — there's no DBA on call if a migration goes wrong or the disk fails. `WeeklyBackup` + offsite SFTP exist so a single-host failure or a bad `migrate` doesn't mean permanent data loss, and the admin UI exists so a non-technical bureau member can pull a manual backup or inspect/download an old one without SSH access or asking a developer.

## Overview

Full application backups (database + storage files) with admin UI for create/inspect/download/delete. Uses spatie/laravel-backup under the hood. Weekly automated backup with 4-backup retention. Optional offsite SFTP upload.

## Architecture

- **Service**: `App\Services\BackupService` — wraps spatie backup command, manages archive lifecycle
- **Controller**: `Admin\BackupController` — admin UI for manual operations
- **Job**: `WeeklyBackup` — scheduled job for automated backups
- **Spatie output disk**: the `backup` filesystem disk — root is `BACKUP_DISK_PATH`
  (on the servers a separate data mount, `/mnt/data/<env>/backup`), falling back to
  `storage/app/backups` when unset. `spatie/laravel-backup` writes archives to
  `<disk root>/<config('backup.backup.name')>/backup-*.zip`.
- **App archive dir**: `storage/app/backups/` — `BackupService::create()` moves the
  latest spatie archive here (`moveFile()` tries `rename()` first, falling back to
  copy+delete since the `backup` disk can be a different filesystem/mount, where
  a cross-device `rename()` fails) and `list()` / `prune()` operate on this directory.

No dedicated database table — backups are filesystem-based (zip archives).

## `BackupService` Methods

| Method | Purpose |
|--------|---------|
| `create(bool $includeFiles = true, bool $includePrivate = true)` | Run spatie backup, move zip to backups dir, optionally upload offsite |
| `list()` | List all backup archives with size, date, and parsed manifest |
| `readManifest(string $path)` | Extract `manifest.json` from inside a zip/tar.gz |
| `listFiles(string $path)` | List files inside a backup's storage directories |
| `extractFile(string $backupPath, string $filePath)` | Extract a single file from archive |
| `delete(string $filename)` | Delete a backup file (path-traversal safe) |
| `prune(int $keep = 4)` | Remove old backups, keeping the N most recent |

## Manifest

Spatie's own archive carries no row/file counts, so without embedding this every
backup would render identically as "DB only" in the admin UI regardless of what
it actually captured. Each backup contains a `manifest.json` with:
```json
{
  "version": "1.0",
  "created_at": "2026-06-01T03:00:00+02:00",
  "driver": "pgsql",
  "database": "divingclub_prod",
  "tables": {"users": 85, "events": 342, ...},
  "total_rows": 12450,
  "includes_files": true,
  "storage_files": 1204,
  "storage_size": 524288000,
  "storage_size_human": "500 MB",
  "php_version": "8.3.12",
  "laravel_version": "12.x"
}
```

## Admin UI (`Admin\BackupController`)

| Action | Route | Purpose |
|--------|-------|---------|
| List | `GET /admin/backups` | Show all backups with size, date, manifest summary |
| Create | `POST /admin/backups` | Trigger manual full backup |
| Inspect | `GET /admin/backups/{filename}` | View manifest + file listing |
| Download | `GET /admin/backups/{filename}/download` | Download the zip file |
| Delete | `DELETE /admin/backups/{filename}` | Delete a backup |

## Scheduled Backup

**`WeeklyBackup` job** — scheduled via `Schedule::call()` in `routes/console.php`, Sunday at 03:00:
1. Calls `BackupService::create(includeFiles: true)`
2. Calls `BackupService::prune((int) config('backup.retention', 4))` — retains last N backups.
   **Correction**: `config/backup.php` defines no `retention` key, so `config('backup.retention', 4)`
   always falls through to the literal default `4` — the `BACKUP_RETENTION` env var documented in
   `.env.example` and surfaced in the admin guide/UI currently has **no effect** on the real value used.
3. `handle()` returns `bool` (catches `\Throwable` internally); `routes/console.php` wraps the call in an
   `if`/`else` and only invokes `ScheduleHeartbeat::beat('weekly-backup')` on `true`, else
   `ScheduleHeartbeat::fail('weekly-backup', ...)` — a bare unconditional `->after()` would mask a real
   backup failure as a success on the dashboard

## Offsite Upload (SFTP)

If `config('backup.offsite_host')` is set, each backup is automatically uploaded via SFTP after creation.

Configuration:
```env
BACKUP_OFFSITE_HOST=backup.example.com
BACKUP_OFFSITE_USER=dcms-backup
BACKUP_OFFSITE_KEY=/home/clubcep/.ssh/backup_key
BACKUP_OFFSITE_DIR=backups
```

Remote filename format: `dcms-bkp-{domain}-{date}.tar.gz`

## Database Support

Works with MySQL, PostgreSQL, and SQLite — database dump handled by spatie/laravel-backup which supports all three. The manifest captures which driver was used.

## Security

- `delete()` validates the file is within `$backupDir` (prevents path traversal) — the filename comes
  straight from a route parameter, so without the `realpath()`/`str_starts_with()` check a crafted
  name like `../../.env` could delete arbitrary files
- Download route requires bureau role
- No public access to backup files

### Key decisions

- **`moveFile()` tries `rename()`, falls back to copy+delete** (`app/Services/BackupService.php:138-149`)
  — the spatie `backup` disk root can be a different filesystem/mount than `storage/app/backups`
  (e.g. the `BACKUP_DISK_PATH` data mount on the servers), and a cross-device `rename()` fails with
  `EXDEV`; copy+delete always works, at the cost of a slower move for large archives.
- **`manifest.json` is embedded into the finished zip, not generated by spatie** (`BackupService.php:102-135`)
  — spatie/laravel-backup writes no content summary of its own, so the admin UI (file counts, row
  counts, "includes files" flag) would be blind without this extra step.
- **`delete()` guards against path traversal via `realpath()` prefix-matching** (`BackupService.php:302-310`)
  — `$filename` is attacker-controlled input from the route, and the admin UI is the only caller, so a
  defensive check is cheap insurance against a crafted filename escaping `$backupDir`.
- **`WeeklyBackup::handle()` catches `\Throwable` and returns `bool`; the scheduler gates the heartbeat on
  that return value** (`app/Jobs/WeeklyBackup.php:19-33`, `routes/console.php:16-22`) — chaining a bare
  `->after(fn () => ScheduleHeartbeat::beat(...))` fires even when the job's own try/catch swallowed a
  failure, so the dashboard needs the real outcome, not just "the callback ran."
- **Offsite upload is a no-op unless `BACKUP_OFFSITE_HOST` is set** (`BackupService.php:163-168`) —
  keeps local dev/staging backups working without SFTP credentials; failure to upload only logs a
  warning, it never fails the backup itself.
- **`BACKUP_RETENTION` is currently inert** — `config('backup.retention', 4)` (`WeeklyBackup.php:23`,
  `Admin\BackupController.php:32`) has no matching `retention` key in `config/backup.php`, so the
  literal default `4` is always used regardless of the env var; documented here as observed behavior,
  not a deliberate design choice.

### Test coverage

- `tests/Unit/BackupServiceTest.php` — `humanSize()` formatting (B/KB/MB/GB/zero) and that the
  constructor creates `storage/app/backups` if missing.
- `tests/Feature/BackupCreateTest.php` — `BackupService::create()` against a faked `backup` disk and a
  stubbed `backup:run` Artisan command: finds the archive on the real configured disk path (not a
  hardcoded guess), moves it out of the spatie folder (not a copy), surfaces the exit code + command
  output in the exception when `backup:run` fails or produces no archive, and recreates the backups
  directory on construction.
- `tests/Feature/BackupManifestTest.php` — `embedManifest()` against a hand-built zip: counts only real
  files (excludes `db-dumps/`, directory entries, and `manifest.json` itself), reports `includes_files`
  correctly for DB-only vs DB+files runs, and confirms the manifest is actually written back into the
  archive.
- `tests/Feature/WeeklyBackupTest.php` — `WeeklyBackup::handle()` returns `true` on a successful stubbed
  backup run and `false` when the underlying `backup:run` "succeeds" (exit 0) but writes no archive —
  the exact failure mode the heartbeat gating in `routes/console.php` depends on.
