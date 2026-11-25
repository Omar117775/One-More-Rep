# One More Rep — Free Hosting Migration Report (Render + Neon)

Started 2026-11-23, 22:40 PST; updated 2026-11-25 (local preparation while the push was blocked, §12). Branch `staging`. The laptop staging is still running as the fallback.

**Status: READY TO DEPLOY — one owner step left: the Render sign-in and Blueprint.**
- **On GitHub:** pushed to `origin/staging` on 2026-11-25 with your approval (fast-forward, no force; `main` untouched): `bc3e49b` (backend + deploy), `b9ad0cf` (mobile), `bd90f3d` (docs), `06bd7c7` (health-check fix) and the docs commit that contains this report. To verify, `git ls-remote origin refs/heads/staging` should equal local `staging`.
- **Found and fixed on 2026-11-25 (`06bd7c7`):** a **deploy blocker**. Render's health checker calls the container with an internal Host, and the strict host list answered 400, so the first deploy could never have gone live. Also fixed: Apache memory limits for the 512 MB instance, and stale deployment docs (§12).
- **Checks:** full backend suite **2068/2068** (`logs/B15`); Pint and PHPStan clean; boot steps simulated without Docker; independent security review PASS.
- **Next:** you sign in to Render and create the service from the Blueprint (branch `staging`), pasting the database connection string (§10). Hosted verification, Build 9 and the emulator tests follow.

## 1. Current architecture (audited)
- **Before:** Flutter release APK → Cloudflare *quick* tunnel (temporary URL) → `php -S` on the laptop (APP_ENV=staging, API-only router) → **Neon PostgreSQL** (dedicated staging project). The queue worker and scheduler also run on the laptop.
- **After:** Flutter release APK → `https://<service>.onrender.com/api/v1` (Render free web service, Docker: PHP 8.5 + Apache) → **the same Neon staging project**. The queue worker and scheduler run inside the web container.
- **Stack:**
  - Laravel 13 (`laravel/framework ^13.17`), PHP ^8.3 (image: PHP 8.5, matching local 8.5.12).
  - Neon PostgreSQL 18.7 with `pg_trgm` 1.6, direct TLS connection (`sslmode=require`), database time zone GMT.
  - App business timezone Africa/Cairo; trainee-local dates handled per user.
- **Config (Render):** queue `database` (queue name `render-staging`); cache `database`; sessions `database` (encrypted, secure cookie); logging `stderr`, with no access log.
  - Mail: SMTP, Mailtrap sandbox on port 2525.
  - AI off (`AI_PROVIDER` empty → 503 `ai_unavailable`); Paymob unset.
  - CORS: no origins. Rate limits are built in (auth, register, password, voucher, checkout, API).
- **Scheduled commands:**
  - hourly: `schedule:mark-missed`, `subscriptions:sync-status`, `activation-codes:sweep-expired`;
  - every 5 min: `payments:expire-checkouts`, `ai:sweep-plan-requests`;
  - every minute: `payments:process-gateway-events`;
  - daily: `sanctum:prune-expired`; `ai:warm-model` only when AI warm-up is enabled.
- **Uploads:** exercise images (`public` disk) and AI knowledge documents (`local` disk); legacy payment evidence is retired.
- **Dependencies on the laptop:**
  - the tunnel URL compiled into the APK;
  - `127.0.0.1`/`TRUSTED_PROXIES=127.0.0.1` in the laptop-only `.env.staging` and start script;
  - local Ollama (AI is off on staging).
  - No absolute local paths are used by the app at runtime.
- **Flutter:** the API address is only the build-time `--dart-define=API_BASE_URL` (`mobile/lib/core/app_config.dart`), passed by `scripts/release/build-release.ps1`. It is not hardcoded anywhere.

## 2. Data protection (Phase 2): **PASS**
- **Verified backup:** taken before any change (read-only, `logs/H01`): `D:\FitnessApp-backups\hosting-migration-20261123\one_more_rep_staging_neon_20261124-064325.dump`.
  - 496,960 bytes, SHA-256 `a7afab70…8a68e`.
  - `pg_restore --list` exit 0, with data entries for **all 67 tables**. Row counts are in `…audit.json`.
