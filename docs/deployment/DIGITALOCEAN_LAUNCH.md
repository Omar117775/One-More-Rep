# Launch deployment: DigitalOcean FRA1 (one droplet) + Cloudflare

Owner decision 2026-12-02. This is the plan for moving from the Render + Neon test environment
(`RENDER_NEON_TESTING.md`) to production at launch. Every step that creates resources, costs money, changes DNS or
touches the production database needs the owner's explicit approval at the time.

## Target

| Part | Choice |
|---|---|
| Server | 1 × **Basic droplet, 4 GB RAM / 2 vCPU**, region **FRA1** (Frankfurt), Ubuntu 24.04 LTS |
| App | The **same Docker image** as on Render (`backend/Dockerfile`, FrankenPHP), started with Docker Compose |
| Database | **PostgreSQL 17 on the same droplet** (container with a named volume, bound to 127.0.0.1 / the Docker network only) |
| Cache / queue / sessions | **Redis on the same droplet** (container, no public port, password set) |
| Workers | Queue worker + scheduler as separate containers of the same image (or Supervisor + cron, see below) |
| Edge | **Cloudflare** DNS proxy (orange cloud), SSL mode **Full (strict)**, origin certificate on the droplet |
| Backups | DigitalOcean droplet backups **plus** daily `pg_dump` copied off the droplet |

