# Temporary HTTPS tunnel (Cloudflare quick tunnel)

| Item | Value |
|---|---|
| Tool | `D:\Tools\cloudflared\cloudflared.exe` (2026.11.1; Authenticode signature checked by the start script, signer Cloudflare) |
| Mode | **Quick tunnel** (`cloudflared tunnel --url http://127.0.0.1:8081`): no Cloudflare account, no card, no domain |
| URL | `https://<random words>.trycloudflare.com`, publicly trusted TLS; **changes on every start** |
| Exposed | Only `127.0.0.1:8081` (the staging Laravel server). Not 8000 (dev), not PostgreSQL, not Ollama (11434), not RDP/SSH or anything else |
| Inbound ports | None opened on the router or Windows firewall; cloudflared makes an outbound connection |
| Limits | Cloudflare documents quick tunnels as for testing: no uptime guarantee, a concurrent-request cap, and no Server-Sent Events. Fine for QA, not for real users |

## Start
```
powershell -ExecutionPolicy Bypass -File D:\FitnessApp\deploy\local-staging\start-local-staging.ps1
```
The script:
1. refuses to run if staging is already running, port 8081 is busy, or the cloudflared signature is invalid;
2. runs the preflight (debug off, Neon, TLS, no Paymob, AI off). **If anything fails, nothing is exposed**;
3. starts Laravel on 127.0.0.1:8081, then the tunnel, then restarts Laravel with this run's `APP_URL` and `TRUSTED_HOSTS`
   (tunnel host plus 127.0.0.1), so email links are https and other Host headers are rejected;
4. starts the queue worker and scheduler, checks `/api/v1/health` locally and through the tunnel, and prints the API base URL.

## Stop immediately
```
powershell -ExecutionPolicy Bypass -File D:\FitnessApp\deploy\local-staging\stop-local-staging.ps1
```
It kills the tunnel first, so public access ends at once, then the web server, worker and scheduler. Fallback: Task Manager → end `cloudflared.exe`.

## What the public can reach
The same surface as any deployment: the API (`/api/v1/...`, every sensitive route behind Sanctum, roles and rate limits) and the Blade
dashboards (`/admin`, `/coach`, behind login). `APP_DEBUG=false` (checked), so errors are generic JSON with no stack traces.
`public/` contains only `index.php`, `.htaccess`, `favicon.ico` and `robots.txt`; `.env*`, `storage/` and source files sit outside the web root.

## Important
- **The PC must stay on, awake and online** while anyone tests; sleep or hibernate drops the API. The URL changes on each start,
  so the APK has to be rebuilt for a new URL (see flutter-staging-build.md).
- Don't leave the tunnel running when nobody is testing.

## Incident and fixes (2026-11-22)
- **First run exposed PHP error pages for about 2 minutes.** The script ran `php -S` from `backend/` instead of `backend/public/`,
  so Laravel's router failed on every request, and the CLI `display_errors` setting showed local file paths and
  `X-Powered-By: PHP/8.5.12`. No secret or source file was served (`.env`, `composer.json`, `artisan` and logs all returned 500), and the random
  URL was never published. The tunnel was stopped within about 2 minutes.
- Fixes in `start-local-staging.ps1`:
  1. The web server runs from `public/`.
  2. Every PHP process gets `display_errors=0`, `html_errors=0`, `expose_php=0` and `zend.exception_ignore_args=1`.
  3. **The tunnel starts only after** the local health check returns the API's JSON **and** a foreign `Host` header is rejected,
     which proves the staging env, not dev, is live.
  4. Child processes are started detached, with the staging variables passed explicitly (WMI children don't inherit the
     environment), and are stopped as whole process trees.
- The second run stopped safely before the tunnel: the `.env.staging` APP_KEY has an invalid format. The preflight now validates the key format
  (value never shown).

## Incident (2026-11-23): app "disconnected" after staging was stopped
- Staging had been stopped with `stop-local-staging.ps1` after QA. The installed staging APK still pointed at that run's quick-tunnel host,
  which then no longer resolved (NXDOMAIN on the PC and on the emulator; the internet itself worked). The app showed Connection Lost.
- Fixes: staging restarted with this script (new URL), the APK rebuilt with the new URL and reinstalled (see flutter-staging-build.md).
  `build-release.ps1` now refuses an API URL whose `/health` does not answer as One More Rep. The app now reports a missing backend host
  as "Unable to reach One More Rep servers" instead of "No internet connection. Turn on Wi-Fi", which had pointed testers at their Wi-Fi.
