#!/usr/bin/env bash
# One More Rep STAGING deploy. Run on the staging host as the deploy user, from the repository root.
# Refuses to run unless APP_ENV=staging, so it can never be pointed at production by mistake.
set -euo pipefail
cd "$(dirname "$0")/../../backend"

env_value() { grep -E "^$1=" .env | head -1 | cut -d= -f2- ; }
[ -f .env ] || { echo "backend/.env missing (copy deploy/staging/staging.env.example and fill it)"; exit 1; }
[ "$(env_value APP_ENV)" = "staging" ] || { echo "Refusing: APP_ENV must be 'staging'"; exit 1; }
[ "$(env_value DB_DATABASE)" != "one_more_rep" ] || { echo "Refusing: staging must not use the dev/prod database name"; exit 1; }

php artisan down --retry=60 || true
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --pretend > storage/logs/migrate-pretend-$(date +%Y%m%d%H%M%S).log
echo "Review the pretend log, then type APPLY to run migrations on $(env_value DB_DATABASE):"
read -r answer
[ "$answer" = "APPLY" ] || { echo "Migrations skipped"; php artisan up; exit 1; }
../deploy/staging/backup.sh
php artisan migrate --force
php artisan storage:link || true
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
php artisan up
php artisan app:production-check
echo "Deploy finished. Run the smoke checks in docs/release/STAGING_RUNBOOK.md."
