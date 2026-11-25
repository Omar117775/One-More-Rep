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

## Resume point (2026-11-25 ~03:00) — EXACT NEXT ACTION
- **Done:**
  - Security review PASS.
  - Full suite 2066/2066.
  - 3 commits created locally on `staging`, each secret-scanned CLEAN: `bc3e49b` backend + deploy, `b9ad0cf` mobile, `bd90f3d` docs.
- **Blocked:** `git push origin staging` was **denied by the session's permission mode**. Two attempts: a compound command and the plain `git push origin staging`. Not worked around.
  - `staging` is ahead 3 of `origin/staging` (7520c11); `main` untouched.
- **Do NOT apply the Render Blueprint before the push.** `origin/staging` still has the pre-review `render.yaml`: APP_KEY entered by hand, `TRUSTED_PROXIES="*"`, `RUN_MIGRATIONS=true`.
- **Next, in order:**
  1. The owner confirms the push in their own words, or allows it in the app's permission-mode picker. Then run `git push origin staging` and verify that `origin/staging` is `bd90f3d`.
  2. The owner signs in to Render (the built-in browser shows the Render login page, so there is no session here), applies the Blueprint from branch `staging`, and pastes `DB_URL` plus the mail values.
  3. Hosted checks:
     - `QA_BASE=https://<host>/api/v1 python -I scratchpad/qa_hosted_smoke.py` (32 checks);
     - `qa_xff_burst.py`;
     - cold start; logs check.
  4. Restart the emulator (`Pixel_7_API_35`, no wipe). Build 9: `mobile/scripts/release/build-release.ps1 -ApiBaseUrl https://<host>/api/v1 -ApiTimeoutSeconds 90`. Install with `adb install -r`, then run the AR/EN regression.
  5. Final report updates (migration report status, QA reports), committed and pushed as a docs follow-up.
- The fallback is running at `https://herein-pubs-bumper-forwarding.trycloudflare.com/api/v1` (started 2026-11-25 02:27).
- **2026-11-25, push retry after the owner's explicit approval:** denied again.
  - Cause: an explicit **deny rule** in `D:\FitnessApp\.claude\settings.local.json` (`"Bash(git push *)"`, `"PowerShell(git push *)"`). Deny rules apply in every permission mode, so the mode picker can't lift them, and the agent must not edit its own permission rules.
  - Pre-push checks all passed: branch `staging`; exactly `bc3e49b`, `b9ad0cf`, `bd90f3d`; fast-forward; 345 files; no evidence, owner or `.env` files.
  - Remote state unchanged: `origin/staging` 7520c11, `origin/main` 2467b19.
  - To unblock, the owner removes those two deny entries (or moves them to `ask`), or runs `git -C D:\FitnessApp push origin staging` at the laptop.
- **2026-11-25, investigated an authorized way to change the push deny rule (owner request):** none is usable by the agent.
  - The app's settings tool (`ccd_settings`) covers only preferences. Per its own report, security and permission settings are the user's to change in the app's Settings.
  - The `/permissions` picker in the message box only changes the mode and doesn't lift deny rules.
  - The `update-config` skill edits settings files. Using it, or any file edit, to relax a deny rule on the agent's own commands is weakening its own security settings, which the agent may not do even with the owner's approval.
  - No alternative push path (PowerShell, terminal panel, GitHub API, another session) was used: each would circumvent the rule.
  - State unchanged: local `staging` = `bd90f3d` (ahead 3); `origin/staging` = 7520c11; `origin/main` = 2467b19.
  - Unblock path (owner, whenever the laptop or its Claude app Settings are reachable): move the two `git push` entries in `.claude/settings.local.json` from `deny` to `ask`, then tell the agent to push.

## 2026-11-25 ~05:00–06:30 — local-only preparation (owner away; push still blocked) — LATEST RESUME POINT
No push attempted, no deny rule touched, no Render action, no database command, nothing committed, fallback not stopped.

### Verified state (05:50)
- `git ls-remote`: `origin/staging` = `7520c11`, `origin/main` = `2467b19` (both unchanged). Local `staging` = `bd90f3d` (3 ahead: `bc3e49b`, `b9ad0cf`, `bd90f3d`). Local `main` ref = `7360a85`, untouched.
- Fallback health OK: `https://herein-pubs-bumper-forwarding.trycloudflare.com/api/v1/health`.
- The owner's own uncommitted files are untouched: `CreateSuperAdminCommand.php`, its test, `all_seeders.txt`.

