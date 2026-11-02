# Production readiness (M12)

Application-level hardening only. Hosting, vendor and CI choices need owner approval.
Run `php artisan app:production-check` after every deploy; it is read-only, prints PASS/WARN/FAIL and never prints secret values (non-zero exit on FAIL).

## Environment matrix

| Variable | Production | Notes |
|---|---|---|
| APP_ENV / APP_DEBUG | `production` / `false` | |
| APP_KEY | set | Never rotate without a plan (encrypted data, sessions). |
| APP_URL | `https://...` | Used for reset links (not the Host header). |
| TRUSTED_PROXIES | explicit LB IPs/CIDRs. `*` only if the app is reachable solely via the LB (production-check WARNs/FAILs on `*`) | Read via `config/security.php` at request time (safe with `config:cache`). Unset = X-Forwarded-* ignored. Required for correct per-IP rate limits behind a proxy (login, activation redeem). With `*`, any direct client can spoof X-Forwarded-For and evade per-IP limits. |
| TRUSTED_HOSTS | exact hostnames, comma list | Unset = no host restriction (production-check WARNs). Not applied in local/test environments. |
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

## Required cron and workers

- Cron, every minute: `* * * * * cd /path/to/backend && php artisan schedule:run >> /dev/null 2>&1`.
  It drives `schedule:mark-missed` (hourly), `subscriptions:sync-status` (hourly) and `sanctum:prune-expired` (daily). Without it, missed workouts and subscription statuses go stale (access is still computed from timestamps).
- Queue worker (if QUEUE_CONNECTION is not sync): supervised `php artisan queue:work --tries=3 --max-time=3600`; restart on deploy with `php artisan queue:restart`.

## Deploy checklist

1. `composer install --no-dev --optimize-autoloader`
2. Review pending migrations (owner approves), then `php artisan migrate --force`
3. `php artisan config:cache`, `route:cache`, `view:cache`
4. `php artisan queue:restart`
5. `php artisan app:production-check` must exit 0.

## Backup and restore drill

Back up both the database and the private disk (`storage/app/private`, payment evidence).

- Backup: `pg_dump --format=custom --no-owner -f omr_$(date +%F).dump "$DATABASE_URL"` and `tar czf evidence_$(date +%F).tgz storage/app/private`. Encrypt and copy off-host.
- Drill (monthly, on a scratch database, never on production): `createdb omr_restore && pg_restore --no-owner -d omr_restore omr_YYYY-MM-DD.dump`, extract the evidence archive to a scratch directory, point a staging copy of the app at both, log in, open a payment with evidence, run `app:production-check`. Record the time taken (RTO) and the age of the backup (RPO).

## Rollback

- Code: redeploy the previous release, then `config:cache` and `queue:restart`.
- Schema: migrations must be additive; prefer a forward fix. Restore from backup only as a last resort, after owner approval.
- Config: keep the previous environment values; the production check shows what regressed.

## Incident basics

1. Contain: disable the affected feature or enable maintenance mode (`php artisan down`).
2. Credentials suspected leaked: rotate the DB password and ACTIVATION_CODE_PEPPER (invalidates unredeemed codes; reissue), and revoke Sanctum tokens for affected users.
3. Preserve logs and `audit_logs`; do not edit them.
4. Check `audit_logs` for admin actions and payment approvals in the window.
5. Notify the owner; record a timeline and follow-ups in `docs/security/`.

Logs must never contain passwords, tokens, activation codes, payment evidence paths or Authorization headers. A test scans `app/` for `Log::` calls referencing request or secret data.