- **Files:** no backup needed. 0 exercise images, 0 knowledge documents and 0 payment evidence files are referenced in the database, and `storage/app/public` is empty.
- **Nothing was modified:** no database row was changed by the migration work, and the laptop staging was not stopped.

## 3. Free-tier verification (Phase 3): **PASS** (official pages read 2026-11-23)
Facts and their effect on the app are in `FREE_HOSTING_SETUP_GUIDE.md`, "Free-tier behaviour". The key points:
- **Render free:**
  - sleeps after 15 min with about 1 min to wake; 750 h/month;
  - ephemeral disk; no workers, cron or disks on free;
  - SMTP ports 25/465/587 blocked (2525 allowed).
- **Neon free:**
  - 1 GB/project and 100 CU-h/month;
  - scale-to-zero after 5 min (sub-second wake); 901 direct connections; PG 18 supported;
  - not deleted for inactivity.
- **Paid resources:** none needed and none created.

## 4. Neon (Phase 4) and data migration (Phase 5)
- **Decision: reuse the existing dedicated Neon staging project.** It already holds all staging data and is the project the Render Blueprint was designed for. A copy would add risk and give no benefit, so this is a zero-copy migration.
- **Integrity baseline** (read-only, `logs/H01`):

| Check | Result |
|---|---|
| PostgreSQL / database | 18.7, `neondb`, 15.8 MB |
| Tables / rows | 67 / 1,392 |
| Migrations | 103 applied, **0 pending** (repository has 103). Render never migrates on boot (`RUN_MIGRATIONS=false`) |
| Foreign keys | 149, **0 orphan rows** |
| Nutrition catalog | **374 foods (374 with Arabic), 381 portions** |
| Users | 5 (your account plus 4 QA accounts) |
| Data tied to APP_KEY | 0 encrypted records, so a new Render APP_KEY is safe |
| Queue | 0 pending, 0 failed jobs |

- **Connections:** the Render container keeps few connections (one per PHP worker); the direct endpoint (901) is adequate. A pooled endpoint is not needed, and it would break Laravel's session locks and migrations.
- **After deploy:** the counts above will be compared again through the hosted API.

## 5. Render deployment (Phase 6): **BLOCKED (your Render sign-in)**
- **Ready:**
  - `render.yaml`, `backend/Dockerfile` and `backend/docker/render-start.sh` (boot guards, caches, worker loops; migrations opt-in);
  - health `/api/v1/health`: public, static, reveals no internals.
- **APP_KEY:** generated by Render itself (`generateValue`, a random 256-bit value) and stored only in the service's environment settings. The start script adds Laravel's `base64:` prefix after checking that the value decodes to 32 bytes, and refuses anything else. Nobody sees the key, me included; it is not in Git, chat, logs or reports. A new key is safe because no stored data is encrypted with the old one.
- **APP_URL / TRUSTED_HOSTS:** filled in from Render's own address (`RENDER_EXTERNAL_URL` / `RENDER_EXTERNAL_HOSTNAME`).
- **Not verifiable locally:** Docker is not installed on this PC, so the container image could not be built here. The first build runs on Render.
  - The boot steps were simulated instead (§12): PHP extensions against `composer.lock`, dev-only packages, `route:cache`, `view:cache` and `config:cache` safety. All passed.
- **Waiting on you:** this browser has no Render session, and signing in or authorizing GitHub access has to be done by you. I'm also not allowed to type the database password into a provider dashboard, so you paste `DB_URL` yourself.

