# Installing DivingClub-Manager from scratch

Two ways to get a running instance: the **CLI quick start** (README.md,
fastest for local dev) or the **web install wizard** (`/install` — a guided
form for someone with shell access to the server but not necessarily to
Artisan). This doc covers the wizard, verified end to end against a real
fresh deployment (empty PostgreSQL database, no prior `.env`), including
every snag that surfaced along the way.

## Requirements

- PHP 8.3 with `pdo_pgsql` (or `pdo_mysql`), `mbstring`, `intl`, `gd`, `zip`, `bcmath`
- A database: **SQLite** (zero config), **MySQL 8+**, or **PostgreSQL 14+** — all three work through the wizard
- Composer dependencies installed (`composer install --no-dev --optimize-autoloader`) and assets built (`npm ci && npm run build`) *before* visiting the wizard — it migrates and seeds, but doesn't install packages
- `storage/`, `bootstrap/cache/`, and `.env` writable by whichever user PHP actually runs as (see [Container/Docker deployments](#containerdocker-deployments) below — this is the single most common thing that goes wrong)

## Walking through the wizard

Visit the app's URL with no `.env` or an empty database — `EnsureInstalled`
middleware redirects anything else straight to `/install`.

**1. Club name, database, languages, admin account** — one form, no
page reloads between steps.

![Install wizard form](01-wizard-form.png)

Pick a database driver. All three are real options now — PostgreSQL was
added alongside these fixes (previously only SQLite/MySQL were offered,
even though PostgreSQL is this project's own primary supported database
for CI/staging/prod).

![PostgreSQL connection fields](02-wizard-postgres.png)

Fill in the admin email/password at the bottom of the same form, then
submit. The wizard writes `.env`, runs `migrate --force` and `db:seed
--force`, and turns the *existing* placeholder admin row `db:seed` already
created (`admin@divingclub.eu` / `password`) into the account you just
specified — so that predictable default never survives as a live login.

**2. Done** — redirected straight into the app, already logged in as your
admin account, no separate confirmation step.

![Homepage right after install](03-home-after-install.png)

**3. Optional: demo data.** For a non-production instance, two seeders
populate a realistic-looking club:

```bash
php artisan db:seed --class=DemoDataSeeder     # ~15 bureau/instructor/member accounts
php artisan db:seed --class=SampleDataSeeder   # 20 more personas, equipment, events, articles
php artisan db:seed --class=DiveSiteSeeder     # generic dive sites across several countries
```

(`CepSeeder` / `CepEquipmentSeeder` / `CepDiveSiteSeeder` are **not** generic —
they're ClubCEP.eu's own real club data, per `DatabaseSeeder`'s own docblock.)

![Admin dashboard with demo data](04-admin-dashboard.png)

## What was actually broken (and is now fixed in `main`)

None of this had ever been exercised by CI — it only runs `php artisan
migrate`, never `db:seed`, and the whole test suite seeds roles/permissions
by hand (`SeedsRoles` trait) rather than through the real chain. Running an
actual fresh install surfaced eight separate bugs, each now fixed with
regression coverage (`tests/Feature/InstallWizardTest.php`,
`ThemeSettingTest.php`, `LicenseServiceMemberCountTest.php`, plus the
migration-level fixes):

- **`RoleSeeder` wrote to the wrong table.** This app's own role table was
  renamed `legacy_roles` to free up `roles` for spatie/laravel-permission's
  own (differently-shaped) table of that name — `RoleSeeder` was never
  updated to match, so `db:seed` failed outright on *any* database engine.
- **The wizard's own admin-account creation crashed.** `User::create()` used
  `name`/`email` keys that don't exist on this schema (it's
  `username`/`primary_email`), with no `role_id` either — guaranteed to
  fail on the very last step, after migrations and seeding had already
  succeeded.
- **No PostgreSQL option in the form**, despite it being the project's main
  supported engine.
- **Two migrations dropped an indexed column without dropping the index
  first** (`library_files.is_public`, `mail_alias_definitions.tag`) — fine
  on MySQL/Postgres, but SQLite rebuilds the whole table to drop a column
  and needs the index gone first. Broke a fresh install on SQLite, the
  wizard's own "zero config" default.
- **A migration used `GREATEST()`** to backfill `equipment.last_seen_at` —
  not portable to SQLite (MySQL/Postgres both have it). Rewritten in PHP.
- **Nothing could render, including the install wizard's own page.** Three
  request-global concerns (the license-watermark view composer, `SetLocale`
  middleware, the theme composer) query the database unconditionally on
  *every* request, and this project's own documented `.env.example`
  defaults (`SESSION_DRIVER=database`, `CACHE_STORE=database`) can never
  work before migrations exist. Fixed at the two leaf accessors
  (`LicenseService::memberCount()`, `ThemeSetting::get()`) plus a
  provider-registration-time override that runs session/cache/queue off
  safe drivers until `storage/installed.lock` exists *and* the `users`
  table doesn't exist yet (checking only the lock file's absence would
  have silently degraded every test run too — `php artisan test` boots the
  app once for the whole suite).
- **Spatie roles/permissions were never seeded or assigned.** This app has
  two separate role systems — its own `role_id`/`legacy_roles` column
  (identity/display) and spatie/laravel-permission's roles (actual `role:`/
  `can:` route authorization). The install chain only ever set the former,
  so a fresh install's own bureau_master admin got a 403 on every single
  `/admin/*` page. The permission matrix only existed as
  `setup_permissions.php`, a standalone script meant to be run by hand;
  replaced with `PermissionSeeder` (now in `DatabaseSeeder`'s own chain)
  plus `assignRole('bureau_master')` on the seeded admin.

## Container/Docker deployments

There's no Dockerfile in this repo (staging/prod run bare-metal PHP-FPM +
Caddy, see `docs/DEPLOY.md`), but if you containerize it yourself, the one
thing that will bite you: **whatever user your `composer install`/`COPY`
build step runs as is *not* the user PHP-FPM serves requests as** (typically
`root` vs `www-data`). Three places this matters, found running exactly
this scenario:

1. **`.env`** — not covered by a typical `chown -R www-data:www-data
   storage bootstrap/cache`. If it stays root-owned, `artisan key:generate`
   (the install wizard's last step) fails trying to read it back to rewrite
   `APP_KEY` — and that failure happens to bypass normal exception logging
   entirely, so it just looks like a silent, unexplained 500 with nothing
   in `storage/logs/laravel.log`.
2. **`vendor/ezyang/htmlpurifier/.../DefinitionCache/Serializer/`** — HTML
   Purifier (used by `App\Helpers\HtmlSanitizer`) wants to write its
   compiled definition cache there at runtime. Root-owned from the
   `composer install` build step, not writable by `www-data`.
3. **`storage/logs/laravel.log`** itself, if anything ever writes to it as
   root (e.g. running `artisan`/`tinker` directly inside the container
   without specifying a user) — the file, once created, won't necessarily
   stay writable by `www-data` afterward.

Simplest fix: `chown -R www-data:www-data /var/www` (whatever your app
user is) as the last step of the image build, after `composer install`/
`npm run build`, rather than chasing individual subdirectories.