Approximate cost (check https://www.digitalocean.com/pricing/droplets before ordering):
- the droplet itself is about **$24/month**;
- weekly droplet backups add 20 % (about $4.80); daily backups add 30 %;
- off-site dump storage (for example DigitalOcean Spaces, from $5/month) is optional;
- Cloudflare Free plan: $0.

## 1. Before the move (on the test environment)

- [ ] All pending migrations reviewed and approved. Test them on a copy of the Neon data, never on production first.
- [ ] `php artisan app:production-check` passes with production values. It fails on `PAYMENTS_GATEWAY=mock`, debug mode, http `APP_URL`, legacy flags on, a missing `ACTIVATION_CODE_PEPPER`, and more.
- [ ] Decide the payment provider. **`PAYMENTS_GATEWAY=mock` must never reach production.**
  - Until a real provider is approved and implemented behind `PaymentGateway`, use `PAYMENTS_GATEWAY=none`: only 100 % vouchers activate.
  - Paid digital subscriptions sold inside the store apps also need Apple/Google billing (`docs/release/STORE_COMPLIANCE_REPORT.md`).
- [ ] xAI production key with prepaid credits and a spend limit; data sharing **off** in the xAI console; Groq fallback key with Zero Data Retention.
- [ ] Domain bought and added to Cloudflare (for example `api.onemorerep.app`, `dashboard.onemorerep.app`).

## 2. Create and harden the droplet (owner approval: creates a paid resource)

1. Create the droplet: FRA1, Basic 4 GB, Ubuntu 24.04, **SSH key only** (no password), enable **Backups** and **Monitoring**.
2. Create a DigitalOcean **Cloud Firewall**:
   - inbound 22 from your IP only;
   - inbound 80/443 only from Cloudflare IP ranges (https://www.cloudflare.com/ips/);
   - all outbound allowed.
3. On the droplet:
   - create a sudo user and disable root SSH login and password authentication;
   - turn on `unattended-upgrades`;
   - install Docker Engine + Compose plugin;
   - `ufw` allows only 22/80/443.
4. Never publish PostgreSQL (5432) or Redis (6379) ports to the internet. They listen only on the internal Docker network.

## 3. Application stack (Docker Compose)

`/srv/omr/compose.yaml` (kept on the server, **not** in Git, because its `.env` file holds secrets):

- `app`: `backend/Dockerfile` image, `PORT=8080`, behind Caddy, or `PORT=80` with the Cloudflare origin certificate configured in the Caddyfile.
  - `RUN_MIGRATIONS=false`, `RUN_SCHEDULER=false`, `RUN_QUEUE_WORKER=false`.
  - Volume `storage:/app/storage` so uploads persist.
- `worker`: same image, command `php artisan queue:work --sleep=3 --tries=3 --timeout=120 --max-time=3600`, `restart: unless-stopped`.
- `scheduler`: same image, command `php artisan schedule:work`, `restart: unless-stopped`.
- `postgres`: `postgres:17`, volume `pgdata`, `POSTGRES_PASSWORD` from the server `.env`, no published port.
- `redis`: `redis:7-alpine` with `--requirepass`, no published port.

Alternative without containers for the workers: **Supervisor** runs `queue:work` and **cron** runs
`* * * * * php /app/artisan schedule:run`. Use one approach, not both.

Production environment (server-side `.env`, permissions 600, owner root):

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.<domain>
TRUSTED_HOSTS=api.<domain>,dashboard.<domain>
TRUSTED_PROXIES=<Cloudflare + local proxy ranges>   # see docs/operations/PRODUCTION_READINESS.md
DB_CONNECTION=pgsql
DB_HOST=postgres
DB_SSLMODE=disable          # internal Docker network only; never expose 5432
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
REDIS_HOST=redis
UPLOADS_ENABLED=true        # persistent volume: uploads are re-enabled at launch
FILESYSTEM_DISK=local
PAYMENTS_GATEWAY=none       # or the approved real provider; NEVER mock
LEGACY_MANUAL_PAYMENTS_ENABLED=false
LEGACY_CODE_ISSUANCE_ENABLED=false
AI_PROVIDER=xai
AI_FALLBACK_PROVIDER=groq
MAIL_MAILER=smtp            # real provider; log/array fail the production check
```

### Uploads at launch

- Set **`UPLOADS_ENABLED=true`**. The exercise-image field and the knowledge-document upload reappear in the dashboards.
- `storage/` must be a persistent Docker volume, and it is included in the backups below.
- Images already in the project files keep working. Nothing uploaded on Render needs migrating, because uploads were disabled there.

## 4. Data migration from Neon (owner approval: production data operation)

1. Put the test app in maintenance mode: `php artisan down`. This is approved together with the migration window.
2. `pg_dump --format=custom --no-owner` from Neon over SSL, to your machine or directly to the droplet.
3. `pg_restore` into the empty production PostgreSQL. Then the app container runs `php artisan migrate --force`, only for migrations that are approved and not yet applied.
4. Spot-check counts (users, subscriptions, foods, exercises) and log in with a test account.
5. Only after the check: point DNS to the droplet. Keep Neon read-only for a week as a fallback, then delete it (owner approval).

## 5. Cloudflare and SSL

1. DNS: `api` and `dashboard` A-records → droplet IP, **proxied** (orange cloud).
2. SSL/TLS → **Full (strict)**; Edge Certificates → **Always Use HTTPS**, minimum TLS 1.2, HSTS after a week of stable operation.
3. Origin Server → create a **Cloudflare Origin Certificate** (15 years) and install it on the droplet. Caddy/FrankenPHP serves 443 with it, so traffic is encrypted end to end.
4. Security:
   - WAF managed rules on (Free plan basic rules);
   - Bot Fight Mode on;
   - a rate-limiting rule for `/api/v1/auth/*` as defence in depth (the app already rate-limits).
5. Caching: bypass cache for `/api/*` and the dashboards (dynamic, authenticated); cache only static assets.
6. `TRUSTED_PROXIES` must include Cloudflare ranges, so the app sees the real client IP for rate limits.

## 6. Backups

- **Droplet backups** (DigitalOcean, weekly or daily): whole-disk snapshots, restorable in minutes.
- **Database dumps** (independent of the droplet):
  - a cron job on the droplet runs `pg_dump --format=custom` daily at 03:00 UTC;
  - it keeps 7 daily and 4 weekly dumps;
  - it encrypts them (`age` or `gpg`) and uploads them off the droplet (DigitalOcean Spaces or another provider).
- **Uploads:** the `storage` volume is included in the daily sync to the same off-site bucket.
- **Restore drill:** before launch and then monthly, restore the latest dump into a scratch database and run the app's PostgreSQL integration tests against it. Never restore into production without a separate approval.

## 7. Production checks before opening to users

- [ ] `php artisan app:production-check` → all PASS. It covers:
  - debug off and https URL;
  - `PAYMENTS_GATEWAY` is not `mock`;
  - **legacy flags off** (`LEGACY_MANUAL_PAYMENTS_ENABLED`, `LEGACY_CODE_ISSUANCE_ENABLED`);
  - pepper set, mail not log, scheduler commands present, `DB_SSLMODE`, uploads persistent.
- [ ] `GET https://api.<domain>/api/v1/health` returns 200 through Cloudflare.
- [ ] The queue worker and scheduler containers are running (`docker compose ps`). `php artisan schedule:list` shows `payments:expire-checkouts`, `subscriptions:sync-status`, and so on.
- [ ] Login rate limit works (429 after repeated failures), the dashboards switch AR/EN with RTL, and an exercise image upload works (`UPLOADS_ENABLED=true`).
- [ ] An AI coach question returns a grounded answer. Unplug the xAI key on a staging copy to see the Groq fallback work.
- [ ] The Flutter release build points to `https://api.<domain>/api/v1`, and its timeouts are fine without cold starts.
- [ ] Uptime monitor (cron-job.org or Better Stack free) on `/api/v1/health`, with alerts to the owner.
- [ ] Log rotation: Docker `json-file` with `max-size`/`max-file`. Laravel logs go to stderr and never contain passwords, tokens, payment secrets or health data.

## 8. Rollback

- App: redeploy the previous image tag (`docker compose up -d` with the old tag).
- Database: no automatic down-migrations (they refuse when tables hold rows). Restore from the dump taken just before the deploy, with separate owner approval.
- DNS: point back to Render while Neon still holds the pre-migration data, during the first week only.
