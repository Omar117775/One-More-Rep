# Production readiness (M12)

Application-level hardening only. Hosting, vendor and CI choices need owner approval.
Run `php artisan app:production-check` after every deploy; it is read-only, prints PASS/WARN/FAIL and never prints secret values (non-zero exit on FAIL).

## Environment matrix

| Variable | Production | Notes |
|---|---|---|
| APP_ENV / APP_DEBUG | `production` / `false` | |
| APP_KEY | set | Never rotate without a plan (encrypted data, sessions). |
| APP_URL | `https://...` | Used for reset links (not the Host header). |
| TRUSTED_PROXIES | explicit LB IPs/CIDRs. `*` only if the app is reachable solely via the LB (production-check WARNs/FAILs on `*`) | Read via `config/security.php` at request time (safe with `config:cache`). Unset = X-Forwarded-* ignored. Required for correct per-IP rate limits behind a proxy (login, password reset, **registration** `register` limiter, activation redeem). Without it every client shares the proxy's address, so the 5/hour registration limit would lock all users out together; with `*`, a client can spoof X-Forwarded-For and evade it. `app:production-check` FAILs on a wildcard or empty list. With `*`, any direct client can spoof X-Forwarded-For and evade per-IP limits. |
| TRUSTED_HOSTS | exact hostnames, comma list | Unset = no host restriction (production-check WARNs). Not applied in local/test environments. A request with any other Host gets 400, except `GET`/`HEAD /api/v1/health` (fixed body): platform health checkers call the container by an internal Host (for example `localhost:10000`), and Laravel resolves the Host on every request. |
| SECURITY_CSP_MODE | `enforce` | `report-only` / `off` for debugging (production-check WARNs when not enforce). Nonce-based, no `unsafe-inline`; inline event handlers and `javascript:` URLs are forbidden (guard test). |
| SECURITY_CSP_REPORT_URI | unset | Optional violation report endpoint, appended as `report-uri`. |
| SECURITY_HSTS_INCLUDE_SUBDOMAINS | `false` | HSTS is sent only on secure production requests. Enable `includeSubDomains` only when every subdomain is HTTPS-only; it is hard to undo once browsers cache it. |
| ACTIVATION_CODE_PEPPER | random 32+ bytes | Changing it invalidates unredeemed codes. |
| SUBSCRIPTIONS_ENFORCE | `true` | |
| SESSION_SECURE_COOKIE | `true` (default in production when unset) | Also SESSION_HTTP_ONLY=true, SESSION_SAME_SITE=lax. |
| SANCTUM_EXPIRATION | minutes, default 10080 (7 days) | Changing it never revokes tokens by itself; tokens older than the value stop working. Expired rows are pruned daily. |
| MAIL_MAILER | real transport (not log/array) | |
| QUEUE_CONNECTION | `database` or `redis` | `sync` only warns. |
| LOG_LEVEL | `warning` or higher | Never `debug` in production. |
| DB_* | PostgreSQL credentials | Secrets live only in the host environment. |

Response caching: every API response and every authenticated web response is sent with `Cache-Control: no-store, private`. Security headers apply globally (web, api, 404/error pages); error pages live in `resources/views/errors/` and carry the CSP nonce.

## APP_KEY and plan activation codes

Unused plan activation codes keep a Laravel-encrypted copy of the code (`activation_codes.code_encrypted`) so an admin can view and export it. It is decrypted with `APP_KEY`. If `APP_KEY` is rotated, put the old key in `APP_PREVIOUS_KEYS` (comma separated) until every unused code is redeemed, revoked or expired; otherwise those codes can no longer be viewed or exported. The export skips rows it cannot decrypt, and reports their number in the audit log (`undecryptable_count`) and as a warning in the application log. Redemption does not depend on `APP_KEY` (it uses the HMAC hash and `ACTIVATION_CODE_PEPPER`).

## Required cron and workers

