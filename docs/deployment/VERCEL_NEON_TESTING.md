# Testing deployment: Vercel (container runtime, fra1) + Neon (Frankfurt)

Status: 2026-12-03. This replaces the Render plan (`RENDER_NEON_TESTING.md` and `render.yaml` are kept for history).

- **Production URL (testing):** `https://one-more-rep-psi.vercel.app`
- **API base:** `https://one-more-rep-psi.vercel.app/api/v1`
- **Config:** `backend/vercel.json` defines one `app` service, `runtime: "container"`, entrypoint `Dockerfile`, region `fra1`, and rewrites every path to it.
- **Image:** the same FrankenPHP image as before (`backend/Dockerfile`, `docker/entrypoint.sh`, `docker/Caddyfile`).

## Platform facts that shape the setup

Vercel's container runtime and multi-service projects are **beta**. Re-check these limits on the Vercel docs before relying on them (sources at the end).

| Fact | Consequence for One More Rep |
|---|---|
| Containers scale to zero after about **5 min idle** in production (30 s in previews), get SIGTERM, and have a 30 s grace period. There is no keep-warm setting. | The first request after idle is a cold start: the image boots and the entrypoint runs `config:cache`, `route:cache`, `view:cache` and `event:cache`. The Flutter app already calls `/api/v1/health` early, with retries. |
| Instances are **stateless**. There is no persistent disk. | `UPLOADS_ENABLED=false`. Use `SESSION_DRIVER=database`, never `file`: a file session is lost on every new instance, while the database is shared by all of them. `app:production-check` also expects `database`, because account deletion revokes browser sessions only with that driver. Use `CACHE_STORE=file` only for throttles that may reset (see below). |
| Several instances can run at once. | Anything that runs at boot runs **once per instance**. `RUN_MIGRATIONS` must stay `false` (and see the lock proposal below). |
| Background processes in an HTTP container are frozen or killed when it scales to zero. Daemons (workers) are beta and production-only. | `RUN_SCHEDULER=false`, `RUN_QUEUE_WORKER=false`, `QUEUE_CONNECTION=sync`. Scheduled tasks don't run, as they didn't on Render (see `RENDER_NEON_TESTING.md` §5). |
| The default container port is **80**, unless a `PORT` environment variable is set in the project. | The image listens on `$PORT` (default 8080). **Set `PORT=8080` in the Vercel project environment** so Vercel and Caddy agree. |
| Default `maxDuration` is 300 s. | Long AI calls fit (the backend timeouts are lower). Imports must never run through HTTP; they run from your terminal only. |

## Neon

- Region: AWS Europe Central 1 (Frankfurt), the same as `fra1`.
- **Two hosts, two uses:**

| Use | Host | Why |
|---|---|---|
| The running app on Vercel (`DB_HOST`) | **pooled**, `ep-…-pooler.eu-central-1.aws.neon.tech` | Many short connections from scaled instances. |
| **Admin and CLI**: migrate, seed, `foods:*` / exercise imports with `--apply`, `tinker`, `psql` | **direct**, `ep-….eu-central-1.aws.neon.tech` (no `-pooler`) | The pooler runs PgBouncer in transaction mode. Long transactions and session state break there with `SQLSTATE[25P02]` (in failed transaction), and session-level advisory locks don't hold. |

- SSL is required: `DB_SSLMODE=require`.

## Vercel project environment (Production)

Set these in Vercel → Project → Settings → Environment Variables. Never put them in Git, in Flutter, or in screenshots.

