#!/bin/bash
#
# Hardened STAGING-ONLY deploy for DivingClub-Manager.
#
# Canonical copy lives in the repo (deploy/deploy-staging.sh); the running
# copy is /opt/deploy/deploy-staging.sh on the Hetzner host. Keep them in
# sync.
#
# Deliberately a separate file from deploy/auto-deploy.sh (prod), not a
# shared function with a path parameter: APP_DIR below is a literal, this
# script takes no arguments, and there is nothing in it that could ever
# resolve to divingclub-prod — so it cannot deploy to production no matter
# how it's invoked.
#
# Same guarantees as the prod script:
#   * always runs under a PHP that can actually boot Laravel (php8.3, verified)
#   * wipes bootstrap/cache/*.php BEFORE package:discover, so a stale package
#     manifest can never block artisan from booting (see docs/DEPLOY.md)
#   * fails fast on any step; on failure OR a red post-deploy health check it
#     rolls the working tree + caches back to the previous commit
#   * only restarts Horizon (the staging supervisor program) after the app is
#     proven healthy
#
# Usage: ssh test.clubcep.eu /opt/deploy/deploy-staging.sh
# Not on a cron — staging deploy stays manual/on-demand (see docs/DEPLOY.md).
#
set -Eeuo pipefail

APP_USER=clubcep
APP_DIR=/opt/deploy/apps/divingclub
SUPERVISOR=horizon
HEALTH_URL="https://test.clubcep.eu/health"
LOG=/var/log/deploy-staging.log

log() { echo "$(date '+%F %T') [deploy-staging] $*" | tee -a "$LOG"; }

# Belt-and-braces: APP_DIR above is a literal, never user input, but refuse
# outright if this script is ever edited into pointing at prod.
case "$APP_DIR" in
    *divingclub-prod*) log "FATAL: APP_DIR looks like prod ($APP_DIR) — refusing to run"; exit 1 ;;
esac

# --- pick a PHP that can actually boot the framework -------------------------
# FPM runs php8.3; the CLI default (`php`) is currently 8.5 and works via the
# vendored symfony polyfills. Prefer 8.3 for parity, but only if it boots.
PHP=""
for cand in /usr/bin/php8.3 /usr/bin/php; do
    [ -x "$cand" ] || continue
    if "$cand" -r 'exit(PHP_VERSION_ID >= 80300 ? 0 : 1);' 2>/dev/null; then PHP="$cand"; break; fi
done
[ -n "$PHP" ] || { log "FATAL: no PHP >= 8.3 found"; exit 1; }
COMPOSER="$PHP /usr/local/bin/composer"

as_app() { sudo -u "$APP_USER" env -i HOME="/home/$APP_USER" PATH=/usr/local/bin:/usr/bin:/bin "$@"; }

cd "$APP_DIR"

# artisan must boot under the chosen PHP before we touch anything
as_app "$PHP" "$APP_DIR/artisan" --version >/dev/null 2>&1 \
    || { log "FATAL: $PHP cannot boot artisan in $APP_DIR — aborting"; exit 1; }
log "using $PHP ($($PHP -r 'echo PHP_VERSION;')) on $APP_DIR"

BEFORE=$(as_app git rev-parse HEAD)
as_app git fetch --quiet origin main
AFTER=$(as_app git rev-parse origin/main)

if [ "$BEFORE" = "$AFTER" ]; then
    log "no changes ($BEFORE)"
    exit 0
fi

log "deploying $BEFORE -> $AFTER"

rollback() {
    log "!!! ROLLBACK to $BEFORE"
    as_app git reset --hard "$BEFORE" || true
    as_app git clean -fd || true
    as_app $COMPOSER install --no-dev --no-interaction --quiet || true
    as_app rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
    as_app $PHP artisan package:discover --quiet || true
    as_app $PHP artisan optimize:clear --quiet || true
    chown -R "$APP_USER:$APP_USER" . || true
    chmod -R 755 . || true
    supervisorctl restart "$SUPERVISOR" >/dev/null 2>&1 || true
    log "rollback complete"
    exit 1
}
trap rollback ERR

as_app git reset --hard origin/main
as_app git clean -fd
as_app $COMPOSER install --no-dev --no-interaction --optimize-autoloader --quiet

# Generated files — never trust whatever is on disk; regenerate from vendor/.
as_app rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
as_app $PHP artisan package:discover --quiet
as_app $PHP artisan migrate --force --quiet
as_app $PHP artisan optimize:clear --quiet

# Fix file ownership (git pull may have created files owned by root)
chown -R "$APP_USER:$APP_USER" . || true
chmod -R 755 . || true

# --- health gate ---------------------------------------------------------
code=$(curl -s -o /dev/null -w '%{http_code}' -m 20 "$HEALTH_URL" || echo 000)
# 200 = healthy, 299 = the app's own "degraded" code (still serving)
if [ "$code" != "200" ] && [ "$code" != "299" ]; then
    log "health check FAILED (HTTP $code)"
    rollback
fi
trap - ERR

log "deployed OK (health HTTP $code) $(as_app git log --oneline -1)"
supervisorctl restart "$SUPERVISOR" >/dev/null 2>&1 || true