## 6. Queue and scheduler (Phase 7): **DESIGNED, verify after deploy**
- **How it runs:** inside the web container, each in a `while true` restart loop: `queue:work --max-time=3600 --memory=128` and `schedule:work`. The one-hour stop seen on the laptop can't recur there. The laptop start script was also fixed (restart loop).
- **Separate queues:** Render's worker uses the queue `render-staging` and the laptop's uses `default`, so while both run neither takes the other's jobs. The AI plan job has its own `ai` queue and worker design; AI is off on staging, and such requests are refused with 503 before anything is queued.
- **Both schedulers** run while the laptop and Render coexist. Their `withoutOverlapping` locks may not be shared, because the cache prefix comes from each environment's `APP_NAME`, so the same command can run at the same moment on both. That is safe: every scheduled command re-checks status under a row lock or uses a status-conditional update (checked 2026-11-25). Stop the laptop staging after you accept Render.
- **Stopping the container** (deploy, sleep): Render signals Apache only, and the worker and scheduler are killed with it.
  - A queued job in progress is retried after `retry_after` (90 s) on the next start (at least once). In practice no job reaches Render's queue: AI plan requests are refused with 503 before anything is queued, and knowledge indexing needs an upload, which is refused there.
  - Emails are not queued: they are sent within the web request, after the response (`defer`). One in progress at the moment of a stop is lost, not repeated.
  - Nothing on staging can double-charge or double-activate: payments are off, and activation only moves `pending` → `paid`.
- **Free-plan limit:**
  - When the service sleeps, both stop. Queued jobs stay in the database (`jobs` table, `retry_after` 90 s, failed jobs recorded) and run on wake.
  - Scheduled tasks don't run while asleep. Laravel doesn't replay missed runs: hourly status syncs happen after the next wake, and access checks use the subscription dates at request time.
  - Render workers and cron are paid, so this is the safest free option. No keep-alive pings are used.

## 7. Storage (Phase 8): **guarded**
- **Problem:** no free persistent storage exists on Render, so files would vanish on sleep or redeploy.
- **Fix:** `FILESYSTEM_PERSISTENT=false` (new setting) makes exercise-image and knowledge-document uploads fail with a translated message (EN/AR) instead of silently losing files.
- **Tests:** 2 new tests; targeted suites 55/55; full suite 2064/2064 (`logs/B12`).
- **Persistent uploads:** need an S3-compatible bucket on your account, such as Cloudflare R2 or Backblaze B2. That is a later decision.

## 8. Email, Paymob, AI (Phases 9–10)
- **Email:** configured through Render variables (SMTP on port 2525, Mailtrap). It **needs your Mailtrap credentials** (`MAIL_USERNAME`, `MAIL_PASSWORD`, Email Testing inbox → SMTP settings). None were invented: they stay `pending` until you provide them.
  - The current laptop staging fails with an SMTP `UnexpectedResponseException`.
  - Failures are handled safely. Verification and reset emails are sent after the response (`defer`), so a failed send never fails the request. The error is logged without the email body or token.
  - Delivery is NOT verified.
- **Paymob:** disabled (keys unset; the boot guard refuses live keys). Payable checkout answers 503 `payments_unavailable`; zero-amount voucher checkout works without Paymob.
- **AI:** disabled (`AI_PROVIDER` empty). The app shows a clean "not connected" state.

## 9. Security review (Phase 13): **PASS** (independent reviewer, 2026-11-23 to 2026-11-25)
Scope: `render.yaml`, `Dockerfile`, the start script, proxy and host trust, logging, migrations, secret handling and web login.

| Finding | Severity | Fix |
|---|---|---|
| `TRUSTED_PROXIES="*"`: any client could forge `X-Forwarded-For` and bypass every per-IP rate limiter | High | `PRIVATE_SUBNETS`; only `X-Forwarded-For` and `-Proto` are trusted, `X-Forwarded-Host` never; 2 regression tests |
| The Apache access log would record password-reset tokens and signed links | Medium | access log disabled in the image |
| `migrate --force` on every boot and auto-deploy of the shared staging database | Medium | opt-in only (`RUN_MIGRATIONS=false`) |
| The production check only warned; no `APP_ENV` guard; loose `TRUSTED_HOSTS`; shared queue name; `.dockerignore` gaps | Low | blocking check, `APP_ENV=production` guard, exact-host format check, queue `render-staging`, more ignore entries |
| Web dashboard login response time revealed which staff emails exist | Low | exactly one bcrypt check on every path; 2 tests |

