#!/usr/bin/env bash
# One More Rep STAGING container entrypoint (Render free web service).
# Order: refuse unsafe config -> migrate (additive, staging DB only) -> cache config -> queue worker +
# scheduler in the background -> Apache in the foreground. Prints no secret values.
set -euo pipefail
cd /var/www/html

fail() { echo "render-start: $*" >&2; exit 1; }

# Guard rails: never boot a debug build, never boot against a local/dev database, never with Live Paymob.
[ "${OMR_DEPLOY_TARGET:-}" = "staging" ] || fail "OMR_DEPLOY_TARGET must be 'staging'"
[ "${APP_DEBUG:-false}" = "false" ] || fail "APP_DEBUG must be false"
[ -n "${APP_KEY:-}" ] || fail "APP_KEY is not set"
[ -n "${DB_URL:-}" ] || fail "DB_URL is not set"
case "${DB_URL}" in
  *localhost*|*127.0.0.1*|*/one_more_rep|*/one_more_rep\?*) fail "DB_URL points at a local/dev database" ;;
esac
if [ -n "${PAYMOB_SECRET_KEY:-}" ]; then
  case "${PAYMOB_SECRET_KEY}" in egy_sk_test_*|sk_test_*) ;; *) fail "PAYMOB_SECRET_KEY is not a test-mode key" ;; esac
fi

# Apache listens on Render's $PORT.
sed -ri "s/^Listen .*/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT:-10000}>/" /etc/apache2/sites-available/000-default.conf

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
  php artisan migrate --force --no-interaction
  php artisan db:seed --class=Database\\Seeders\\RoleSeeder --force --no-interaction   # firstOrCreate: idempotent
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan storage:link >/dev/null 2>&1 || true
chown -R www-data:www-data storage bootstrap/cache
php artisan app:production-check || echo "render-start: production-check reported failures (see above); staging continues"

# Background workers inside the same container (Render free has no worker/cron services). They stop while
# the free service sleeps; see docs/qa/deployment-release/free-tier-limitations.md.
# Each loop restarts its process when it exits (queue:work stops itself after --max-time).
( while true; do su -s /bin/bash www-data -c "php artisan queue:work --sleep=3 --tries=3 --max-time=3600 --memory=128" || true; sleep 5; done ) &
( while true; do su -s /bin/bash www-data -c "php artisan schedule:work" || true; sleep 5; done ) &

exec apache2-foreground
