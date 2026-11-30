## scheduled-tasks.md — Scheduled Tasks & Jobs

### Why this exists

The club runs on one unattended cron-driven host with no ops team watching it — medical-certificate reminders, weekly backups, vote open/close, and translation sync all have to fire on their own, and a missed one is a real business failure (a member's medical compliance lapses unnoticed, a week goes by with no backup, a vote never opens). Cron itself can go silent for reasons invisible from inside the app — a host migration, a crashed PHP-FPM, a deploy that leaves `artisan` unable to boot — so the app logging "it ran" from inside its own process isn't enough; something outside the app has to notice when nothing ran at all. Hence three independent layers: a per-task row in `schedule_heartbeats`, that table surfaced on the admin dashboard for a human to glance at, and every cron line also pinging an external Kuma push monitor that doesn't care what Laravel thinks happened.

## Overview

All scheduled tasks defined in `routes/console.php`. Laravel's scheduler runs via a per-deployment cron entry (`* * * * * php artisan schedule:run`). Each task records a heartbeat in `schedule_heartbeats` for monitoring — check that table (or the Kuma "PROD scheduler" push monitor) if a task looks stalled.

## Schedule

| Frequency | Time | Job/Command | Purpose |
|-----------|------|-------------|---------|
| Daily | 08:00 | `SendMedicalReminders` | Email members with expiring medical certificates (30/15/7/0 days) |
| Daily | 09:00 | `SendEquipmentReminders` | Email members with overdue equipment loans |
| Weekly | Sunday 03:00 | `WeeklyBackup` | Full backup (DB + files), prune to last 4 |
| Hourly | — | `ProcessTranslations` | Translate stale/missing article translations |
| Every minute | — | `AutoOpenCloseVotes` | Open votes at `opens_at`, close at `closes_at` |
| Every minute | — | `PollInboundMail` | Check inbound email for alias routing |
| Monthly | 1st 04:00 | `PurgeAuditLogs` | Retention cleanup of old audit log entries |
| Monthly | 1st 05:00 | `CleanupClassifieds` | Soft-delete expired classified ads (30-day expiry) |
| Every 10 min | — | `incoming:process` | Process incoming files (uploaded documents, imports) |
| Daily | 06:00 | `members:mark-honoraires-paid` | Mark honoraire members as paid once 1 October has passed |
| Every 3h | — | `compte-rendus:extract-actions` | Extract action items from the next unprocessed compte-rendu onto the kanban board (one document per run) |
| Daily | 04:30 | `tracking:prune` | Delete `page_visits` rows older than `tracking.retention_days` |
| Every 15 min | — | `horizon:snapshot` | Feeds the Horizon "Metrics" dashboard (job/queue throughput graphs) |
| Daily | 05:00 | `cloudflare:sync-usage` | Pull recent Workers AI neuron usage from Cloudflare for the dashboard history chart |
| Every 15 min | — | `events:evaluate-automation` | Evaluate automation rules for events whose registrations just closed or approaching an hours-before-event checkpoint |

`sync:old-events` and `legacy:sync` are **suspended** (not scheduled) — the old Joomla site moved to `np.clubcep.eu` and both sync directions (HTTP `/wrapp/*.php` and the bidirectional `LEGACY_DB_*` sync) are gone. Re-add either only if the legacy integration is deliberately revived. Their artisan commands still exist for manual/one-off use (see below).

## Heartbeat Monitoring

Three independent layers, deliberately not just one:

1. **`schedule_heartbeats` table** — one row per task, written by `ScheduleHeartbeat::beat()`/`fail()` (`app/Services/ScheduleHeartbeat.php:12` and `:24`, both an `upsert()` keyed on `task`).
2. **Admin dashboard** — `DashboardController::index()` calls `ScheduleHeartbeat::all()` (`app/Http/Controllers/Admin/DashboardController.php:93`) and `admin/dashboard/index.blade.php` renders each task against a hard-coded `$taskMeta` expected frequency, flagging a row "Overdue" once `last_run_at` is older than its `stale_hours` (e.g. `vote-auto` → 0.1h, `weekly-backup` → 170h; `resources/views/admin/dashboard/index.blade.php:302-314`). The suspended legacy syncs (`joomla-sync`, `legacy-sync-bidi`) are marked `suspended => true` in that same map so a heartbeat that will never update again renders "Suspended", not a permanent false "Overdue" (covered by `DashboardScheduledTasksTest`).
3. **External Kuma push monitor** — each cron line also does `&& curl …/api/push/<token>` (`docs/BACKUP.md:88`) independently of anything Laravel does. This is the layer that catches the case the other two can't: PHP itself crashed, or a bad deploy left `artisan` unable to boot, so no PHP code ever ran to write a heartbeat row at all.

### Table: `schedule_heartbeats`

| Column | Type | Purpose |
|--------|------|---------|
| `task` | varchar(255) | Unique task identifier |
| `last_run_at` | timestamp | When it last completed |
| `success` | bool | Whether the last run succeeded |
| `message` | text | Error message if failed |
| `duration_ms` | int unsigned | Execution time in milliseconds |

Most tasks call `ScheduleHeartbeat::beat('task-name')` in a `Schedule::job(...)->after(fn () => ...)` callback (`routes/console.php:15`, `:29`-`:54`).

**Pitfall — a bare `->after()` lies about failure.** `->after()` fires once the scheduled closure/job *returns*, regardless of what happened inside it — if the job catches its own exception (as `WeeklyBackup::handle()` does, `app/Jobs/WeeklyBackup.php:28`) or a command just returns a non-zero exit code, a chained `->after(fn () => ScheduleHeartbeat::beat(...))` still reports success on the dashboard and to Kuma. Two tasks are deliberately wired around this instead of using `->after()`:

- **`WeeklyBackup`** (`routes/console.php:16-22`) — `handle()` returns a `bool`; the `Schedule::call()` closure checks it and calls `ScheduleHeartbeat::beat('weekly-backup')` only on `true`, else `ScheduleHeartbeat::fail('weekly-backup', ...)`.
- **`compte-rendus:extract-actions`** (`routes/console.php:28`) has **no** `->after(beat)` at all — `ExtractComptesRendusActions::handle()` calls `ScheduleHeartbeat::beat('compte-rendus-extraction')` or `::fail('compte-rendus-extraction', ...)` itself at each real outcome (file unreadable → still a `beat`, since nothing is actually broken; AI call failed or the remote kanban push was refused → `fail`, see `app/Console/Commands/ExtractComptesRendusActions.php:46,55,64,74,82`).

### Heartbeat Names

`medical-reminders`, `weekly-backup`, `translations`, `vote-auto`, `inbound-mail`, `audit-purge`, `classifieds-cleanup`, `equipment-reminders`, `incoming-files`, `honoraires-paid`, `tracking-prune`, `cloudflare-usage`, `event-automation`, `compte-rendus-extraction`

`horizon:snapshot` has no heartbeat at all — it feeds the Horizon dashboard directly and isn't itself monitored.

## Job Classes

### `SendMedicalReminders`
- Finds members with medical certificates expiring in 30/15/7/0 days
- Checks `documents.reminder_*_sent_at` fields to avoid duplicate emails
- Sends email and updates the sent_at field
- Uses `MedicalComplianceService` for rule evaluation

### `WeeklyBackup`
- Calls `BackupService::create(includeFiles: true)`
- Calls `BackupService::prune((int) config('backup.retention', 4))`
- Offsite upload triggered automatically by BackupService
- `handle()` returns `bool`; the scheduler only beats on `true`, else calls `ScheduleHeartbeat::fail()` with the error — a failure inside the job (e.g. a caught exception) can't silently report success

### `ProcessTranslations`
- Queries articles with stale translations or missing locales
- Calls `ArticleTranslationService::translate()` for each
- Rate-limited by Google Translate API chunking (300ms between requests)

### `AutoOpenCloseVotes`
- Opens: `votes` where `status = 'draft'` and `opens_at <= now()`
- Closes: `votes` where `status = 'open'` and `closes_at <= now()`
- Generates vote tokens when opening (if not already generated)

### `CleanupClassifieds`
- Soft-deletes articles with `article_type = 'classified'` and `expires_at < now()`

### `PurgeAuditLogs`
- Deletes `audit_logs` older than configured retention period (default: 12 months)

### `SendEquipmentReminders`
- Finds `equipment_loans` where `expected_return_date < today` and `returned_at IS NULL`
- Sends reminder email if `reminder_sent_at` is null or older than 7 days

### `PollInboundMail`
- Checks configured mailbox for incoming emails
- Routes to correct handler based on alias (event participant lists, etc.)

## Artisan Commands (Operations & Legacy)

Commands run via `php artisan` directly or scheduled. Auto-registered from `app/Console/Commands/`.

### Photo Management

| Command | Purpose | Usage |
|---------|---------|-------|
| `photos:import {event_id} {directory}` | Import photos from directory into event (Google Takeout exports) | One-off, manual |
| `photos:scan --faces --quality --force` | Detect faces + rescore quality on existing event photos | Manual or batch |

### Document Processing

| Command | Purpose | Usage |
|---------|---------|-------|
| `incoming:process --dry-run` | Match files in `storage/app/incoming/` to members by name, move to profile documents | Every 10 min |

### Inbound Email

| Command | Purpose | Usage |
|---------|---------|-------|
| `mail:inbound --to={recipient} --from={sender}` | Postfix pipe for inbound email routing (aliases: bureau@, event-{id}@, members.s{id}@) | Continuous (Postfix pipe) |

### Legacy Migration & Sync

| Command | Purpose | Usage |
|---------|---------|-------|
| `import:legacy --dry-run --skip-*` | One-time migration from Joomla/Google Calendar (members, events, payments, licences) | Once during migration |
| `import:enrich-events --dry-run` | Post-import enrichment (colors, responsible, max_participants by type pattern) | Once after import |
| `sync:old-events --since= --until=` | Sync events from legacy Joomla system | Suspended — manual only |
| `legacy:sync --import-only --export-only --dry-run` | Bidirectional sync between legacy Joomla MySQL and new system | Suspended — manual only |

## Utility Controllers (minor endpoints)

| Controller | Route | Purpose |
|------------|-------|---------|
| `ContactMemberController` | `GET/POST /members/{user}/contact` | Send message to another member (privacy-safe — doesn't expose email) |
| `HealthController` | `GET /health` | JSON health check (DB connectivity, cache, disk, response time) |
| `AuditorController` | `GET /admin/auditor` | Financial overview dashboard (total due, paid, outstanding, matched transactions) |
| `MedicalExportController` | `GET /admin/medical-export` | CSV/ZIP export of medical data for federation submission |
| `ThumbnailController` | `GET /admin/thumbnails/{file}` | On-demand thumbnail generation for library files (cached) |
| `StagingMailController` | `GET /staging/mailbox` | Staging-only mailbox viewer for captured emails (404 in production) |

## Cron Setup

**One cron entry per deployment** — staging and production are separate app
directories on the same host, each needs its own:
```cron
# staging
* * * * * cd /opt/deploy/apps/divingclub      && /usr/bin/php8.3 artisan schedule:run >> /dev/null 2>&1
# production
* * * * * cd /opt/deploy/apps/divingclub-prod && /usr/bin/php8.3 artisan schedule:run >> /dev/null 2>&1
```
Use `php8.3` explicitly: the box's default `php` is 8.5 and is missing
`mbstring`/`bcmath`/`intl` (see `.kiro/steering/deployment.md`).

## Queue Worker

Queues run on **Redis via Laravel Horizon**, not the database driver
(`QUEUE_CONNECTION=redis`). Horizon is kept alive by supervisor — programs
`horizon` (staging) and `horizon-prod` (production), each running
`php artisan horizon` from its app directory. Restart after a deploy with
`supervisorctl restart horizon horizon-prod` (the nightly `auto-deploy.sh`
does this). To drain gracefully on new code: `php artisan horizon:terminate`.

> Staging and production currently share one Redis instance with no `REDIS_DB`
> separation, so a job dispatched by one environment's scheduler can be executed
> by the other's Horizon workers. Set a distinct `REDIS_DB` per environment.

### Key decisions

- **Three monitoring layers instead of one** (`schedule_heartbeats` table, admin dashboard, external Kuma push) — `app/Services/ScheduleHeartbeat.php:12-33`, `app/Http/Controllers/Admin/DashboardController.php:93`, `docs/BACKUP.md:88`. Why: a layer living entirely inside the Laravel app can't detect the app failing to boot at all; only a cron-line `curl` to an outside service can.
- **`WeeklyBackup` and `compte-rendus:extract-actions` self-report instead of using `->after(beat)`** — `app/Jobs/WeeklyBackup.php:19-33`, `app/Console/Commands/ExtractComptesRendusActions.php:46-82`. Why: both have failure modes a bare `->after()` can't see (a caught backup exception; an AI call or remote kanban push failing) — reporting success anyway would have hidden a real outage from both the dashboard and Kuma.
- **`compte-rendus:extract-actions` processes exactly one document per run, every 3 hours** — `app/Console/Commands/ExtractComptesRendusActions.php:17-20` (doc comment). Why: a human has to review each AI-generated kanban card for quality; dumping 185 historical compte-rendus onto the board in one run would be unreviewable.
- **Dashboard heartbeat staleness thresholds are hard-coded per task, not derived from the cron schedule** — `resources/views/admin/dashboard/index.blade.php:302-314`. Why: a task has to tolerate normal jitter (a slow queue, a long-running backup) without flagging "Overdue" on every run; the suspended legacy syncs get an explicit `suspended` flag for the same reason — their heartbeat will never update again, so any fixed threshold would eventually show a permanent false alarm.
- **Legacy Joomla sync commands (`sync:old-events`, `legacy:sync`) are left registered but unscheduled** rather than deleted — `routes/console.php:36-39` (comment only, no `Schedule::command()` call). Why: the integration might be deliberately revived; the commands still exist for manual/one-off use.

### Test coverage

- `tests/Feature/DashboardScheduledTasksTest.php` — the suspended legacy-sync heartbeats render as "Suspended" on the admin dashboard, not a false "Overdue".
- `tests/Feature/WeeklyBackupTest.php` — `WeeklyBackup::handle()` returns `true` when the underlying `backup:run` produces an archive, `false` when it silently doesn't — the condition `routes/console.php` gates `beat()`/`fail()` on.
- `tests/Feature/ExtractComptesRendusActionsTest.php` — command-level behavior: picks the newest unprocessed compte-rendu, skips non-CR filenames, marks unreadable/empty documents processed (not retried), leaves a document unprocessed on AI or remote-push failure (for the next 3-hourly run), and parses the document date from the filename with a fallback to the upload date.
- `tests/Feature/ComptesRendusActionExtractionServiceTest.php` — the extractor itself: `.docx`/`.doc`/missing-file text extraction, Cloudflare AI call (including the generous `max_tokens` budget and rejecting a truncated `finish_reason: length` reply), and `save()` writing local `kanban_cards` vs. POSTing to a remote `kanban.push_url` board.
