#!/usr/bin/env bash
# One More Rep STAGING container entrypoint (Render free web service).
# Order: refuse unsafe config -> migrate only if RUN_MIGRATIONS=true (opt-in) -> cache config -> queue worker +
# scheduler in the background -> Apache in the foreground. Prints no secret values.
set -euo pipefail
cd /var/www/html

fail() { echo "render-start: $*" >&2; exit 1; }

# Guard rails: never boot a debug build, never boot against a local/dev database, never with Live Paymob.
[ "${OMR_DEPLOY_TARGET:-}" = "staging" ] || fail "OMR_DEPLOY_TARGET must be 'staging'"
[ "${APP_DEBUG:-false}" = "false" ] || fail "APP_DEBUG must be false"
[ "${APP_ENV:-}" = "production" ] || fail "APP_ENV must be production (production code paths: HSTS, guards)"
[ -n "${APP_KEY:-}" ] || fail "APP_KEY is not set"
# APP_KEY comes from Render's generateValue (a bare base64-encoded 256-bit value that nobody sees). Laravel expects
# "base64:<32 bytes>": add the prefix when the bare value decodes to exactly 32 bytes; refuse anything else.
if [ "${APP_KEY#base64:}" = "${APP_KEY}" ]; then
  [ "$(printf '%s' "${APP_KEY}" | base64 -d 2>/dev/null | wc -c)" -eq 32 ] || fail "APP_KEY must be base64:<32 bytes> or a bare base64 256-bit value"
  export APP_KEY="base64:${APP_KEY}"
elif [ "$(printf '%s' "${APP_KEY#base64:}" | base64 -d 2>/dev/null | wc -c)" -ne 32 ]; then
  fail "APP_KEY base64 value must decode to 32 bytes"
fi
[ -n "${DB_URL:-}" ] || fail "DB_URL is not set"
# Public URL and host allow-list default to the service's own onrender.com address (Render sets RENDER_EXTERNAL_URL
# and RENDER_EXTERNAL_HOSTNAME), so nothing has to be typed in the dashboard. Explicit values (a custom domain) win.
export APP_URL="${APP_URL:-${RENDER_EXTERNAL_URL:-}}"
export TRUSTED_HOSTS="${TRUSTED_HOSTS:-${RENDER_EXTERNAL_HOSTNAME:-}}"
[ -n "${APP_URL}" ] || fail "APP_URL is not set and RENDER_EXTERNAL_URL is empty"
[ -n "${TRUSTED_HOSTS}" ] || fail "TRUSTED_HOSTS is not set and RENDER_EXTERNAL_HOSTNAME is empty"
case "${APP_URL}" in https://*) ;; *) fail "APP_URL must be https" ;; esac
printf '%s' "${TRUSTED_HOSTS}" | grep -Eq '^[a-z0-9.-]+(,[a-z0-9.-]+)*$' || fail "TRUSTED_HOSTS must be a comma-separated list of exact host names"
case "${DB_URL}" in
  *localhost*|*127.0.0.1*|*/one_more_rep|*/one_more_rep\?*) fail "DB_URL points at a local/dev database" ;;
esac
if [ -n "${PAYMOB_SECRET_KEY:-}" ]; then
  case "${PAYMOB_SECRET_KEY}" in egy_sk_test_*|sk_test_*) ;; *) fail "PAYMOB_SECRET_KEY is not a test-mode key" ;; esac
fi

# Apache listens on Render's $PORT.
sed -ri "s/^Listen .*/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT:-10000}>/" /etc/apache2/sites-available/000-default.conf

# Opt-in only: the staging DB is shared, so migrations never run on an ordinary boot, wake-up or auto-deploy.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php artisan migrate --force --no-interaction
  php artisan db:seed --class=Database\\Seeders\\RoleSeeder --force --no-interaction   # firstOrCreate: idempotent
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link >/dev/null 2>&1 || true
chown -R www-data:www-data storage bootstrap/cache
php artisan app:production-check || fail "production-check failed (see the [FAIL] lines above); not starting"

# Background workers inside the same container (Render free has no worker/cron services). They stop while
# the free service sleeps; see docs/qa/deployment-release/free-tier-limitations.md.
# Each loop restarts its process when it exits (queue:work stops itself after --max-time).
( while true; do su -s /bin/bash www-data -c "php artisan queue:work --sleep=3 --tries=3 --max-time=3600 --memory=128" || true; sleep 5; done ) &
( while true; do su -s /bin/bash www-data -c "php artisan schedule:work" || true; sleep 5; done ) &

exec apache2-foreground