- **Cron, every minute:** `* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1`. It drives (`routes/console.php`):
  - `schedule:mark-missed` (hourly);
  - `subscriptions:sync-status` (hourly);
  - `activation-codes:sweep-expired` (hourly);
  - `payments:expire-checkouts` (every 5 minutes) and `payments:process-gateway-events` (every minute; retries stored Paymob callbacks);
  - `ai:sweep-plan-requests` (every 5 minutes);
  - `sanctum:prune-expired` (daily);
  - `ai:warm-model` (every 4 minutes, only when `AI_WARMUP_ENABLED=true`).

  Without cron, missed workouts and subscription statuses go stale (access is still computed from timestamps), and stale AI plan requests are never failed.
- **Default queue worker** (if QUEUE_CONNECTION is not sync): supervised `php artisan queue:work --tries=3 --max-time=3600`.
- **AI plan worker** (only when AI is enabled): Linux with pcntl, supervised, one per Ollama host. Run `php artisan queue:work database-ai --queue=ai --timeout=600 --tries=2 --sleep=2 --max-time=3600`. `DB_AI_QUEUE_RETRY_AFTER` (660) must stay above `AI_PLAN_JOB_TIMEOUT` (600).
- **Knowledge indexing** runs on the default worker with `--timeout=85`, below the database queue's `retry_after` of 90.
- **Restart all workers on deploy** with `php artisan queue:restart`.
- **Shared cache:** `CACHE_STORE` must be `database` or `redis` (rate limits, AI cancel markers). `app:production-check` now FAILS on `array`, `null` and `file` (PM-10): per-IP and per-account limiters (login, voucher guesses, checkout) and the voucher distinct-account counter must be seen by every API instance and worker.
- **Trusted proxies:** `TRUSTED_PROXIES` must be an explicit IP/CIDR list (the check fails when empty, `*` or `**`); behind a load balancer every client would otherwise share one IP and the per-IP limits would be wrong.
- **Legacy flags (PM-12):** `LEGACY_MANUAL_PAYMENTS_ENABLED` and `LEGACY_CODE_ISSUANCE_ENABLED` must be `false` in production; `app:production-check` FAILS when either is true.
- **Payments:** run `php artisan payments:reconcile` daily (exit 1 = needs attention). Refund endpoints answer 503 `payments_unavailable` until the Paymob credentials are set.
- **Template:** `backend/.env.example` lists every setting with placeholders only. No hosting provider is configured yet; production values are chosen when hosting is purchased.

## Uploaded exercise images (`/storage`)

- Run `php artisan storage:link` once per environment (owner step).
- At the web server, serve `/storage/*` with `X-Content-Type-Options: nosniff` and `Content-Security-Policy: default-src 'none'` so an uploaded file can never run as script or be sniffed into another type.
- Uploads are re-written server-side without EXIF/GPS/XMP/IPTC metadata (JPEG, PNG, WebP only).

## Request body size (reverse proxy)

Nutrition plan writes accept a whole nested tree (max 300 items; a realistic payload is well under 100 KB) and are rate limited per user (`nutrition-writes`: 30/min, 300/day). PHP and Laravel do not cap JSON body size themselves, so set a limit at the proxy: nginx `client_max_body_size 1m;` for `/api/` (keep the larger limit only on the image-upload and payment-evidence routes), or the equivalent in your load balancer. Requests above the limit should be rejected with 413 before reaching PHP.

## PHP runtime (`php.ini`)

Required on every production PHP runtime (PHP-FPM pool and CLI used by workers):

- `expose_php = Off`. With the default `On`, PHP adds `X-Powered-By: PHP/<version>` to every response, which discloses the exact runtime version (found by QA on 2026-11-17, QA-1117-05). The application does not strip this header; it is a server setting.
- Verify after deploy: `curl -sI https://<api-host>/api/v1/health | grep -i x-powered-by` must print nothing. If a reverse proxy is in front, it may also drop the header (nginx `fastcgi_hide_header X-Powered-By;` or `proxy_hide_header X-Powered-By;`), but `expose_php = Off` remains the requirement.
- This repository does not ship or change production `php.ini`; the owner applies it on the host.

## Deploy checklist

