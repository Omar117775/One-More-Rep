# Baseline audit — staging deployment and release mission

Date: 2026-11-21. Scope: repository state before any staging change. Everything below comes from commands run against
the working tree today (`git`, `artisan`, `grep`, `flutter --version`). Where a fact is quoted from an earlier report,
the report is named.

## 1. Repository and Git

| Item | Verified fact |
|---|---|
| Branches | `main` only (local), tracking `origin/main` |
| Remote | `github.com/Omar117775/One-More-Rep`, **private** (the anonymous GitHub API returns 404) |
| Last commit | `7360a85 docs: execution state — owner-gated checkpoint after M8/M11/M12/M13` |
| Uncommitted work | 444 tracked files modified (+32,868 / −9,550 lines), 539 untracked paths (2,212 untracked files including media) |
| Implication | `origin/main` is far behind the tested code, so a GitHub-based deploy needs these changes committed first. Owner decision (2026-11-21): commit on a new `staging` branch and push only that branch |
| Secret hygiene | `.gitignore` covers `.env*` (except examples), `key.properties`, `*.jks`/`*.keystore`/`*.p12`/`*.pfx`, `backend/storage/app/private/*`, `vendor`, `mobile/build`. A pattern scan of every file in the commit set (private keys, cloud keys, DB URLs with passwords, Paymob values, `base64:` app keys, literal passwords) found **no secret values**; the only hits are code that *reads* `storePassword` |
| Not to be committed | `docs/ui/snapshots`, `docs/qa/evidence`, `docs/qa/marketing-presentation`, `marketing/`, the QA `evidence/` folders and media (`png/jpg/mp4`), and `mobile/android/build/`. These are generated artefacts and large files; they stay untracked and nothing is deleted |

## 2. Backend

| Item | Verified fact |
|---|---|
| Framework | Laravel 13.42.0 (`composer.json` `^13.17`), Sanctum 4 |
| PHP | `^8.3` required; local CLI 8.5.12; some locked packages need `>=8.4.1` |
| Extensions in use | pdo_pgsql, pgsql, bcmath, zip, opcache, mbstring, curl, … (no intl or gd needed) |
| Routes | 221 API route definitions, 139 web (Blade dashboards) |
| Migrations | 103; PostgreSQL-specific parts need `pg_trgm` only (no pgvector) |
| Seeders | `DatabaseSeeder` → `RoleSeeder` (idempotent `firstOrCreate`); `DevTestAccountSeeder` is local-only |
| Reference data | `exercises:import-catalog` and `exercises:import-content` read from `database/data/*.json` (in the repo). `foods:import-usda` needs a local FoodData Central export, which is **not on this machine** |
| Accounts | `user:create-super-admin` (interactive password, marks the email verified). `dev:provision-*` refuse anything except APP_ENV=local on a loopback DB; that guard is kept |
| Drivers (defaults) | cache, session and queue use `database`; filesystem `local`; logging `stack` |
| Queue | 2 queued jobs (`GenerateAiPlan`, `IndexKnowledgeDocument`); mail is sent synchronously |
| Scheduler | 8 tasks (hourly sweeps, `payments:expire-checkouts` every 5 min, `payments:process-gateway-events` every minute, AI sweeps, `sanctum:prune-expired` daily) |
| Health | `GET /api/v1/health`: public, throttled, no DB access, fixed body `{"status":"ok","service":"one-more-rep"}` |
| Proxies, hosts, CORS | `TRUSTED_PROXIES` / `TRUSTED_HOSTS` env (config/security.php); CORS empty by default (mobile plus same-origin dashboards need none) |
| Production-only behaviour | HSTS on secure production requests; Ollama refused unless private in production; activation-code pepper required; lazy-loading guard off |
| Uploads | Exercise images go to the public disk; knowledge documents and legacy payment evidence go to the local disk. All of these are **ephemeral on Render** (see free-tier-limitations.md) |
| Email verification | Required for coach/trainee feature routes (`verified` middleware), so staging needs a working mail transport |
| Existing deploy material | `deploy/staging/*` and `docs/release/STAGING_RUNBOOK.md` target a **VPS** (nginx, systemd, cron). No Docker or Render configuration existed |
| Doc bug found | `deploy/staging/staging.env.example` uses `CSP_MODE`, but the config reads `SECURITY_CSP_MODE` |

## 3. Flutter

| Item | Verified fact |
|---|---|
| Toolchain | Flutter 3.47.8 stable |
| App version | 1.0.0+1; Android id `com.onemorerep.mobile`; iOS bundle id `com.onemorerep.mobile`, deployment target 15.0 |
| Environment mechanism | Compile-time `--dart-define=API_BASE_URL` (plus TERMS_URL, PRIVACY_URL and timeouts) in `lib/core/app_config.dart`. Release builds refuse a non-https URL. **No code change is needed for staging**: the staging URL is a build input |
| Release tooling | `mobile/scripts/release/build-release.ps1` (signed APK + AAB, pinned upload certificate, verification) |
| Screens / tests | 47 `*_screen.dart` files, 67 test files |
| Dependencies | http, intl, shared_preferences, flutter_secure_storage, phosphor_flutter, connectivity_plus, url_launcher, flutter_timezone (no Firebase, no push notifications) |
| iOS project | `ios/` exists (Runner, xcworkspace); no Podfile committed (Flutter generates it); no signing assets in the repo |

## 4. Previous QA (re-checked where it matters)

| Source | Status carried forward |
|---|---|
| `docs/qa/full-system/FINAL_RELEASE_QA_CHECKPOINT.md` | Fresh signed release (APK sha256 `6f54b81f…`) installed on the Redmi Note 9 Pro and passed the connectivity gate through a temporary tunnel (now stopped). Device UI QA was interrupted by MIUI USB ADB drops |
| Live API E2E (f1120 r2) | 45/45 against the local backend |
| Fixed during that QA | P2 `/admin/payments` HTTP 500 for `fully_discounted` (badge map); regression test `AdminPaymentListStatusesTest` |
| Open P3 | Multi-item food parse loses one quantity; Connection Lost screen says "No internet connection" while online; placeholder Terms/Privacy URLs; Ollama cold-start timeout without the scheduler; email links are http behind a proxy unless `TRUSTED_PROXIES` is set |
| Not completed | The final backend/PG regression after the P2 fix never finished; rerun in this mission (`evidence/R01`, `R02`) |

## 5. Risks identified before deployment

1. **Hosted runtime is new.** Docker/Apache/PHP 8.5 on Render was never built locally (no Docker on this laptop); the first Render build is the test.
2. **No shell on Render free.** Super admin and catalogs must be bootstrapped from the owner's machine against Neon (`deploy/render/seed-staging.ps1`, masked input).
3. **Mail.** Verification and reset need SMTP; a sandbox inbox (Mailtrap Email Testing) avoids delivering real mail.
4. **AI.** Ollama is local-only and must not be exposed; staging runs with AI disabled (503 `ai_unavailable`).
5. **Free-tier sleep.** A 15-minute idle spin-down stops the in-container queue worker and scheduler, so checkout expiry and the webhook retry sweeps run only while the service is awake.
6. **Foods.** No USDA export locally, so the staging food catalog is empty until the owner downloads Foundation Foods.
7. **Physical Android over USB** has been unstable on MIUI (adbd drops).
