# Local staging setup (Laravel on this PC + Neon + Mailtrap)

Replaces the Render plan for now, because Render asked for card verification (2026-11-22). The Render files (`render.yaml`, `backend/Dockerfile`,
`backend/docker/*`) are kept unchanged for a future host.

## How it is isolated from local development
| | Local development | Local staging |
|---|---|---|
| Env file | `backend/.env` | `backend/.env.staging` (git-ignored, created by the owner) |
| Selected by | default | process variable `APP_ENV=staging` (Laravel then loads `.env.staging` *instead of* `.env`) |
| Database | local `one_more_rep` | Neon staging (direct connection, TLS) |
| Port | 8000 | **8081, bound to 127.0.0.1 only** |
| Server | `php artisan serve` | `php -S` with Laravel's router (serves `public/` only) |
| Logs | `storage/logs/laravel.log` | `storage/logs/staging-*-<timestamp>.log` (stderr channel) |
| Public access | none | temporary Cloudflare quick tunnel to port 8081 only |

Never run `php artisan config:cache` in this checkout: a cached config would make dev and staging share one config.
The preflight refuses to start if `bootstrap/cache/config.php` exists.

## One-time owner steps (no secret ever goes into chat)
1. Copy `deploy/local-staging/env.staging.example` to `backend/.env.staging`, then open it in a text editor.
2. Fill in the following, then save:
   - `APP_KEY`: in your own terminal, run `cd D:\FitnessApp\backend; php artisan key:generate --show` and paste the output. It doesn't modify `.env`.
   - `DB_URL`: the Neon **direct** connection string (pooling off), ending with `?sslmode=require`.
   - `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`: from Mailtrap → Email Testing → your inbox → SMTP.
   - `ACTIVATION_CODE_PEPPER`: any long random string (for example, a second `key:generate --show` output).
3. Tell Claude Code "`.env.staging` is ready". The agent never opens that file.

## Agent steps after that (each one confirmed first)
1. **Preflight, read-only:** `cd backend; $env:APP_ENV='staging'; php ..\deploy\local-staging\preflight.php --db`.
   It prints only PASS/FAIL facts: staging env, debug off, Neon host (masked), direct (not pooler), TLS, database name,
   Mailtrap, no Paymob keys, AI off, trusted proxy, table count and number of migrations applied.
2. **Migrations (owner-approved, staging only, additive):** `php artisan migrate --pretend` first, then `php artisan migrate --force`, then
   `php artisan db:seed --class=Database\Seeders\RoleSeeder --force`, all with `APP_ENV=staging`. No fresh, reset, rollback or wipe.
3. **Super admin:** the owner runs `user:create-super-admin` interactively (the password is never shown to the agent):
   `cd D:\FitnessApp\backend; $env:APP_ENV='staging'; php artisan user:create-super-admin; Remove-Item Env:APP_ENV`
4. **Catalogs (owner-approved writes):** `php artisan exercises:import-catalog --apply` and
   `php artisan exercises:import-content --apply --operator=staging-bootstrap` (with `APP_ENV=staging`).
   Foods need a USDA Foundation Foods download (see deployment-setup.md §5).
5. **Start:** `deploy/local-staging/start-local-staging.ps1` (see cloudflare-tunnel-setup.md).

## Queue and scheduler
The start script runs `queue:work` (database queue) and `schedule:work` as hidden processes with the same staging environment.
They run only while the PC is on. Mail is sent synchronously, so it does not depend on the worker.

## Rollback
Additive migrations only. A bad state can be recovered with a Neon branch restore (free plan history window). `migrate:rollback` is never used.