### Found and fixed (uncommitted)
1. **Deploy blocker: Render health check vs strict `TRUSTED_HOSTS`.** Laravel's `TrustProxies` calls `$request->host()` on every request. With the allow-list set, any other Host throws → **400**. Render's health checker uses an internal Host (`localhost:10000` in community reports; staff confirm it's not the external URL). Reproduced locally: health with Host `10.214.3.7:10000` → 400.
   - Fix: `TrustHostsFromConfig::handle()` exempts only `GET`/`HEAD` (real verb) of the exact path `/api/v1/health` and clears the static list for that request. Everything else keeps the strict list.
   - 2 tests in `ProductionHardeningTest` (+ `Request::setTrustedHosts([])` in `tearDown`).
2. **Memory guard:** the Dockerfile caps Apache prefork for the 512 MB instance (`MaxRequestWorkers 6`, `StartServers 2`, spares 1–3, `MaxConnectionsPerChild 500`, inside `<IfModule mpm_prefork_module>`). The numbers are estimates: watch Render's memory graph.
3. **Stale docs corrected:**
   - `docs/qa/deployment-release/deployment-setup.md` said to create a NEW Neon project, generate APP_KEY locally, `migrate --force` on boot, and run the seeding script. Following it now would have seeded the shared DB.
   - `deployment-architecture.md` (`TRUSTED_PROXIES=*` etc.) and `docs/operations/PRODUCTION_READINESS.md` (health exemption) updated.
   - `render.yaml` header now points to `reports/FREE_HOSTING_SETUP_GUIDE.md` (comment only).

### Verified without Docker
- PHP extensions in the image (base + pdo_pgsql, pgsql, bcmath, zip, opcache) cover every `ext-*` required by the 79 non-dev locked packages.
- No dev-only package is used by app, config, bootstrap, routes or RoleSeeder.
- `route:cache` OK (788 KB, written to a git-ignored path and deleted); `view:cache` OK (146 views, scratch path); no config closures.
- `public/.htaccess` tracked; production-check defaults OK (Sanctum 10080, `local.serve` false).
- AI plan requests are refused before queueing (NullProvider → 503), so nothing gets stuck on the `ai` queue.
- All scheduled commands are concurrency-safe (row locks or status-conditional updates), so both schedulers can run at once.

### Tests
- `ProductionHardeningTest` 31/31.
- **Full backend 2068/2068** (`logs/B15`).
- Pint and PHPStan clean on the changed files.
- No mobile changes since `b9ad0cf`, so Flutter tests weren't re-run.

### Build 9
- Ready but blocked on the real Render URL: Flutter 3.47.8, `android/key.properties` present, AVD `Pixel_7_API_35` (SDK `D:\Android\Sdk`), emulator not running.
- No code change is needed: `-ApiTimeoutSeconds 90` covers the cold start. Exact runbook: `FREE_HOSTING_SETUP_GUIDE.md`, "After the deploy: Build 9".

### Durable QA tools
`releases/android-staging/20261122-arabic-l10n/tools/hosting/` (git-ignored): `qa_api.py`, `qa_hosted_smoke.py`, `qa_xff_burst.py`, `secret_scan_staged.py`, `make_commit_plan.py`. Copied from the scratchpad, which a reboot can clear; none embeds a credential.

### New risk documented (owner decision)
While the laptop fallback runs 24/7, its worker (polls every 3 s) and scheduler keep Neon awake, about 6 CU-h/day at 0.25 CU. The 100 CU-h free allowance would last about 16 days. Recommendation: stop the laptop staging once Render is accepted. Estimate only; check Neon's Usage page.

### Blockers (each needs the owner)
1. `git push` deny rule → owner moves the two entries to `ask` (laptop or app Settings).
2. Commit 4 (fix) and commit 5 (docs) need the owner's go-ahead (exact lists and commands in `HOSTING_COMMIT_PLAN.md`, "After the three commits").
3. Render sign-in + Blueprint + `DB_URL` (+ Mailtrap creds or `pending`).
4. Build 9 needs the live Render URL.

### RESUME INSTRUCTION
1. Owner unblocks push and says "commit and push".
2. Agent: secret-scan + commit 4, then commit 5, then `git push origin staging`, then `git ls-remote` (expect the new HEAD; `main` 2467b19).
3. Owner applies the Blueprint (branch `staging`), then the agent runs `qa_hosted_smoke.py` and `qa_xff_burst.py` (from `tools/hosting`), checks cold start and logs, builds Build 9, installs on the emulator, runs the AR/EN regression and finalizes the reports.
### Security review of the fix (2026-11-25 ~06:40): PASS
- Independent reviewer (read-only): the exemption can't be widened (exact raw path, real verb; near-misses fail closed). Nothing on the health path can be poisoned via the Host. Clearing the static list is safe under mod_php (no Octane).
- 3 LOW findings, handled:
  1. The exemption is path-based → guard test pins the health route to `GET|HEAD` + `['api','throttle:api']`; the `routes/api.php` comment explains why.
  2. A maintenance-mode `--redirect` could echo a forged Host to the sender → negligible; no change.
  3. Keep-alive could hold the 6 workers → `KeepAliveTimeout 2` in the Dockerfile.
- Missing tests added: `X-HTTP-Method-Override: GET` → 400; `/api/v1/health/`, `%68ealth`, `/API/…`, `//api/…` → 400 (sent straight to the kernel, because the test client trims trailing slashes).
- Comment fix: the health probe does need the DB (`throttle:api` uses the database cache store).
- Tests: `ProductionHardeningTest` **32/32** (128 assertions); Pint clean. Full suite stays **2068/2068** (`logs/B15`); not re-run, because only tests, a comment and Apache settings changed since.
- Commit 4 is now 5 files (`routes/api.php` added); commit 5 is 9 files. Both lists and commands are in `HOSTING_COMMIT_PLAN.md`.
## 2026-11-25 — commits 4–5 and push (owner-approved) — LATEST RESUME POINT
- **Owner action:** removed the push deny rule from `.claude/settings.local.json`. At the check, no `git push` rule remained, neither the PowerShell nor the Bash entry; the other 18 deny rules were intact. The agent changed no permission setting. The push ran through PowerShell with the normal approval prompt.
- **Pre-push review:**
  - each commit's staged list matched the plan exactly;
  - no debug calls or TODOs in the added lines;
  - each staged diff secret-scanned (CLEAN), plus a range scan over all five commits;
  - the owner's own files (`CreateSuperAdminCommand.php`, its test, `all_seeders.txt`) and the untracked evidence/marketing folders stay uncommitted.
- **Commit 4 `06bd7c7`:** the health-check host fix, tests, prefork limits, route comment and `render.yaml` comment (5 files).
- **Commit 5:** docs (9 files), this file included.
- **Push:** `git push origin staging` (fast-forward from `7520c11`, no force; `main` untouched). The result is verified with `git ls-remote origin refs/heads/staging` (must equal local `staging`) and reported in the chat.
- **NEXT (owner):** sign in to Render, **New → Blueprint**, repository `One-More-Rep`, branch `staging`; paste `DB_URL` (Neon direct) and the Mailtrap credentials (or `pending`); Apply; say "Live".
- **Then (agent):**
  1. hosted checks (`tools/hosting/qa_hosted_smoke.py`, `qa_xff_burst.py`), cold start, logs;
  2. Build 9 with the Render URL (runbook in the setup guide);
  3. emulator install and the AR/EN regression;
  4. final reports.

## 2026-11-25 — Render paused: card verification required (owner) — LATEST RESUME POINT
- The owner reports that Render asks for payment-card verification, and the owner has no card. **No Render service was created.** The Render assets (`render.yaml`, Dockerfile, `render-start.sh`, the health-check fix) stay on `origin/staging` (`d07540d`) for a possible later move; nothing was reverted.
- **Research only** (no sign-up, deploy, DNS, database or config change): `reports/FREE_HOSTING_NO_CARD_ALTERNATIVES.md`.
- **CORRECTED (same day, after the owner's check of the official docs):** the first recommendation (alwaysdata Free, then Choreo) is **withdrawn**.
  - **alwaysdata Free:** forbids 24/7 services and commercial use; services need the paid Small plan; Docker is Private Cloud only; accounts without a card stay in Restricted Mode.
  - **Choreo:** the Developer tier became a 14-day trial on 22 June 2026, and billing details are required.
- **Conclusion:** no credible provider offers genuinely free, no-card, persistent Laravel (PHP 8.4) hosting with a worker/scheduler, external PostgreSQL, HTTPS and acceptable terms. Each remaining option fails on one of these:
  - card required: Render (owner), Koyeb, Northflank, Hugging Face, Fly;
  - trial or credits: Choreo, Railway, Laravel Cloud, the hyperscalers;
  - serverless or static only: Vercel, Workers, Deno, Netlify, Wasmer;
  - below 24/7: Back4App (600 h/month, US-only), Zeabur (sleeps; non-commercial only);
  - unverifiable terms: Serv00;
  - no CLI or worker: InfinityFree.
- **Recommended interim architecture (no paid services):** keep the laptop staging, and replace the quick tunnel (testing-only, no uptime guarantee, random URL) with a **stable tunnel hostname**: Tailscale Funnel preferred, ngrok as backup. Point Build 9 at it, add auto-start after reboot, and protect Neon's free compute (QA-session operation or a reviewed idle-polling reduction).
- The lock file needs **PHP ≥ 8.4.1** (Symfony 8.1).
- State: `origin/staging` = `d07540d`, `origin/main` = `2467b19`; the laptop fallback is still running (not stopped); Neon untouched.
- **NEXT (owner decision):** approve the interim architecture.
  - The owner installs Tailscale and signs in (no card), and enables MagicDNS and HTTPS.
  - Then the agent prepares a reviewed change to the start script (Funnel instead of the quick tunnel), re-checks the proxy and host settings with `qa_xff_burst.py`, and builds Build 9 for the `*.ts.net` URL.
  - The Render path stays prepared on `staging` for when a card becomes available.
## 2026-11-25 — GitHub synchronization audit (owner request) — LATEST RESUME POINT
- **Baseline:** local `staging` = `origin/staging` = `d07540d`; `origin/main` = `2467b19` (unchanged).
  - Local `main` = `7360a85` has 22 commits that aren't on `origin/main`, but all of them are contained in `staging`, so their content is on GitHub through `staging`. `main` was not touched.
- **Structure checks:**
  - no nested repositories or submodules; no Git LFS;
  - no tracked file over 10 MB; 1,703 tracked files, identical to the `origin/staging` tree;
  - no source file hidden by `.gitignore`: only the generated Flutter plugin registrants, and the Gradle wrapper, ignored by Flutter's convention;
  - the only `@vite` call is the guarded default welcome page, so no build output is needed.
- **Committed in this audit:**
  - `4a0ad8c` fix(console): `user:create-super-admin` creates a verified, active super admin.
    - This is the owner's uncommitted work from 2026-11-22 plus its new test.
    - Security review: PASS (low only).
    - The fixture password resembled a real staging credential, so it was replaced with an obviously fake value.
    - Tests 4/4; full suite 2069/2069 (`logs/B16`).
  - `d93fd05` chore(dev): `backend/.env.testing.example`, a PostgreSQL integration-test template with no secrets, plus a narrow `!backend/.env.testing.example` exception in `.gitignore`. Real env files stay ignored (checked with `git check-ignore`).
  - The docs commit: this file plus the corrected `reports/FREE_HOSTING_NO_CARD_ALTERNATIVES.md`.
- **Intentionally NOT committed** (owner decision or local-only):

| Path | Class | Reason |
|---|---|---|
| `backend/all_seeders.txt` | C | local copy of the seeders with an older DevTestAccountSeeder and a personal email address |
| `docs/qa/evidence/` (201 files, 114 MB) and the `docs/qa/**/evidence`, `final-release-device-qa`, `paymob-20261119`, `remediation-20261118` folders | D | QA evidence: screenshots, videos, logcats up to 10 MB, run logs |
| `docs/qa/marketing-presentation/` (356 MB), `marketing/` (94 MB) | B/D | generated media |
| `docs/ui/compare/`, `docs/ui/snapshots/` (68 MB) | B | generated screenshots and HTML snapshots |
| ~~`docs/performance/data/`~~ (8 JSON, 1.6 MB, clean) | added | **committed after the audit with the owner's approval (2026-11-25):** AI latency benchmark runs that the performance reports cite; timing data only, no personal or credential fields |

- **Ignored, correctly:**
  - env files, `.claude/settings.local.json`, `.claude/launch.json`;
  - `key.properties`, `local.properties`;
  - QA credential and token JSON files, payment evidence;
  - logs, caches, `vendor/`, build outputs, `releases/`, `database.sqlite`;
  - `opencode.json.backup` and `o_e7820c398ffe2nZ4eLcxa1ssdZ`, which have the owner's own ignore entries and were not opened.
- **Full-tree secret scan:** no credentials, keys or tokens, and none of the stored QA secret values.
  - The personal-domain email findings are 41 public package-author addresses in `composer.lock` and three dev/test addresses in **7** tracked files, already on GitHub. One dev-test address appears in 6 files (DevTestAccountSeeder, ProvisionDevTestAccountsCommand, their test, and three docs); two test fixtures are in `WebDashboardTest.php`.
  - The repository is **private**, and none of the addresses is the owner's. Not changed: that would be an unrelated edit, and removing them from history needs a rewrite.
- **Follow-ups (owner decision):**
  - super-admin command: confirm the normalized email before creating, plus two extra tests (an existing account with another email casing, `--no-interaction`);
  - decide on the evidence and media folders (the performance data was added on 2026-11-25);
  - optionally replace the dev-test Gmail address with an `example.test` address.