# One More Rep: production deployment runbook (Release 1.0)

This runbook takes a clean server to a running production backend. Nothing in it has been executed against production. It complements `PRODUCTION_READINESS.md` (the environment matrix, the backup/restore drill, rollback and incident basics) and `docs/release/ANDROID_RELEASE_CHECKLIST.md` (the mobile build).

**Never commit secrets.** All values below go into the server's own `.env`, which is never copied from a developer machine and never placed in the repository or the Flutter app.

## 1. Target architecture

```
Flutter app ──HTTPS──> nginx (TLS) ──> PHP-FPM (Laravel API + dashboards)
                                         │
                                         ├── PostgreSQL 18 (private)
                                         ├── queue worker (database queue)
                                         ├── scheduler (cron, every minute)
                                         └── Ollama (PRIVATE network only: qwen2.5:3b, bge-m3)
```

- **Ollama is never exposed publicly.** It listens on loopback or a private interface only. `AiProviderFactory` refuses a public `OLLAMA_BASE_URL` in production and disables AI if one is set; for a Docker service name, list it in `OLLAMA_ALLOWED_HOSTS`.
- **A GPU host is recommended.** On a laptop-class CPU, food parsing takes about 13–26 s and chat about 20 s.
- **The Flutter app only talks to Laravel** over HTTPS. Release builds are https-only.

## 2. Server prerequisites

