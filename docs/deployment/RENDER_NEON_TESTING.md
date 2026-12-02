# Testing deployment: Render (free web service) + Neon (free PostgreSQL), both in Frankfurt

Owner decision 2026-12-02. This is a **test environment only** (no real users, no real payments). The launch plan is
`DIGITALOCEAN_LAUNCH.md`. Free-tier facts were checked on 2026-12-02 (links at the end) and can change without notice.

## What you get, and the limits that matter

| | Render free web service | Neon free plan |
|---|---|---|
| Region | Frankfurt | AWS Europe (Frankfurt), `aws-eu-central-1` |
| Sleep | Spins down after **15 min** without inbound traffic; waking takes **about a minute** | Compute scales to zero after **5 min** idle; wakes in under a second |
| Monthly quota | **750 instance hours** per workspace (one service awake 24/7 uses about 744) | **100 CU-hours** compute per project, **1 GB** storage, 5 GB egress |
| Disk | **Ephemeral**: wiped on every deploy, restart and spin-down | Persistent |
| Other | Render may restart free services at any time; no background workers, no cron jobs, no pre-deploy command | No overage billing on free: over 1 GB, writes fail |

Consequences, already built into `render.yaml` and the code:

1. **Uploads are off** (`UPLOADS_ENABLED=false`).
   - The exercise-image field and the AI knowledge-document upload are hidden in both dashboards.
   - Any upload request that reaches the API anyway is refused with a clear Arabic/English message, and nothing is saved.
   - Images already shipped with the project keep showing.
2. **Neon must be allowed to sleep.** Nothing touches the database on a timer:
   - file cache (`CACHE_STORE=file`): rate limits and the health probe never query Neon;
   - `QUEUE_CONNECTION=sync`, no queue worker;
   - no in-container scheduler.
   - With a database-backed cache, queue polling and the scheduler, Neon would never reach its 5-minute idle point and would need about 0.25 CU × 744 h ≈ 186 CU-hours a month, which is above the free 100.
