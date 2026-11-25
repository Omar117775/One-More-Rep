# Checkpoint — free hosting migration (Render + Neon), started 2026-11-23 22:40 PST

Branch `staging`; nothing committed or pushed. The laptop staging (8081 plus tunnel) is still running as the fallback; nothing was stopped.

## Verified so far
- **Git:** local `staging` == `origin/staging` at 7520c11. All later work is uncommitted (277 M / 55 ??). Render builds from GitHub, so the deploy needs a push (owner approval).
- **Tools:** Docker is NOT installed (no local container build). pg_dump/pg_restore 18.6 are available.
- **Staging DB:** already a dedicated **Neon** project (PostgreSQL 18.7, eu-central-1, direct TLS, `neondb`).
  - Size and shape: 15.8 MB, 67 tables, 1,392 rows, 103 migrations.
  - Integrity: 149 FKs with 0 orphan rows (the first scan's "8" was a join false positive); 374 foods / 374 Arabic / 381 portions; 5 users.
  - Extensions: `pg_trgm 1.6`.
  - No data depends on APP_KEY: 0 encrypted activation codes.
  - No uploaded files exist: 0 exercise images, 0 knowledge docs, 0 payment evidence.
  - Queue: 0 pending, 0 failed jobs.
- **Backup:**
  - Taken read-only (`logs/H01`): `D:\FitnessApp-backups\hosting-migration-20261123\one_more_rep_staging_neon_20261124-064325.dump`, 496,960 bytes, SHA-256 a7afab70…8a68e. `pg_restore --list` exit 0; data entries for all 67 tables. Audit JSON alongside.
  - No file backup is needed: `storage/app/public` is empty and nothing in the DB references files.
- **Free tiers** (official pages read 2026-11-23):
  - Render: free web services sleep after 15 min (about 1 min cold start); 750 h/month; ephemeral disk; no persistent disk, workers or cron on free; SMTP ports 25/465/587 blocked (2525 is fine).
  - Neon: 1 GB/project, 100 CU-h/month, scale-to-zero after 5 min (sub-second wake), 901 direct connections, PG 18 supported, no inactivity deletion.
- **Existing deploy assets (from an earlier session):** `render.yaml` (free, Docker, Frankfurt, branch staging, health `/api/v1/health`), `backend/Dockerfile` (php:8.5-apache), `backend/docker/render-start.sh` (guards, migrate --force, queue and scheduler restart loops inside the container).

## Decisions
- Reuse the existing dedicated staging Neon project. Zero-copy: no export/import risk. The pg_dump backup is the rollback net.
- New APP_KEY and pepper on Render are safe (no encrypted data).

## Done since (2026-11-23 ~23:10)
- Upload guard implemented:
  - `config/filesystems.php` `persistent` (env `FILESYSTEM_PERSISTENT`);
  - checks in `ExerciseService::storeImage` and `KnowledgeDocumentService::upload`;
  - Arabic key in `lang/ar.json`;
  - 2 tests in `ExerciseDetailContentTest` / `KnowledgeAdminTest`;
  - `render.yaml` `FILESYSTEM_PERSISTENT=false`; `.env.example` documented.
  - Targeted tests 55/55, Pint and PHPStan clean, **full backend 2062/2062** (`logs/B11`).
- Read-only `migrate:status` on staging: 103 ran, **0 pending**.
- `.gitignore`: added `/releases/`, `/mobile/android/build/`, `/.claude/launch.json`, `*.dump`.
- Commit plan generated (`reports/HOSTING_COMMIT_PLAN.md`): 218 backend/deploy, 90 mobile, 12 docs; 3 of the owner's own files left out; secret scan clean.
- Reports written: `FREE_HOSTING_SETUP_GUIDE.md`, `FREE_HOSTING_ROLLBACK_GUIDE.md`, `FREE_HOSTING_MIGRATION_REPORT.md` (status PREPARED / waiting for the owner).
- Security review of the hosting config: launched (results pending).

## In progress / next
1. Upload guard (`FILESYSTEM_PERSISTENT=false` refuses exercise-image and knowledge uploads on Render), with tests.
2. Prepare the commit file list (exclude secrets, releases/, logs, backups); ask the owner to approve commit + push.
3. Owner: Render sign-in, then Blueprint from branch `staging`, then the secrets (APP_KEY, APP_URL, TRUSTED_HOSTS, DB_URL, MAIL_*).
4. After deploy: hosted health and smoke tests; build 9 with the Render URL; emulator tests.
5. Reports: FREE_HOSTING_MIGRATION_REPORT, FREE_HOSTING_SETUP_GUIDE, FREE_HOSTING_ROLLBACK_GUIDE; QA report updates.

## Update 2026-11-23 ~23:30
- Owner approved commit and push of all three commits (after the security review) and authorized autonomous deployment work.
- The built-in browser is NOT signed in to Render (login page), so there is no usable Render session. Typing secrets into a provider dashboard isn't allowed for the agent, so `DB_URL` stays an owner action (from a phone).
- To minimize owner input:
  - `render.yaml` APP_KEY is now `generateValue: true`; `render-start.sh` adds the `base64:` prefix after validating 32 bytes (5-case test passed).
  - APP_URL and TRUSTED_HOSTS now default to RENDER_EXTERNAL_URL / RENDER_EXTERNAL_HOSTNAME (https enforced).
  - MAIL_HOST is set to the non-secret Mailtrap host.
  - Only the `DB_URL`, `MAIL_USERNAME` and `MAIL_PASSWORD` prompts remain.
- The security reviewer was messaged to include both changes.
- Final commit set: 219 / 90 / 12 entries; secret scan 0 hits; no credential or .env files.
- Next: wait for the review verdict, then commit and push to `origin/staging`, then the owner creates the Blueprint from a phone and pastes DB_URL, then hosted verification, build 9 and reports.

## Update 2026-11-25 (resumed after the usage limit)
- Security review: the first verdict was FAIL (1 high, 2 medium, 4 low). All fixed:
  - `TRUSTED_PROXIES=PRIVATE_SUBNETS`, with only XFF and Proto trusted;
  - access log off; `RUN_MIGRATIONS=false`;
  - blocking production check plus the `APP_ENV` guard; strict `TRUSTED_HOSTS`;
  - `DB_QUEUE=render-staging`; `.dockerignore` additions.
- Re-review: **PASS WITH ISSUES**, nothing blocks staging.
- Extra fix (reviewer's LOW finding): the web `/login` now runs exactly one bcrypt check on every path, with 2 tests. Verdict **PASS**.
- Tests:
  - full backend **2064/2064** (`logs/B12`);
  - web-login suites **127/127** (`logs/B13`);
  - Pint and PHPStan clean;
  - production-check simulation with Render-like env: all required checks passed.
- Docs updated to the reviewed state: setup guide, migration report §9 security, rollback guide, and both QA reports.
- APP_KEY: Render `generateValue`, prefixed and validated by `render-start.sh`. Never generated or seen locally.
- The emulator closed by itself while idle (exit code 4 after a completed boot). Restart it before installing build 9.
- Next:
  1. commit the 3 approved groups and push `origin/staging`;
  2. check Render access in the built-in browser and stop at the sign-in;
  3. the owner applies the Blueprint and pastes DB_URL;
  4. hosted smoke tests, security checks, build 9, emulator, final report.
- **Laptop reboot (2026-11-25 02:10):** the fallback staging (php -S + quick tunnel) and the emulator stopped. I didn't stop them.
  - The old PID file was renamed to `staging-pids.pre-reboot-20261125.json`, not deleted. `stop-local-staging.ps1` was deliberately NOT run, because it would `taskkill` stale PIDs that may now belong to other processes.
  - The fallback was restarted with its own script: all preflight checks passed; local and tunnel health OK.
  - New temporary URL: `https://herein-pubs-bumper-forwarding.trycloudflare.com/api/v1`. Build 8 still points to the old URL.
- **Spoofing check** (`qa_xff_burst.py`, laptop behind Cloudflare): forged XFF does not change the client IP, **PASS** (`logs/S25`).
  - The per-IP cap (20/min) is not reachable there: about 7.7 s per failed login exceeds the 60 s window.
  - A probe test (in-memory, not committed) shows the cap triggering on attempt 21, so the limiter logic is correct.
- **Final full backend suite before commit:** **2066/2066** (`logs/B14`).
- **Commits on `staging`:** `bc3e49b` (backend + deploy, 235 files), `b9ad0cf` (mobile, 90 files), then the docs commit; each staged diff was secret-scanned (CLEAN). Push to `origin/staging` follows.