- **Verdicts:** first review FAIL, then the re-review **PASS WITH ISSUES (nothing blocks staging)**, then the login fix **PASS**. On 2026-11-25, the health-check host fix and the memory limits: **PASS**, with 3 low findings handled (§12).
- **Checks:** full backend suite **2064/2064** (`logs/B12`); web-login suites **127/127** (`logs/B13`); Pint and PHPStan clean; `app:production-check` with Render-like settings: all required checks passed.
- **Open, not blocking staging (fix before production):**
  - The dashboards are public with password-only login. Add MFA before production, keep the owner password strong and unique, and disable the QA super-admin account when it isn't needed.
  - `sslmode=require` encrypts the connection but does not authenticate Neon. Optional: `sslmode=verify-full&sslrootcert=/etc/ssl/certs/ca-certificates.crt`.
  - `bootstrap/cache` ownership and image digest pinning (hardening).
  - The legacy payment-evidence upload has no storage guard; it is unreachable because the route answers 410.
  - No rehash-on-login; this matters only if `BCRYPT_ROUNDS` changes.
  - Render's generated `ACTIVATION_CODE_PEPPER` differs from the laptop's. No legacy codes exist, so nothing is affected.
- **Post-deploy checks (I'll run them, `qa_xff_burst.py`):**
  - **Spoofing:** 6 failed logins for one unknown email, each with a different forged `X-Forwarded-For`. The 6th must get 429; if forged headers were trusted, every attempt would land in a fresh bucket. Already verified on the laptop staging behind Cloudflare: **PASS** (`logs/S25`).
  - **Per-IP cap** (20/min, distinct emails): informational. On the laptop each failed login takes about 7.7 s (bcrypt plus Neon round trips), so 20 attempts don't fit in the 60 s window there. In tests the cap triggers on attempt 21.
  - **Health and logs:** Render shows the service **Live**, which means its internal health check passed with the strict host list (covered locally by 2 tests since 2026-11-25, §12). No request line for a reset link appears in the logs.

## 10. Exact actions needed from you
0. **Done (2026-11-25): the push.** You removed the push deny rule, the fix and the docs were committed and secret-scanned, and `staging` was pushed (no force, `main` untouched). GitHub's `staging` now has the reviewed config and the health-check fix.
1. **Render** (a phone is fine; about 5 min plus about 10 min for the first build):
   - sign in with GitHub and allow access to `One-More-Rep` only;
   - **New → Blueprint**, repository `One-More-Rep`, branch **`staging`**;
   - paste **`DB_URL`** (the Neon direct string, pooling OFF) and **`MAIL_USERNAME` / `MAIL_PASSWORD`** (Mailtrap sandbox, or `pending`);
   - tap **Apply**.

   Nothing else needs entering: `APP_KEY` and the pepper are generated by Render. Full steps: `FREE_HOSTING_SETUP_GUIDE.md`.
2. **Tell me** when it shows **Live**. The URL is on the service page.
3. **Later:**
   - Mailtrap credentials, if you entered `pending`;
   - a storage bucket, if you want hosted uploads;
   - a custom domain, if you want a permanent API address independent of Render's subdomain. That needs a domain purchase, so it's your decision.

## 11. Still to do after you deploy (I'll run these)
- Hosted checks: TLS, health, DB connectivity and the integrity comparison, auth and roles.
- Smoke tests (32 checks): nutrition (AR/EN search), meals, workouts, subscriptions, vouchers, coach and admin; error responses; cold start after sleep.
- The post-deploy security checks in §9.
- Build 9 against the Render URL; emulator regression in AR/EN.
- Final report statuses.

## 12. Local preparation while the push was blocked (2026-11-25): **done; committed (`06bd7c7` plus the docs commit) and pushed**
No push was attempted, no permission rule was changed, no Render action was taken, no database command was run, and the laptop fallback kept running.

| Item | Result | Evidence |
|---|---|---|
| **Health check vs strict `TRUSTED_HOSTS`** | **Deploy blocker, fixed.** Laravel's `TrustProxies` resolves the Host on every request, so any Host outside the allow-list got 400. Render's health checker uses an internal Host (`localhost:10000`), so the health check would have failed and the deploy never gone live. Now only `GET`/`HEAD /api/v1/health` (fixed body) skips the list. | reproduced locally (400); 2 tests; full suite 2068/2068 (`logs/B15`) |
| **Memory on the 512 MB instance** | Apache prefork capped at 6 PHP processes (stock 150), and `KeepAliveTimeout 2` so idle connections don't hold them. The numbers are estimates: watch Render's memory graph after deploy. | Dockerfile; not testable without Docker |
| **Image extensions** | The base image plus pdo_pgsql, pgsql, bcmath, zip and opcache cover every `ext-*` required by the 79 non-dev packages in `composer.lock` | static check |
| **`--no-dev` safety** | No production code, config, route or boot seeder references a dev-only package | static check |
| **Boot caches** | `route:cache` OK (788 KB), `view:cache` OK (146 views), no config closures (so `config:cache` is safe). Simulated in throwaway paths; the fallback's caches were untouched | local run |
| **Scheduler on two hosts** | Every scheduled command is safe to run at the same moment on the laptop and Render (row locks or status-conditional updates) | code read |
| **Queue on Render** | No job type reaches Render's queue in practice (AI refused before queueing; uploads refused). Emails are deferred, not queued | code read |
| **Mail** | Mailtrap credentials pending; none invented. A failed send never fails a request and logs no token | code read |
| **Stale docs** | `deployment-setup.md` still said to create a new Neon project, generate APP_KEY locally and seed the database. Corrected, together with `deployment-architecture.md` and `PRODUCTION_READINESS.md` | diff |
| **Build 9** | Ready except for the URL: Flutter 3.47.8, signing config, emulator image. No app change needed (`-ApiTimeoutSeconds 90` covers the cold start) | runbook in the setup guide |
| **Neon budget** | While the laptop fallback runs 24/7, Neon never pauses (about 6 CU-h/day at 0.25 CU), so the 100 CU-h allowance would last about 16 days. Stop the laptop staging once Render is accepted | estimate from the published limits |

- **Security review of the fix and the memory limits: PASS** (independent reviewer, 2026-11-25). It confirmed that the exemption can't be widened: exact raw path, real verb, and near-misses fail closed. Nothing on the health path can be poisoned through the Host, and clearing the static host list is safe under mod_php. Three low findings, all handled:
  - **The exemption is tied to the path.** If someone later added middleware or a handler that builds URLs or reads input, it would run for any Host. A guard test now pins the route to `GET`/`HEAD` with the `api` and `throttle:api` middleware only, and the route's comment says why.
  - **Maintenance mode** with `--redirect` could echo a forged Host back to the sender on that one path. Negligible: only the sender sees it, and staging never uses maintenance mode. No change.
  - **Keep-alive:** with 6 workers, idle keep-alive connections could hold workers and delay the health probe. `KeepAliveTimeout 2` was added (Debian default 5).
  - The two missing tests were added (`X-HTTP-Method-Override`; trailing slash, `%68ealth`, upper case and double-slash paths).
  - The route comment wrongly said the probe needs no database. Corrected: `throttle:api` counts in the database cache store.
- **Tests after the follow-ups:** `ProductionHardeningTest` **32/32** (128 assertions); Pint clean. The full suite was **2068/2068** (`logs/B15`) before them; it wasn't re-run, because only tests, a comment and Apache settings changed since.
- **Can't be verified before the deploy:** the Host and IP that Render's probe really uses (the fix covers any Host), and the real memory use of 6 workers plus the worker and scheduler.
- **Files changed after the three commits:** `HOSTING_COMMIT_PLAN.md`, "After the three commits" (commit 4 `06bd7c7`: fix, 5 files; commit 5: docs, 9 files).

Rollback: `FREE_HOSTING_ROLLBACK_GUIDE.md`.
