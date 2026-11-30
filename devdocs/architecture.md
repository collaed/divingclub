## architecture.md — DivingClub-Manager

## Stack

- PHP 8.3, Laravel 12, Eloquent ORM
- Blade templates (server-rendered), Bootstrap 5, SCSS (14 partials)
- Vanilla JS (event delegation, no framework), Vite bundler
- MySQL 8 (local dev), PostgreSQL 16 (CI), PostgreSQL 14 (staging)
- PHPUnit 11 (188+ test files)

## Numbers

| Metric | Count |
|--------|-------|
| Eloquent models | 81 |
| Controllers | 80 (40 admin, 32 member, 4 auth, 2 API, 1 health, 1 base) |
| Services | 48 |
| Form Requests | 48 |
| Blade views | 229 |
| Routes | ~438 (web 219, admin 212, api 7) |
| Migrations | 155 |
| Middleware | 8 |
| Jobs | 20 |
| Commands | 19 |
| Locales | 15 |
| Factories | 16 |
| Feature tests | 158 |
| Unit tests | 30 |
| E2E tests (pytest) | 8 |

## Directory Layout

```
app/
├── Console/Commands/       # 19 artisan commands (sync, import, scan, inbound mail)
├── Helpers/                # HtmlSanitizer, IconHelper, LocaleHelper
├── Http/
│   ├── Controllers/
│   │   ├── Admin/          # 40 bureau-only controllers
│   │   ├── Auth/           # Login, Register, SocialAuth, PasswordReset
│   │   ├── Api/            # FederationApiController + 1 more
│   │   └── *.php           # 32 member-facing controllers
│   ├── Middleware/         # 8 middleware (CheckRole, SetLocale, CheckLicense, TrackActivity...)
│   └── Requests/           # 48 form request validation classes
├── Jobs/                   # 20 queued/scheduled jobs
├── Models/                 # 81 Eloquent models
├── Providers/              # Service providers (Theme, App, Route)
├── Services/               # 48 business logic services
├── Traits/                 # Auditable trait
bootstrap/
├── app.php                 # Middleware registration, routing config
├── providers.php           # Service provider list
config/                     # Laravel + custom config (club, mail_signatures)
database/
├── factories/              # 16 model factories (User, Event, Equipment, Article, etc.)
├── migrations/             # 155 migration files
├── seeders/                # Database, Sample, Certification, Equipment seeders
lang/                       # 15 locale JSON files (en, fr, de, lb, pt, it, nl, es, pl, hu, ro, el, et, sk, fi)
resources/
├── js/                     # app.js, table-utils.js, chart modules
├── scss/                   # 14 partials: _base, _dark-mode, _header, _cards, _tabs, _footer, _bubbles, _tables, _components, _ux, _layouts, _planning, _responsive, _social
├── views/                  # 229 Blade templates
│   ├── admin/              # Bureau pages (members, events, settings, email, equipment...)
│   ├── auth/                # Login, register, verify, reset
│   ├── components/         # 23 reusable components (layout, sortable-th, filter-bar...)
│   ├── events/             # Event show, calendar, dive groups, fiche-securite-pdf
│   ├── trip-settlement/    # Member + treasurer settlement views
│   └── *.blade.php         # Profile, articles, classifieds, gallery, votes, documents
routes/
├── web.php                 # Member-facing HTTP routes (~219)
├── admin.php               # Admin routes (prefixed /admin, role-gated, ~212)
├── api.php                 # Federation partner API (~7)
├── console.php             # Scheduled tasks (15 scheduled entries)
tests/
├── Feature/                # 158 test files (HTTP integration)
├── Unit/                   # 30 test files (pure logic)
├── e2e/                    # 8 pytest files (full browser journeys)
```

## Request Lifecycle

```
Browser → Vite-hashed assets (CSS/JS)
       → HTTP request
       → Global middleware: TrustProxies, StagingBasicAuth, CSRF, Session, Cookies
       → Route-specific middleware: auth, verified.email, role:bureau_*
       → Controller (fetches data via Eloquent, calls Services)
       → Blade view (renders HTML with Bootstrap 5)
       → Response (with flash messages, redirects)
```

## Middleware Stack (web group)

1. `StagingBasicAuth` — HTTP basic auth for staging (skipped if no credentials configured)
2. `EncryptCookies` → `AddQueuedCookies` → `StartSession` → `ShareErrors` → `ValidateCsrfToken` → `SubstituteBindings` (Laravel defaults)
3. `SetLocale` — detects and sets user's preferred language
4. `EnsureInstalled` — redirects to /install if DB empty (skipped in tests)
5. `TrackActivity` — keeps `users.last_seen_at` fresh and, when `tracking.page_visits` is enabled, logs authenticated page views to `page_visits` (runs in `terminate()`, adds no latency)

## Key Architectural Decisions

- **No SPA** — server-rendered Blade, vanilla JS for interactivity
- **No Livewire/Alpine** — event delegation + `data-*` attributes sufficient at this scale
- **Bootstrap 5 + SCSS** — not Tailwind (project started with Bootstrap, consistent throughout)
- **Services for business logic** — larger operations extracted to services (48 total); EventRegistrationService handles the full registration flow
- **Form Request classes** — 48 Form Request classes cover all major controllers; some legacy inline validation remains in smaller controllers (migration ongoing)
- **Multi-DB** — code must work on MySQL and PostgreSQL (Schema facade, no raw SQL)
- **Eager loading in controllers** — never lazy-load in views (prevent N+1)
- **3 site layouts** — Default (playful), Professional (corporate), Minimal (SaaS) — switchable from admin
- **Deptrac layer enforcement** — Controllers → Services → Models; Jobs → Services → Models; currently 3 violations (`vendor/bin/deptrac analyse`), all Services depending directly on Jobs
- **strict_types everywhere** — all 320 files in app/ have `declare(strict_types=1)`
