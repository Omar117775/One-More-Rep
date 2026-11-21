# Staging runbook (HTTPS + Paymob Sandbox)

Prepared 2026-11-19 (run PR-20261119-1826). **Status: prepared, not deployed.** No domain, host or Paymob credentials exist yet; nothing here has been executed against a real server. Files: `deploy/staging/` (`staging.env.example`, `nginx-one-more-rep-staging.conf`, `systemd-omr-queue.service`, `cron-omr`, `deploy.sh`, `backup.sh`).

## 1. Owner inputs (none may be invented)

| Input | Where the owner gets it | Goes to |
|---|---|---|
| Staging host name, e.g. `api-staging.<your-domain>` | Your DNS provider: create an A/AAAA record to the server | `APP_URL`, `TRUSTED_HOSTS`, nginx `server_name`, Paymob callback URLs, release `-ApiBaseUrl` |
| Linux server (Ubuntu 24.04 LTS or similar, 2 vCPU, 4 GB RAM) with SSH | Any VPS/cloud provider | deployment |
| TLS certificate | `certbot --nginx -d <host>` (Let's Encrypt) on the server | nginx |
| Staging PostgreSQL 18 database + least-privilege role | Created on the server (§3); never a production database | `DB_*` |
| SMTP account for a staging mailbox | Your mail provider | `MAIL_*` |
| Paymob **Sandbox** keys | Paymob dashboard, **Test mode**: Settings → Account Info (Secret key, Public key, HMAC secret); Developers → Payment Integrations (card and wallet integration ids) | `PAYMOB_*` on the server only |
| Terms and Privacy URLs (public https) | Your website | release `-TermsUrl`, `-PrivacyUrl` |

## 2. Secure credential handling

- Type secrets only into `backend/.env` **on the staging server** (for example `sudo -u www-data nano /var/www/one-more-rep/backend/.env`), file mode `600`, owner `www-data`. Never paste them into chat, tickets, reports, screenshots, Flutter code, Android resources or Git.
- Sandbox keys only on staging. Live keys exist only on production and only after separate approval.
- Verify presence without printing values: `php artisan tinker --execute="echo json_encode(array_map(fn(\$k)=>filled(config(\"paymob.\$k\")), ['secret_key','public_key','hmac_secret','card_integration_id']));"` (owner-run on staging).

## 3. Server setup (owner or operator, once)

1. Packages: nginx, PHP 8.5 FPM with `pdo_pgsql intl mbstring gd xml curl zip bcmath`, Composer, PostgreSQL 18, certbot, git. `php.ini`: `expose_php = Off`.
2. Database: `CREATE ROLE omr_staging_app LOGIN PASSWORD '<…>'; CREATE DATABASE one_more_rep_staging OWNER omr_staging_app;` (no superuser, no access to other databases).
3. Code at `/var/www/one-more-rep` (repository checkout), `storage/` and `bootstrap/cache/` owned by `www-data`, mode 775; everything else read-only for `www-data`.
4. Copy `deploy/staging/staging.env.example` to `backend/.env`, fill the `<…>` values, `php artisan key:generate`.
5. nginx: install `deploy/staging/nginx-one-more-rep-staging.conf`, run certbot, reload.
6. Queue worker: install `deploy/staging/systemd-omr-queue.service`, `systemctl enable --now omr-queue`.
7. Scheduler and backups: install `deploy/staging/cron-omr` as `/etc/cron.d/omr`.
8. Deploy: `bash deploy/staging/deploy.sh` (refuses unless `APP_ENV=staging`; shows `migrate --pretend`, asks for `APPLY`, backs up first, ends with `app:production-check`).
9. Paymob dashboard (Test mode): set the transaction processed callback to `https://<host>/api/v1/webhooks/paymob` and the response/redirect URL to `https://<host>/payments/paymob/return` (the backend also sends both per intention).
10. QA accounts on staging: create the super admin with the owner's admin onboarding procedure (the `dev:provision-*` commands refuse non-local environments by design); create coaches and vouchers through the admin dashboard; trainees self-register.

## 4. Smoke checks after deploy

`curl -sI https://<host>/up` (200, HSTS, no `X-Powered-By`); `curl -s https://<host>/api/v1/health`; `php artisan app:production-check` exit 0; `php artisan schedule:list`; `systemctl status omr-queue`; `php artisan payments:reconcile` exit 0.

## 5. Paymob Sandbox test matrix (run on staging; record results in the QA report)

| # | Scenario | How | Expected |
|---|---|---|---|
| 1 | Visa success | Paymob test Visa card (from the Paymob test-card page) | payment `paid`, receipt, subscription active, one event `applied` |
| 2 | Mastercard success | test Mastercard | same |
| 3 | Declined card | Paymob decline test card | stays `pending` (`last_attempt_declined`), voucher still reserved |
| 4 | Decline then success in the same checkout | retry with a success card | `paid` once |
| 5 | Cancel on the Paymob page | close/cancel | stays `pending` until expiry or user cancel; then `expired`/`canceled`, voucher released |
| 6 | Pending (wallet/async) | Vodafone Cash sandbox wallet (if enabled) | `pending` until the callback, then `paid` |
| 7 | Duplicate callback | Paymob dashboard "resend callback" | `duplicate`, no second activation |
| 8 | Invalid HMAC | `curl -X POST "https://<host>/api/v1/webhooks/paymob?hmac=bad" -d '{}'` | 403, no change |
| 9 | Expired checkout | wait > `PAYMOB_CHECKOUT_TTL_MINUTES` | `expired`, voucher released, replay key returns `expired` |
| 10 | Amount/currency mismatch | covered by automated tests (cannot be forged with a valid signature) | rejected |
| 11 | Refund full / partial / void | admin dashboard payment page | refund `pending` then `succeeded` only after the Paymob callback; full refund cancels access |
| 12 | 100 % voucher | trainee checkout with a 100 % voucher | `fully_discounted`, **no request to Paymob** (no intention in the Paymob dashboard) |
| 13 | Early callback | (if observed) | event stored `retry`, processed by `payments:process-gateway-events` |

Confirm and record: Unified Checkout URL shape, `hmac` delivered as a query parameter on the POST callback, nested HMAC field paths, refund/void endpoint and auth behaviour, wallet availability.

### Payment after the user canceled a checkout (PM-08 follow-up)

Canceling a checkout in the app closes the payment and releases the voucher, but it does not cancel the Paymob intention. If the
customer still pays in the already open hosted page, the callback is recorded and audited `payment.gateway_late_success`, nothing is
delivered, and `php artisan payments:reconcile` lists it ("Late or duplicate successful transactions"). Refund that transaction from
the Paymob dashboard. UNVERIFIED: whether Paymob exposes an intention cancel call; if it does, add it best-effort on cancel.
Stuck refunds (`requested` / `pending` past the grace period) are closed as failed with the admin "Resolve as failed" action after
checking the Paymob dashboard.
