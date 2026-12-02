#!/bin/sh
# One More Rep container entrypoint (Render and DigitalOcean).
# - Caches config/routes/views at START (environment variables only exist at runtime, never at build time).
# - Migrations run ONLY when RUN_MIGRATIONS=true (off by default: schema changes need explicit owner approval).
# - Optionally runs the scheduler and a database-queue worker in the same container (RUN_SCHEDULER / RUN_QUEUE_WORKER).
#   Render's free tier has no background worker service; on DigitalOcean use Supervisor + cron instead and leave
#   both off (docs/deployment/DIGITALOCEAN_LAUNCH.md).
set -eu

cd /app

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY is not set. Generate one locally with 'php artisan key:generate --show' and add it as an env var." >&2
    exit 1
fi

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
    echo "RUN_MIGRATIONS=true: applying pending migrations (additive only, never fresh/reset)."
    php artisan migrate --force --no-interaction
fi

if [ "${RUN_SCHEDULER:-false}" = "true" ]; then
    echo "Starting the scheduler in the background (schedule:work)."
    php artisan schedule:work >/dev/stderr 2>&1 &
fi

if [ "${RUN_QUEUE_WORKER:-false}" = "true" ]; then
    echo "Starting a queue worker in the background."
    # Restarted by the loop if it exits (max-time keeps memory bounded).
    (
        while true; do
            php artisan queue:work --sleep=3 --tries=3 --timeout=${QUEUE_WORKER_TIMEOUT:-120} --max-time=3600 --memory=128 || true
            sleep 2
        done
    ) >/dev/stderr 2>&1 &
fi

exec "$@"