| Key | Value |
|---|---|
| `APP_KEY` | output of `php artisan key:generate --show` (run locally in `backend/`) |
| `APP_ENV` | `staging` (test-only items are then warnings in `app:production-check`; `mock` payments are refused under `production`) |
| `APP_DEBUG` | `false` |
| `APP_URL` | `https://one-more-rep-psi.vercel.app` |
| `TRUSTED_HOSTS` | `one-more-rep-psi.vercel.app` |
| `TRUSTED_PROXIES` | `*` (Vercel's edge terminates TLS and overwrites `X-Forwarded-For`/`Host`; the container is reachable only through it). Use an explicit list instead if Vercel documents fixed proxy ranges for container services; I found none. **`app:production-check` reports this as a FAIL even in staging**: expected and accepted for testing only; verify with a spoofed `X-Forwarded-For` request that the per-IP throttles still see your real IP. |
| `PORT` | `8080` |
| `DB_CONNECTION` / `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `pgsql` / Neon **pooled** host / `5432` / `neondb` / … / … |
| `DB_SSLMODE` | `require` |
| `CACHE_STORE` | `file` (per instance; nothing polls Neon, so it can sleep) |
| `SESSION_DRIVER` / `SESSION_SECURE_COOKIE` | `database` (shared by every instance; only dashboard requests touch it, so Neon still sleeps when nobody uses the dashboards) / `true` |
| `QUEUE_CONNECTION` | `sync` |
| `RUN_MIGRATIONS` / `RUN_SCHEDULER` / `RUN_QUEUE_WORKER` | `false` / `false` / `false` |
| `AI_PLAN_QUEUE_CONNECTION` / `AI_PLAN_JOB_TIMEOUT` | `sync` / `90`. Vercel has no queue worker, so Spartan plan generation runs inside the `POST /ai/plan-requests` request (the response is already `succeeded`/`failed`, HTTP 200). Without `sync` the job would sit in `jobs` forever. The model deadline is `max(30, timeout - 30)` = 60 s; the function duration limit must stay above ~90 s. |
| `AI_PLAN_STALE_AFTER` (optional) | seconds after which a queued/running plan request is failed as `ai_timeout`. Default (unset/0) is `2 x AI_PLAN_JOB_TIMEOUT + 30 + 60` = 270 s; a set value never goes below `AI_PLAN_JOB_TIMEOUT + 60`. |
| `UPLOADS_ENABLED` | `false` |
| `PAYMENTS_GATEWAY` | `mock` (labelled TEST MODE; never in `production`) |
| `AI_PROVIDER` | `groq` for now (`GROQ_API_KEY`). Switch to `xai` with `AI_FALLBACK_PROVIDER=groq` once xAI credits exist. |
| `LOG_CHANNEL` | `stderr` (already the default in the image) |

### AI plan requests without a worker

- With `AI_PLAN_QUEUE_CONNECTION=sync` the job makes one attempt (no retry, never re-queued) and ends `succeeded`, or `failed` with its real `error_code` (`ai_timeout`, `ai_unavailable`, `ai_invalid_output`, ...).
- Stale handling: an open request older than the stale window (queued: from `created_at`, running: from `started_at`) is failed as `ai_timeout` by one atomic conditional update, owner-scoped, when its owner reads it (`GET /ai/plan-requests/{id}`) and before a new request's open-slot check. A request left behind by a killed container therefore never blocks or hangs the user.
- Cleanup (dry run by default, prints counts by status, safe on production):
  `php artisan ai:plan-requests:expire-stale` then `php artisan ai:plan-requests:expire-stale --apply --operator="<name>"` (writes an audit log row). The scheduler is off on Vercel, so run it by hand if needed.

### Email (Brevo SMTP relay)

Registration, "resend code" and "forgot password" send six-digit codes by email, synchronously inside the request (a deferred task would be lost when the container scales to zero). Until SMTP is configured the default `MAIL_MAILER=log` only writes the mail to the log, so users never receive a code. Brevo needs no domain of your own: verify one sender address in Brevo and use it as `MAIL_FROM_ADDRESS`.

| Key | Value |
|---|---|
| `MAIL_MAILER` | `smtp` |
| `MAIL_HOST` | `smtp-relay.brevo.com` |
| `MAIL_PORT` | `587` |
| `MAIL_USERNAME` | **secret**: the Brevo SMTP login (Brevo → SMTP & API) |
| `MAIL_PASSWORD` | **secret**: the Brevo SMTP key (not your account password) |
| `MAIL_FROM_ADDRESS` | the sender address verified in Brevo |
| `MAIL_FROM_NAME` | `One More Rep` |
| `MAIL_TIMEOUT` | optional, seconds, default `10` (a slow relay must not hang the request) |
| `LOG_LEVEL` | `info` (a failed send is logged as a warning with the exception class only, never the address or the code) |

The Brevo free plan allows **300 emails per day**: enough for testing, a hard ceiling for launch. A failed send never fails registration (still `201`); the user requests a new code (60 s cooldown, 5 codes per hour and 10 per day per purpose, 10 wrong codes per day per purpose, counted from the `auth_codes` table so it also works with `CACHE_STORE=file`).
> **What `CACHE_STORE=file` costs on Vercel** (acceptable for test data only; `app:production-check` warns):
> - **Rate limits are per instance.** Login, register, password and voucher throttles, and the voucher distinct-account markers (`DiscountVoucherService`), count separately on each instance and reset on scale-to-zero. This weakens the AGENTS.md voucher rate-limit rule.
> - **Food-photo/text parse then confirm can fail.** The parse result and the confirm lock live in the cache (`FoodParseConfirmService`). With several instances running, a confirm landing on a different instance returns 404, and the user simply parses again.
> - **At launch:** use a shared store, either Redis or `CACHE_STORE=database`. The database store keeps Neon awake.

## Running admin commands against Neon (only you, from your own terminal)

The assistant never runs these. Run them in PowerShell from `D:\FitnessApp\backend`.

1. Make Laravel read your shell variables and not a cached config:

```powershell
php artisan config:clear
```

2. Stop PowerShell from saving the next lines to its history file on disk. `Clear-History` is not enough: PSReadLine writes every line to `ConsoleHost_history.txt`, and a connection URL isn't caught by its "password" filter.

```powershell
Set-PSReadLineOption -HistorySaveStyle SaveNothing
```

   Then point this shell (only) at the **direct** Neon host. Real environment variables take precedence over `.env`, and `DB_URL` takes precedence over `DB_HOST`. Type the password at a prompt, so it never appears in a command line:

```powershell
$env:DB_CONNECTION = "pgsql"
```

```powershell
$p = Read-Host "Neon password" -AsSecureString; $env:DB_URL = "postgresql://<user>:" + [uri]::EscapeDataString([System.Net.NetworkCredential]::new('', $p).Password) + "@<ep-xxxx>.eu-central-1.aws.neon.tech:5432/neondb?sslmode=require"; Remove-Variable p
```

3. Check the target before you write anything (this only reads):

```powershell
php artisan db:show
```

   The host must **not** contain `-pooler`.

4. Run the approved command, for example:

```powershell
php artisan migrate --force
```

5. Clear the variables again so the next command doesn't hit Neon by accident:

```powershell
Remove-Item Env:DB_URL, Env:DB_CONNECTION
```

Close the window when you're done. `SaveNothing` applies only to this session, so new windows save history again as usual.

## Hosted QA trainee (sign in without email codes)

Use this while hosted email is broken. `qa:provision-hosted-trainee` creates ONE new trainee (`qa-trainee-<tag>@onemorerep.fit`) with a granted plan and a 4-meal nutrition plan. It never creates an admin, coach or subscription plan, and never touches an existing user. You need the email of an existing active super admin (`--granted-by`; the grant is audited under that admin) and the id of an existing ACTIVE trainee plan that includes nutrition (`--plan`). Run steps 1 and 2 of "Running admin commands against Neon" first (config:clear, history off, `DB_CONNECTION` and `DB_URL`).

1. Dry run (writes nothing; it prints the host, the database name and the tag it picked):

```powershell
php artisan qa:provision-hosted-trainee --granted-by=<admin-email> --plan=<plan-id> --tag=qa1
```

2. Apply. `--confirm-database` and `--confirm-host` must equal the database name and host printed by the dry run (for example `neondb` and `ep-xxxx.eu-central-1.aws.neon.tech`). The command also refuses `APP_ENV=production` and any host not ending in `.neon.tech` (config `dev.hosted_qa.allowed_host_suffixes`, env `QA_HOSTED_HOST_SUFFIXES`). The default allows every Neon project; to pin it to the test endpoint, set `$env:QA_HOSTED_HOST_SUFFIXES="<ep-xxxx>.eu-central-1.aws.neon.tech"` for the session. Revisit this if a production or staging database ever moves to Neon:

```powershell
php artisan qa:provision-hosted-trainee --granted-by=<admin-email> --plan=<plan-id> --tag=qa1 --apply --confirm-database=neondb --confirm-host=<ep-xxxx>.eu-central-1.aws.neon.tech
```

   The password is not printed. It is in `backend\storage\app\private\qa-hosted-trainee-qa1.json` (git-ignored, created once, never overwritten). Open that file locally and sign in at one-more-rep-psi.vercel.app with the email and password in it.

3. Clear the variables so the next command doesn't hit Neon by accident:

```powershell
Remove-Item Env:DB_URL, Env:DB_CONNECTION
```

4. After QA, delete the credentials file:

```powershell
Remove-Item .\storage\app\private\qa-hosted-trainee-qa1.json
```

5. To remove the account later, use the super admin dashboard: the user's page, then delete account (this de-identifies it and keeps the audit trail). Don't delete rows by hand in the database. If you also want the QA data gone, remove the nutrition plan from the trainee's own app first.

## First deploy checklist

1. Set the environment variables above and deploy (Vercel builds `backend/Dockerfile`).
2. Schema on an empty Neon database: run `php artisan migrate --force` from your terminal against the **direct** host (§ above), not via `RUN_MIGRATIONS`.
3. Roles and the first admin, from your terminal against the direct host: `php artisan db:seed --class=RoleSeeder --force`, then the super-admin command (`docs/operations/LOCAL_DEVELOPMENT.md`).
4. Catalog data: the exercise and food `--apply` commands in `docs/content/` (Phase 5/6 reports).
5. Check:
   - `GET /api/v1/health` returns `{"status":"ok",…}` without touching the database;
   - `/login` renders and the Arabic/English switch works;
   - there are no `APP_KEY` or SSL errors in Vercel → Deployments → Logs.

## Proposal (not implemented): advisory lock around boot-time migrations

**Problem.** If `RUN_MIGRATIONS=true` is ever set, every cold-started instance runs `migrate` at boot. Two instances starting together can race on the `migrations` table, which leads to duplicate-table errors or a half-applied migration. Laravel's `migrate --isolated` uses a cache lock, and with `CACHE_STORE=file` that lock isn't shared between instances.

**Proposed change (needs your approval; touches `docker/entrypoint.sh`, `config/database.php` and adds one artisan command). Revised after the security review:**

1. New command `php artisan app:migrate-locked` (`app/Console/Commands/MigrateLocked.php`). It:
   - refuses to run unless the connection driver is `pgsql` and the host doesn't contain `-pooler`;
   - uses a named connection `pgsql_migrations` defined in `config/database.php`, read through `config()`. `env()` returns null after `config:cache`, which the entrypoint runs first. Its URL comes from `DB_MIGRATION_URL`: the direct host, ideally a **separate migration role**, so the app's runtime role holds no DDL rights;
   - on that connection, sets `SET lock_timeout = '<n>s'` (kept below the platform's start timeout) and calls `SELECT pg_advisory_lock(<fixed 64-bit key>)`. The session-level lock lives as long as the connection;
   - once it has the lock, runs `migrate --force --no-interaction --database=pgsql_migrations` while the lock session stays open, then `pg_advisory_unlock` in a `finally` block. If the process dies, PostgreSQL drops the session and releases the lock;
   - on timeout or error, exits non-zero. The entrypoint's `set -eu` then aborts the boot instead of serving a half-migrated schema.
2. In `entrypoint.sh`, replace `php artisan migrate --force --no-interaction` with `php artisan app:migrate-locked`. `DB_MIGRATION_URL` is required when `RUN_MIGRATIONS=true`.
3. **Simpler alternative:** `php artisan migrate --isolated` with a shared `CACHE_STORE=database`. That is an atomic insert, and it also works through the pooler. It needs the database cache, which keeps Neon awake, so it suits the launch setup rather than this sleeping test database.
4. Tests: the guard refuses the pooler host and non-pgsql drivers (SQLite in-memory). The locking itself is covered by a `pgsql_testing` test that is skipped when no test PostgreSQL is configured.

**Recommendation:** keep `RUN_MIGRATIONS=false` on Vercel anyway, and migrate from your terminal against the direct host. The lock is a safety net for DigitalOcean or any multi-instance setup.

## Troubleshooting

| Symptom | Cause / fix |
|---|---|
| 502 or "no response" right after deploy | `PORT` not set: Vercel calls :80 and Caddy listens on :8080. Set `PORT=8080`. |
| First request takes several seconds | Cold start after 5 min idle. Normal; there is no keep-warm option. |
| Logged out of the dashboard at random | `SESSION_DRIVER=file` on stateless instances. Use `database`. |
| `SQLSTATE[25P02]` during migrate/seed/import | CLI used the `-pooler` host. Use the direct host. |
| Neon compute quota used up | Something polls the database: check `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `RUN_SCHEDULER=false`. |

## Sources (checked 2026-12-03)

- Vercel, "Running Docker on Vercel": https://vercel.com/kb/guide/docker
- Vercel, "Run a Docker monolith with workers on Vercel": https://vercel.com/kb/guide/docker-monolith-workers-vercel
- Vercel, "8 ways to use Docker containers on Vercel": https://vercel.com/i/7-ways-to-use-docker-containers-on-vercel
- Vercel, "Can you run Docker Compose on Vercel?" (services, `runtime: "container"`): https://vercel.com/i/can-you-run-docker-compose-on-vercel
- Vercel, "How to migrate from Google Cloud Run to Vercel" (no keep-warm setting): https://vercel.com/kb/guide/migrate-cloud-run-to-vercel
