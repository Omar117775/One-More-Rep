# Signing and staging readiness (owner actions)

Prepared 2026-11-18 during post-QA remediation (QA-20261118-0215, blockers P1-01 and P1-02). Nothing in this document was executed by QA: no key was generated, no staging host was configured, nothing touched production.

## 1. Signing (P1-01)

Verified state on 2026-11-18: no `mobile/android/key.properties`, no upload keystore, no `mobile/android/upload-cert.sha256`; only Android debug keystores on the machine. The official `scripts/release/build-release.ps1` stops with "android\key.properties is missing" and the unsigned measurement APK is refused by the device (`INSTALL_PARSE_FAILED_NO_CERTIFICATES`).

The scripts in `mobile/scripts/release/` already implement the safe workflow (security-reviewed): keystore outside the repo only, passwords typed at a secure prompt and passed through the environment, never printed, never overwritten, public certificate pin written to `android/upload-cert.sha256`.

**Owner decision and input required** (the key is the app's permanent identity on Google Play):

1. Approve creating the upload key.
2. Choose a secure absolute folder outside `D:\FitnessApp` (for example an encrypted drive).
3. Choose and store the keystore password in a password manager (typed at the prompt; QA never sees it).

Exact commands:

```powershell
cd D:\FitnessApp\mobile
powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "<SECURE_ABSOLUTE_FOLDER_OUTSIDE_REPO>"
# Back up the .jks and its password immediately (password manager + encrypted offline copy).
powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<staging-api-host>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"
# Must end with "ALL CHECKS PASSED".
```

Then: install `mobile\build\app\outputs\flutter-apk\app-release.apk` on the Redmi Note 9 Pro (`adb install -r`), commit only `android/upload-cert.sha256`, enable Play App Signing at upload time. Bump `version:` in `mobile/pubspec.yaml` (currently `1.0.0+1`) for every Play upload.

## 2. Staging HTTPS backend (P1-02)

Release builds refuse non-https API URLs (`mobile/lib/core/app_config.dart`), so release-APK testing needs a staging host. QA did not invent a domain. The owner must provide:

| Item | Needed for |
|---|---|
| Staging domain (for example `api-staging.<your-domain>`) with a valid TLS certificate | `API_BASE_URL` in the release build, `APP_URL`, `TRUSTED_HOSTS` |
| Linux host with PHP 8.5 (FPM, `pdo_pgsql`, `intl`, `gd` or `imagick`), nginx or Apache, Composer | runtime |
| PostgreSQL 18 database dedicated to staging (never production data), a least-privilege app user | `DB_*` |
| SMTP credentials for a staging mailbox | invites, verification, password reset (`MAIL_*`) |
| Secrets store or protected `.env` on the host (never in Git) | `APP_KEY`, `ACTIVATION_CODE_PEPPER`, DB and mail passwords |
| Shell access for deploy, cron and a process manager | scheduler and queue worker |

Staging configuration checklist (values, not secrets):

- `APP_ENV=staging`, `APP_DEBUG=false`, `APP_URL=https://<staging-host>`, `APP_TIMEZONE=UTC`
- `SESSION_SECURE_COOKIE=true`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`
- `CORS_ALLOWED_ORIGINS=` (empty: the mobile app and the same-origin dashboards need no CORS; add exact origins only for a browser client)
- `TRUSTED_PROXIES` / `TRUSTED_HOSTS` set for the load balancer and host name; `CSP_MODE=enforce`
- `SUBSCRIPTIONS_ENFORCE=true`, `LOG_LEVEL=warning`, mail driver not `log`
- `php.ini`: `expose_php = Off`; HTTPS enforced at the proxy (HTTP to HTTPS redirect, HSTS)
- Storage: `storage/` and `bootstrap/cache/` writable by the app user only; `php artisan storage:link` for public exercise images; private disk never served
- Cron and queue worker as in `docs/operations/SCHEDULER_AND_WORKERS.md`
- Deploy: `composer install --no-dev --optimize-autoloader`, reviewed `php artisan migrate --force` on the staging database only, `config:cache`, `route:cache`, `view:cache`, `queue:restart`, then `php artisan app:production-check` must exit 0
- Seed staging QA accounts only with `php artisan dev:provision-qa-accounts` style tooling adapted for staging, or through the admin UI (the dev provisioning commands refuse non-local environments by design)

## 3. Then re-run the device phases

On the signed APK against staging: install and first launch, lifecycle, registration/login, activation code in app, workouts, Arabic/English and RTL, Connection Lost and draft restore, rapid interactions, background/resume, logcat/ANR, startup time and memory.
