## pwa-push.md — PWA & Push Notifications

### Why this exists

Members miss time-sensitive club communication — a new event, an overdue equipment loan, a medical certificate about to lapse, a vote window opening — when it's just another line in an email inbox they don't check daily. Installing the app as a PWA (home-screen icon, works offline for already-visited pages) and layering Web Push on top reaches a phone's lock screen directly, with no app-store submission and no SMS cost. The trigger set actually wired up (new event, new member for bureau, equipment overdue/long-loan, medical reminders, vote opened) targets exactly the notifications that are operationally time-sensitive and otherwise easy to miss — see "When Push Is Sent" below.

## Overview

The application is installable as a Progressive Web App with offline page support and push notifications via the Web Push protocol (VAPID). Uses `minishlink/web-push` library.

## PWA Components

| File | Purpose |
|------|---------|
| `public/manifest.json` | Web app manifest (name, icons, theme color, start_url) |
| `public/sw.js` | Service worker — caching, offline fallback page |
| `resources/views/offline.blade.php` (served at `GET /offline`, route `offline`) | Offline fallback page — **not** a static `public/offline.html` (that file doesn't exist); the service worker caches the rendered `/offline` route itself |
| `public/images/icon-192.png` | PWA icon (192×192) |
| `public/images/icon-512.png` | PWA icon (512×512) |

`resources/js/app.js` registers `/sw.js` on `window load` for every visitor (not just authenticated ones) — the service worker itself just needs the offline-fallback route cached.

## Push Notification Architecture

### Data Model

| Table | Purpose | Key Columns |
|-------|---------|-------------|
| `push_subscriptions` | Browser push endpoints | user_id, endpoint (unique, varchar 500), p256dh, auth |

### Configuration

```env
VAPID_PUBLIC_KEY=BL...    # maps to config('webpush.public_key')
VAPID_PRIVATE_KEY=...     # maps to config('webpush.private_key')
```

Keys generated once via: `vendor/bin/generate-vapid-keys` (or stored in config).

## `PushNotificationService`

| Method | Purpose |
|--------|---------|
| `sendToUser(User, title, body, ?url, ?icon)` | Push to one user |
| `sendToUsers(Collection, title, body, ?url, ?icon)` | Push to multiple users |
| `sendToRole(roleSlug, title, body, ?url)` | Push to all users with a role |
| `sendToBureau(title, body, ?url)` | Push to bureau_master + bureau_finance + bureau_technical |
| `sendToAll(title, body, ?url)` | Push to all users with active subscriptions |

### Payload Format
```json
{
  "title": "New Event",
  "body": "Pool training Wednesday 18:30",
  "url": "/events/42",
  "icon": "/images/icon-192.png"
}
```

### Stale Subscription Cleanup
After each `flush()` (`PushNotificationService::sendToUsers()`, `app/Services/PushNotificationService.php:74-83`), endpoints whose report says `isSubscriptionExpired()` (410 Gone from the browser vendor's push service — the user uninstalled, cleared data, or the subscription just expired) are deleted immediately — so a send cost is paid once per dead endpoint rather than on every future notification to that user.

## Subscription Flow

Subscription is requested automatically, not via an explicit "Enable notifications" button:

1. `resources/views/components/layout.blade.php:356-364` — on every authenticated page load (`@auth` block), the layout calls `window.initPushNotifications(vapidPublicKey, csrfToken)`.
2. `resources/js/app.js:15-43` (`initPushNotifications`) no-ops if the browser lacks `PushManager`/`serviceWorker` or no VAPID public key was passed; otherwise, if `pushManager.getSubscription()` shows no existing subscription, it calls `pushManager.subscribe()`, which triggers the browser's native permission prompt.
3. If granted, the browser creates a subscription (endpoint + `p256dh`/`auth` keys).
4. The script `fetch()`s it to `POST /push/subscribe` (`PushSubscriptionController::store`).
5. The controller `updateOrCreate`s by `endpoint` into `push_subscriptions`, attached to `auth()->id()`.

## Service Worker (`sw.js`)

- Caches the offline page and essential assets on install
- Intercepts fetch requests — serves cached version if network fails
- Listens for `push` events — displays notification with title, body, icon
- Handles `notificationclick` — navigates to the `url` in the payload

## When Push Is Sent

| Trigger | Call site | Fan-out |
|---|---|---|
| New event created, **except** routine `pool`/`theory` types | `EventController.php:190` (guarded by `if (! in_array($event->event_type, ['pool', 'theory']))`) | `sendToAll` |
| New member registers | `Auth/RegisterController.php:79` | `sendToBureau` |
| Medical certificate expiry reminder | `SendMedicalReminders.php:40` | `sendToUser` |
| Equipment loan overdue | `SendEquipmentReminders.php:35` | `sendToUser` |
| Equipment loaned out longer than `equipment_loan_max_days` | `SendEquipmentReminders.php:55` | `sendToBureau` |
| Vote **opens** (`draft` → `open`) | `AutoOpenCloseVotes.php:23` | `sendToAll` |

Routine weekly pool/theory sessions are deliberately excluded from the new-event push — they'd otherwise fire a notification every week for events members already expect, defeating the "time-sensitive" purpose.

Notes:
- Vote **closing** (`open` → `closed`, same job, a few lines below the opening loop) does **not** push — only opening does.
- There is no newsletter-published push — that trigger doesn't exist in code.
- `POST /push/unsubscribe` → `PushSubscriptionController::destroy` exists (`routes/web.php:165`) but nothing in the frontend currently calls it — subscriptions are only ever removed server-side via the stale-cleanup path above.

## Graceful Degradation

If VAPID keys are not configured (`VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY` empty — see `config/webpush.php`), the constructor never builds a `WebPush` client and `$webPush` stays null; `sendToUsers()` (`PushNotificationService.php:51-53`) returns immediately before touching the database or network. All `sendTo*` methods funnel through it, so every call site above (jobs, controllers) can call push unconditionally without checking config first — dev/staging environments without keys configured just get silent no-ops instead of exceptions on every event-create, registration, or reminder run.

### Key decisions

- **VAPID-unset is a silent no-op, not an error** (`PushNotificationService.php:17-36`, guarded again at `:51`) — every caller (6 call sites across 4 files) invokes `sendTo*` unconditionally; making push optional at the config level means none of those call sites need a feature-flag check.
- **Stale subscriptions are pruned inline on every send, not by a scheduled cleanup job** (`PushNotificationService.php:74-83`) — `web-push`'s `flush()` already returns a per-endpoint delivery report, so reacting to `isSubscriptionExpired()` there is free; there is no separate `push:prune` command.
- **Subscription happens automatically on page load, not behind an opt-in button** (`components/layout.blade.php:356-364`) — any `@auth` page triggers the browser's native permission prompt once (skipped if `getSubscription()` already resolves), rather than requiring members to find a settings toggle.
- **New-event push explicitly excludes `pool`/`theory` event types** (`EventController.php:189-196`) — these recur weekly and would turn push into noise; only non-routine events page everyone.
- **Vote push fires on open, not on close** (`AutoOpenCloseVotes.php:21-29`) — opening is the actionable moment (something to go do); closing has no action attached, so no push was wired for it.
- **Offline fallback caches a rendered Blade route (`/offline`), not a static HTML file** (`sw.js:1-9`, `routes/web.php:465`) — `public/offline.html` referenced in older notes does not exist; the service worker's `install` handler calls `cache.addAll([OFFLINE_URL])` against the app route itself, so the offline page stays in the normal layout/translation pipeline.
- **Service worker only intercepts `GET` + `navigate` fetches** (`sw.js:20-33`, with an inline comment citing a documented iOS Safari WebKit bug) — re-dispatching a POST's body/cookies through `fetch(event.request)` inside a service worker can silently drop both on iOS, so non-GET and non-navigation requests are left untouched and go straight to the network.

### Test coverage

No automated test coverage exists for this area. Confirmed via `grep -rln "PushNotificationService\|push_subscriptions\|VAPID\|WebPush\|PushSubscription" tests/` — no matches. `PushNotificationService`, `PushSubscriptionController`, the service worker, and the manifest are only exercised manually/in production; there is no `PushNotificationServiceTest`, no feature test for `/push/subscribe`, and no test asserting the new-event/registration/reminder/vote trigger sites actually call the service.