3. **Keep-alive ping:** cron-job.org calls `GET /api/v1/health` every 10 minutes (less than Render's 15). The endpoint returns a fixed JSON body and **does not query the database**, so Render stays awake while Neon still sleeps.
4. **The Flutter app wakes the server early.** It calls `/api/v1/health` on launch and shows "Getting your account ready…" with automatic retries and a longer first timeout.
5. **Scheduled tasks don't run on Render free** (`RUN_SCHEDULER=false`):
   - `subscriptions:sync-status`, `schedule:mark-missed`, `activation-codes:sweep-expired` (hourly);
   - `payments:expire-checkouts`, `ai:sweep-plan-requests` (every 5 minutes);
   - `sanctum:prune-expired` (daily).
   - For a test environment this is acceptable. Access checks read the subscription dates live, and a pending mock checkout is also closed when the user retries. To run them once by hand, use the Render **Shell** tab: `php artisan schedule:run` (this is not a database-changing command you need to approve separately; it runs the normal app tasks).
   - If you want them automatically, set `RUN_SCHEDULER=true`. Expect Neon to wake every 5 minutes, which uses most of the free compute.

## Step 1 — Neon (database)

1. Create a free account at https://neon.com (GitHub or Google sign-in, **no card**).
2. **New project** → name `one-more-rep-test` → Postgres version 17 (or the default) → region **AWS Europe Central 1 (Frankfurt)**.
3. On the project dashboard, open **Connect**. Choose the **pooled connection** (the host contains `-pooler`) and copy:
   host (`ep-…-pooler.eu-central-1.aws.neon.tech`), database (`neondb`), user and password.
4. Keep these in your password manager. **Never** put them in Git, Flutter, screenshots or chat.
5. SSL is mandatory on Neon. The app connects with `DB_SSLMODE=require` (`config/database.php`).

## Step 2 — Render (API + dashboards)

1. Create a free account at https://render.com (GitHub sign-in recommended, **no card for the free plan**).
2. Push the repository to GitHub first (private repo). This needs your approval; nothing is pushed by the assistant.
3. Render dashboard → **New → Blueprint** → pick the repository. Render reads `render.yaml` at the repo root and proposes the
   `one-more-rep-api` web service (Docker, **free**, **Frankfurt**, root `backend/`).
4. Fill in the values marked `sync: false`:

| Key | Value |
|---|---|
| `APP_KEY` | run `php artisan key:generate --show` locally in `backend/` and paste the `base64:…` output |
| `APP_URL` | `https://one-more-rep-api.onrender.com` (your service URL; it is shown after creation, you can edit later) |
| `TRUSTED_HOSTS` | `one-more-rep-api.onrender.com` |
| `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | from Neon (pooled) |
| `XAI_API_KEY` | from https://console.x.ai (needs prepaid credits, see `AI_PROVIDER_EVALUATION.md`). Leave empty if you have no card yet. |
| `GROQ_API_KEY` | from https://console.groq.com (free plan, no card). Enable **Zero Data Retention** in Data Controls. |

   - If you have no xAI credits yet, set `AI_PROVIDER=groq` and leave `AI_FALLBACK_PROVIDER` empty. Switch back later; it is configuration only.
5. **Apply** → Render builds the Docker image (first build takes about 5–10 minutes).

## Step 3 — First deploy and the database schema

The container never changes the schema on its own (`RUN_MIGRATIONS=false`). For the **first** deploy on an empty Neon
database (requires your explicit approval, see the report's "Needs your approval"):

1. In Render → service → **Environment**, set `RUN_MIGRATIONS=true` and **Save, rebuild and deploy**.
2. Watch **Logs** for `RUN_MIGRATIONS=true: applying pending migrations` and the migration list; then set it back to `false`.
   - Migrations are additive (`migrate --force`). The container never runs `fresh`, `reset`, `refresh`, `rollback` or `wipe`.
3. Create the roles and your first super admin from the Render **Shell** (also needs your approval, because seeders and commands write data):
   - `php artisan db:seed --class=RoleSeeder --force`
   - then the project's super-admin command (`docs/operations/LOCAL_DEVELOPMENT.md`).
4. Optional catalog data, same approval:
   - exercise catalog import;
   - USDA foods import;
   - the Arab dishes dataset (`php artisan foods:import-arab-dishes`, dry run by default, `--apply` to write; see `FOOD_DATABASE.md`).

## Step 4 — Check it works

- `https://<service>.onrender.com/api/v1/health` → `{"status":"ok","service":"one-more-rep","api":"v1"}`
- `https://<service>.onrender.com/login` → dashboard login page (Arabic/English switch).
- In the service **Logs**, there must be no `APP_KEY` error and no database SSL error.
- Run `php artisan app:production-check` in the Shell. It reports anything unsafe; the test environment is `staging`, so test-only items are reported as warnings.

## Step 5 — Keep-alive with cron-job.org

1. Create a free account at https://cron-job.org (no card).
2. **Create cronjob**:
   - Title: `OMR keep-alive`
   - URL: `https://<service>.onrender.com/api/v1/health`
   - Schedule: **every 10 minutes**
   - Request method: GET
   - Notifications: on failure only
   - Save.
3. Its free plan allows runs as often as once a minute. Requests time out after about 30 s, so the first ping after a cold start may be reported as failed; the next one succeeds.
4. One always-awake service uses about 744 of the 750 free Render hours. **Do not keep a second free service awake** in the same Render workspace, or both are suspended near the end of the month.

## Step 6 — Point the Flutter app at Render

Build the app with the API base URL of the service (the project's existing `--dart-define` for the API URL, see
`mobile/README` / `app_config.dart`). For example:
`flutter build apk --release --dart-define=API_BASE_URL=https://<service>.onrender.com/api/v1`.
The app has no secrets: the AI key and database credentials exist only on Render.

## Mock payments

`PAYMENTS_GATEWAY=mock`: checkout shows **TEST MODE** and no card is ever requested.
- A 100 % voucher activates directly (`fully_discounted`), without the gateway.
- Other amounts go to the mock gateway, where the tester taps "Simulate successful / declined payment".
- `app:production-check` fails if `mock` is used with `APP_ENV=production`.

## Troubleshooting

| Symptom | Cause / fix |
|---|---|
| First request takes about a minute | Render cold start. Normal on free; the keep-alive ping avoids it. |
| `SQLSTATE … SSL` / `endpoint ID not specified` | Use the **pooled** host exactly as Neon shows it, with `DB_SSLMODE=require`. |
| 500 with "No application encryption key" | `APP_KEY` missing. |
| Dashboard redirects to http | `TRUSTED_PROXIES=*` and `APP_URL` must be `https://…`. |
| Service suspended near the end of the month | 750 free hours used up (a second awake service?). |
| Neon "compute time quota exceeded" | Something queries the database on a timer: check `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `RUN_SCHEDULER=false`. |

## Sources (checked 2026-12-02)

- Render free tier (spin-down, 750 hours, ephemeral disk, about 1 minute to wake): https://render.com/docs/free and https://render.com/docs/faq
- Render Blueprint spec: https://render.com/docs/blueprint-spec
- Neon free plan (100 CU-hours, 1 GB per project since October 2026, scale to zero after 5 min): https://neon.com/docs/introduction/plans , https://neon.com/blog/neon-free-plan-1-gb-per-project , https://neon.com/faqs/free-plan-limits-and-quotas
- cron-job.org free plan (1-minute minimum interval, about 30 s timeout, per third-party comparisons): https://cron-job.org/faq/ , https://merginit.com/blog/26062026-free-cron-job-scheduler-comparison