1. `composer install --no-dev --optimize-autoloader`
2. Review pending migrations (owner approves), then `php artisan migrate --force`
3. `php artisan config:cache`, `route:cache`, `view:cache`
4. `php artisan queue:restart`
5. `php artisan app:production-check` must exit 0.
6. Confirm `expose_php = Off` (no `X-Powered-By` header; see "PHP runtime" above).
7. `CORS_ALLOWED_ORIGINS` is empty or lists exact https origins only (never `*`; `app:production-check` fails on a wildcard). The mobile app and the same-origin dashboards need no CORS.
8. Cron runs `php artisan schedule:run` every minute and a queue worker is supervised: see `docs/operations/SCHEDULER_AND_WORKERS.md`.

## Backup and restore drill

Back up both the database and the private disk (`storage/app/private`, payment evidence).

- Backup: `pg_dump --format=custom --no-owner -f omr_$(date +%F).dump "$DATABASE_URL"` and `tar czf evidence_$(date +%F).tgz storage/app/private`. Encrypt and copy off-host.
- Drill (monthly, on a scratch database, never on production): `createdb omr_restore && pg_restore --no-owner -d omr_restore omr_YYYY-MM-DD.dump`, extract the evidence archive to a scratch directory, point a staging copy of the app at both, log in, open a payment with evidence, run `app:production-check`. Record the time taken (RTO) and the age of the backup (RPO).

## Rollback

- Code: redeploy the previous release, then `config:cache` and `queue:restart`.
- Schema: migrations must be additive; prefer a forward fix. Restore from backup only as a last resort, after owner approval.
- Config: keep the previous environment values; the production check shows what regressed.

## Monitoring and error tracking (preparation; nothing provisioned)

| What | Option | Owner step |
|---|---|---|
| Uptime | An external HTTP check on `GET /up` (Laravel health route) and `GET /api/v1/health`, every 1–5 minutes | Create an account with a monitoring provider and add both URLs |
| Errors | Sentry for Laravel (`sentry/sentry-laravel`) or another error tracker. **Not installed** (no new dependency without the owner's choice of provider). When installed: set `send_default_pii=false`, scrub `Authorization`, `password`, `token`, `code` and `evidence` fields, and exclude request bodies on `/auth/*`, `/payments*`, `/activation*` and `/account/delete` | Choose a provider, then approve the dependency |
| Logs | `LOG_STACK=daily`, `LOG_LEVEL=warning`, `LOG_DAILY_DAYS=14` (template). Ship to the host's log service if one is available. Never log request bodies | Configure on the host |
| Queues | Alert when `failed_jobs` grows, or when the `ai` queue is older than 15 minutes (`php artisan queue:monitor database-ai:ai --max=20`, scheduled once a worker exists) | After the worker exists |
| Database | Alert on disk use above 80 % and on backup job failure | Hosting provider |

## Incident basics

1. Contain: disable the affected feature or enable maintenance mode (`php artisan down`).
2. Credentials suspected leaked: rotate the DB password and ACTIVATION_CODE_PEPPER (invalidates unredeemed codes; reissue), and revoke Sanctum tokens for affected users.
3. Preserve logs and `audit_logs`; do not edit them.
4. Check `audit_logs` for admin actions and payment approvals in the window.
5. Notify the owner; record a timeline and follow-ups in `docs/security/`.

Logs must never contain passwords, tokens, activation codes, payment evidence paths or Authorization headers. A test scans `app/` for `Log::` calls referencing request or secret data.

## Queued jobs and PII (P2-B review, 2026-11-04)
Payment, receipt, activation code, evidence and other PII writes must **not** run in queued jobs, listeners or deferred closures that can fail with the payload attached: `failed_jobs` stores the serialized job and the raw exception (including SQL bindings and mail recipients), and the application cannot scrub it. Today only password-reset and verification mails are deferred (`defer()`, which has no failed-job table). When a queue is introduced (post-AI, owner: mail provider), jobs must carry ids only, catch their own exceptions and log class names only, and `failed_jobs` must be treated as sensitive (restricted access, short retention).