| Component | Version / note |
|---|---|
| PHP | 8.5 with pdo_pgsql, mbstring, intl, openssl, fileinfo, zip, bcmath (GD is optional; not needed by the code paths in use) |
| Composer | 2.x |
| PostgreSQL | 18, with the `pg_trgm` extension available (used by food search). pgvector is NOT required. |
| Web server | nginx, PHP-FPM, TLS certificate (e.g. Let's Encrypt) |
| Ollama | latest stable; `ollama pull qwen2.5:3b` and `ollama pull bge-m3`; RAM ≥ 8 GB free for both models (they are loaded one at a time) |
| Process supervisor | systemd or supervisord for the queue worker |

## 3. Database
1. Create a dedicated role and database. The role needs `CREATE` on the database. Its first migration runs `CREATE EXTENSION IF NOT EXISTS pg_trgm`, so either a superuser pre-creates the extension or the role must be allowed to.
2. Backups:
   - schedule nightly `pg_dump -Fc` with off-site copies;
   - run the restore drill in `PRODUCTION_READINESS.md` before go-live;
   - take a backup immediately before every migration.

## 4. Environment (`.env` on the server)

Start from `docs/operations/env.production.template`, which holds placeholders only and lists every value that differs from development. The full variable list is in `backend/.env.example`. At least set:

| Variable | Production value |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | `https://<your domain>` |
| `APP_KEY` | `php artisan key:generate` once; keep it safe. Rotating needs `APP_PREVIOUS_KEYS`. |
| `DB_*` | dedicated role, password from your secret store |
| `QUEUE_CONNECTION` / `CACHE_STORE` / `SESSION_DRIVER` | `database` / `database` / `database` (or redis if provisioned) |
| `SESSION_SECURE_COOKIE` | `true` |
| `TRUSTED_PROXIES` / `TRUSTED_HOSTS` | the explicit proxy list / your domain |
| `ACTIVATION_CODE_PEPPER` | a long random secret; never change it after codes are issued |
| `MAIL_*` | your SMTP provider (password reset and email verification) |
| `LOG_LEVEL` | `warning` (no PII or secrets are logged by design) |
| `AI_PROVIDER` | `ollama` |
| `OLLAMA_BASE_URL` | the private URL, e.g. `http://127.0.0.1:11434` or `http://ollama:11434` |
| `OLLAMA_ALLOWED_HOSTS` | only if a private hostname is used, e.g. `ollama` |
| `OLLAMA_MODEL` / `OLLAMA_EMBED_MODEL` | `qwen2.5:3b` / `bge-m3` |
| `OLLAMA_TIMEOUT` | 45 on CPU; it can be lowered on a GPU host |
| `AI_CLASSIFIER_TIMEOUT` | default 10 s. On a CPU host, a **cold** model load (qwen2.5:3b after bge-m3 was used) can exceed it, and the first chat then returns a clean 502 "AI unavailable". This was observed in the live knowledge test of 2026-11-10; the immediate retry succeeded. Keep the models warm (section 8) or raise this to about 30 on CPU. |
| `AI_KNOWLEDGE_ENABLED` | `true` |
| `ACTIVATION_GATE_ENABLED`, `SUBSCRIPTIONS_ENFORCE` | `true` (product rules) |
| `DEV_*` | **leave empty** (developer provisioning only) |
| Unused paid providers (`GROQ_API_KEY`, `GEMINI_API_KEY`) | **leave empty** (owner decision O: no paid AI APIs) |

Then run `php artisan app:production-check`. It must pass before go-live.

## 5. First deploy
```bash
git clone <repo> /srv/onemorerep && cd /srv/onemorerep/backend
composer install --no-dev --optimize-autoloader
cp .env.example .env    # then fill in section 4 values with an editor; never commit this file
php artisan key:generate
php artisan migrate --force          # take a backup first on any non-empty database
php artisan storage:link
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan app:production-check
php artisan user:create-super-admin  # interactive; the password is never passed as an argument
```

## 6. Data loading (one-time, all idempotent, each with a dry run first)

Each step needs a backup first, then `<command>` without `--apply` (the dry run), reviewing its counts, then the same command with `--apply`.

1. **USDA Foundation Foods** (approved dataset): download `FoodData_Central_foundation_food_json_2026-10-29.zip` from https://fdc.nal.usda.gov/download-datasets/, verify the ZIP, extract it, then run:
   ```bash
   php artisan foods:import-usda <path>/FoodData_Central_foundation_food_json_2026-10-29.json --negative-carbs-as-zero          # dry run
   php artisan foods:import-usda <path>/FoodData_Central_foundation_food_json_2026-10-29.json --negative-carbs-as-zero --apply
   ```
   Expected: 424 read, 374 imported, 50 skipped (no energy in the source), 10 carbohydrate values adjusted to 0 and documented. **Do not use SR Legacy.**
2. **Curated Arabic and Egyptian aliases:** they go in as pending.
   ```bash
   php artisan foods:import-aliases database/data/food_aliases_ar.csv            # dry run
   php artisan foods:import-aliases database/data/food_aliases_ar.csv --apply
   ```
3. **Alias review decisions:** rule V1, 165 approved names and 29 pending with reasons. The reviewer must be an active Super Admin.
   ```bash
   php artisan foods:review-aliases database/data/food_aliases_ar_review.csv --reviewer=<super admin id>          # dry run
   php artisan foods:review-aliases database/data/food_aliases_ar_review.csv --reviewer=<super admin id> --apply
   ```
   The remaining pending names are reviewed at `/admin/food-aliases`.
4. **FNDDS** (cooked staples and Middle-Eastern dishes): **only after owner approval.** The import refuses `--apply` without `--approved-dataset=fndds`. See `docs/architecture/FOOD_DATABASE.md`.
5. **Exercise catalog** (the 163 names) and backfills: see `FINAL_RELEASE_REPORT_2026-11-05.md`, owner actions 2–3.

## 7. Background processes

**Scheduler.** It runs every minute and drives these jobs: `schedule:mark-missed` (hourly), `subscriptions:sync-status` (hourly), `activation-codes:sweep-expired` (hourly), `ai:sweep-plan-requests` (every 5 minutes), `sanctum:prune-expired` (daily), and `ai:warm-model` (every 4 minutes, only with `AI_WARMUP_ENABLED=true`). The cron entry:

```
* * * * * cd /srv/onemorerep/backend && php artisan schedule:run >> /dev/null 2>&1
```

**Queue worker.** It does knowledge-base indexing, in time-boxed slices. The timeout must stay below the database queue's `retry_after` (90 s). Example systemd unit:

```ini
[Service]
WorkingDirectory=/srv/onemorerep/backend
ExecStart=/usr/bin/php artisan queue:work --timeout=85 --tries=5 --sleep=3
Restart=always
User=www-data
```

**AI plan worker** (only when `AI_PROVIDER` is set). It needs Linux and pcntl, and runs one process per Ollama host:

```ini
[Service]
WorkingDirectory=/srv/onemorerep/backend
ExecStart=/usr/bin/php artisan queue:work database-ai --queue=ai --timeout=600 --tries=2 --sleep=2 --max-time=3600
Restart=always
User=www-data
```

`DB_AI_QUEUE_RETRY_AFTER` (660) must stay above `AI_PLAN_JOB_TIMEOUT` (600). `SESSION_DRIVER=database` is required so account deletion also revokes browser sessions.

After each deploy, run `php artisan queue:restart`. To re-queue any document stuck in `indexing`, run `php artisan knowledge:resume-indexing`.

## 8. Ollama (private)
```bash
ollama pull qwen2.5:3b && ollama pull bge-m3
```
- Keep the default bind (127.0.0.1:11434), or bind to a private interface only.
- **Never** set `OLLAMA_HOST=0.0.0.0` on a host with a public interface.
- Firewall: deny 11434 from the internet.
- **Keep both models loaded (CPU hosts).** Set `OLLAMA_KEEP_ALIVE=24h` in the Ollama service environment (the `ollama serve` process, not Laravel), and make sure there's RAM for both qwen2.5:3b and bge-m3. Without this, the first request after an idle period pays the model load time.

## 9. nginx (essentials)
- Serve `backend/public` only; deny dotfiles.
- `client_max_body_size 25m` covers evidence uploads (5 MB) and knowledge documents (20 MB).
- Apply the security headers from `PRODUCTION_READINESS.md` for `/storage`.
- Redirect HTTP to HTTPS, and enable HSTS once TLS is verified.

## 10. Go-live verification (no test data in production)
1. `GET https://<domain>/api/v1/health` returns `{"status":"ok","service":"one-more-rep","api":"v1"}` with `Cache-Control: no-store`.
2. `php artisan app:production-check` passes. It includes the session-driver warning and the check that BCRYPT_ROUNDS matches the dummy-hash cost.
2a. `GET https://<domain>/account/delete` loads. Enter that URL in the Play Console Data safety form as the account-deletion link.
3. The Super Admin can log in to the dashboard. Create a plan with payment instructions, then generate one activation code batch.
4. On a real phone with the signed release APK: register, verify email, redeem a code, log a food manually, try "Describe with Spartan AI", and confirm.
5. Spartan chat answers. With no approved knowledge documents it reports `no_approved_source`. That's correct, not an error.

## 11. Updates and rollback
Each update:
1. Back up.
2. `git pull`, then `composer install --no-dev`. CI (`.github/workflows/ci.yml`) must be green on the commit: composer audit, Pint, PHPStan, PHPUnit, the PostgreSQL integration suite, and Flutter format, analyze and test.
3. `php artisan migrate --force`.
4. `php artisan config:cache route:cache view:cache`.
5. `php artisan queue:restart`.

To roll back: restore the previous release directory and, if a migration was applied, restore the pre-deploy backup. Every migration in this project has a guarded `down()` that refuses to drop data-bearing tables, so restoring from the backup is the supported path. See `PRODUCTION_READINESS.md`, "Rollback".
