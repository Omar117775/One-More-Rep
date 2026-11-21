# Final release audit report: QA-20261118-0215

Run started 2026-11-18 02:15:49 -08:00 (10:15:49 UTC), report written 02:28 -08:00. Fresh, independent execution: every result below was produced in this run; evidence files are in `evidence/` next to this report. Earlier runs are historical only and are not counted.

## 1. Executive summary

| | |
|---|---|
| **Verdict** | **NOT READY: CRITICAL/HIGH ISSUES REMAIN** (release blockers, not code failures) |
| Release APK on device | **BLOCKED.** No upload keystore / `android/key.properties`; the official `build-release.ps1` stops. The only buildable release APK is unsigned and the Redmi refuses it (`INSTALL_PARSE_FAILED_NO_CERTIFICATES`). Per instructions the debug build was not used as a substitute, so **no UI test of the release APK was executed in this run**. |
| Backend, API, database, dashboards | All executed checks pass: backend 1837/1837, PostgreSQL integration 224/224, live API audit 78/78, web dashboards all expected codes, 0 backend log warnings. |
| Flutter (code) | `flutter analyze` clean, `flutter test` 823/823. |
| Critical blockers | P1-01 signing identity missing; P1-02 no staging https backend for a release build. |
| Open code defects | P2-01 (id existence oracle on role-gated routes), P3 items. No P0. |

## 2. Environment (evidence/01-environment.txt)

| Item | Value |
|---|---|
| Device | Redmi Note 9 Pro (`9d39c553`, joyeuse_global), Android 11 / API 30, arm64-v8a (abilist arm64-v8a, armeabi-v7a, armeabi), 1080x2400 @ 440 dpi, /data 7.5 GB free, ADB shell OK. Device reported uptime 13 days at discovery (recorded as observed). |
| ADB | 1.0.41 (37.0.1); `adb reverse tcp:8000` not needed this run (no installable build) |
| Backend | **Local**, not staging: Laravel 13.42.0, PHP 8.5.12, APP_ENV=local, debug enabled (local), timezone UTC, cache/queue/session database, mail log |
| Database | pgsql on 127.0.0.1:5432, database `one_more_rep` (local dev), no DB_URL; PostgreSQL 18 (local `postgres` process owns 5432). Integration suite uses disposable `one_more_rep_test`. |
| Scheduler | 5 scheduled commands defined; nothing runs `schedule:run` on this machine, so expiry sweeps do not run automatically (environment limitation) |
| Flutter | 3.47.8 stable (framework 737ba8f885) |
| Android SDK | build-tools 36.0.0, platforms 35/36, Gradle 9.3.1, OpenJDK 25.0.5 |
| App config | `com.onemorerep.mobile`, version 1.0.0+1, minSdk 24, targetSdk 36, R8 on |
| Signing | `key.properties` absent, `upload-cert.sha256` absent |
| Git | 911 changed entries, HEAD `7360a85`, branch main, 0 stashes; preserved, no Git operations |

## 3. Test results

| Suite / phase | Total | Passed | Failed | Skipped | Exit | Evidence |
|---|---|---|---|---|---|---|
| Backend full (SQLite) `php artisan test --compact` | 1837 | 1837 | 0 | 0 | 0 | 07-backend-suite.txt |
| PostgreSQL integration `vendor/bin/phpunit -c phpunit.integration.xml` | 224 | 224 | 0 | 0 | 0 | 08-pg-integration.txt |
| `flutter analyze` | n/a | no issues | 0 | n/a | 0 | 09-flutter-analyze.txt |
| `flutter test` | 823 | 823 | 0 | 0 | 0 | 10-flutter-test.txt |
| Live API business/security/workout audit | 78 | 78 | 0 | 0 | n/a | 05-api-business-security.txt |
| Security probes | 20 | 20 expected | 0 | 0 | n/a | 11-security-probes.txt, 14-f2-role-binding-check.txt (F-2 reproduced) |
| Web dashboards (admin 21, coach 11, guest/trainee/CSRF 4) | 36 | 36 expected | 0 | 0 | n/a | 12-web-dashboards.txt |
| Official release build `build-release.ps1` | 1 | 0 | blocked | n/a | non-zero (throws) | 02-build-release-official.txt |
| Unsigned measurement release build | 1 | built | n/a | n/a | 0 | 03-build-unsigned-measurement.txt, 06-release-apk-verification.txt |
| Release APK install on device | 1 | 0 | refused | n/a | adb failure | 06-release-apk-verification.txt |
| Release APK UI on device (lifecycle, auth, UX, stability, network) | n/a | **NOT EXECUTED (blocked)** | | | | |

## 4. Backend audit

- **API and authorization (executed):** role matrix correct (super admin, coach, trainee, guest 401); only super admin creates coaches and cannot assign `super_admin`; invite flow sets the coach password; forged reset token refused; self-registration requires e-mail verification (tampered signature 403) and activation (`activation_required`); coach isolation per trainee and per service; D-1 closed on `progress/{measurement}` and `workouts/{session}` (existing and missing ids both 403 for no-service and unrelated coaches); only admin can end relationships (trainee 405, coach 403); IDOR between trainees 404.
- **Subscriptions (executed):** batch codes, unknown/used/coach/other-trainee redemption all 422 generic, revoked code not viewable (409); discount vouchers separate from codes; invoice 15000 - 5000 = 10000 with a separate negative receipt line; approval requires the exact amount due; double approve 409; duplicate reference accepted at submission, flagged and blocked at approval (409); tampered price/status/user_id 422; expired trainee logs in and reads own data, writes `subscription_expired`.
- **Workouts (executed):** session with `client_session_id` replayed returns the same session (one row); 41-minute duration preserved; invalid completed-before-start 422; cardio 201; personal records updated; achievements and analytics 200; coach dashboard shows the API-logged session.
- **Database:** 224 PostgreSQL integration tests (constraints, uniqueness, restrict-on-delete, history) pass on the disposable test database. `migrate:fresh` was not run on any database (forbidden by project rules); the integration suite migrates the test database itself.
- **Security (executed):** no debug or sensitive paths exposed (404); SQL-injection payloads 422; errors are generic JSON; API headers nosniff, DENY, referrer policy, no-store; web CSP with nonces and `frame-ancestors 'none'`; session cookie httponly + samesite=lax.
- **Stability:** 0 WARNING+ entries in `laravel.log` during the run (13-backend-log-errors.txt).
- **Performance (indicative only):** local single-threaded `php artisan serve` on Windows, 10 sequential calls: trainee/sessions p50 178 ms / p90 289 ms; trainee/assignments 169/290; coach/trainees 139/239; admin/users 130/220; health 99/204. Not representative of production (PHP-FPM, opcache).

## 5. Flutter audit

- **Code quality:** analyzer clean; 823 widget/unit tests pass (includes network resilience, idempotent sessions, draft restore, RTL, accessibility regressions).
- **Release build configuration (executed):** release APK is not debuggable, R8 applied (mapping 6.8 MB), ABIs arm64-v8a/armeabi-v7a/x86_64, the https `API_BASE_URL` is compiled into `libapp.so`, and no development URL (`10.0.2.2`, `127.0.0.1:8000`) is present in the release binary.
- **UI, authentication lifecycle, navigation, localization, RTL, performance, stability on the device with the release APK:** **UNVERIFIED in this run** (blocked by signing).

## 6. End-to-end results

| Area | Result in this run |
|---|---|
| Super Admin (API + web) | PASS: dashboards, coach creation, plans, activation batches, discounts, payments, receipts, audit, permissions |
| Coach (API + web) | PASS: assigned trainees only, per-service gates, dashboard shows sessions; cannot use admin functions |
| Trainee (API) | PASS: registration, verification, activation by code, payment with voucher, workout, cardio, PRs, expiry behaviour |
| Trainee (release APK on device) | NOT EXECUTED (blocked) |
| Subscription workflows | PASS (API) |
| Workout workflows | PASS (API) |
| Network / online-only on device | NOT EXECUTED in this run (release APK not installable). Backend idempotency verified (W2/W3). |

## 7. Defects

| ID | Sev | Component | Description | Repro | Expected | Actual | Evidence | Root cause | Fix | Release impact |
|---|---|---|---|---|---|---|---|---|---|---|
| P1-01 | P1 | Android release signing | Release APK cannot be signed or installed | `scripts\release\build-release.ps1 -ApiBaseUrl https://...` | Signed APK + AAB, "ALL CHECKS PASSED" | Throws "android\key.properties is missing" ; unsigned APK refused by device | 02, 06 | Upload keystore never created (owner step) | Owner runs `new-upload-keystore.ps1` (keystore outside repo), then `build-release.ps1` | Blocks any release and all device testing of the release APK |
| P1-02 | P1 | Environment | No staging https backend | Release builds require https `API_BASE_URL` | Release APK talks to a staging API | Only a local http dev server exists | 01, `lib/core/app_config.dart` | Not provisioned | Provide a staging https API with QA data | Blocks end-to-end release APK testing even after signing |
| P2-01 | P2 | Backend authorization, `bootstrap/app.php` middleware priority | Role-gated routes reveal id existence to the wrong role | Coach token: `GET /api/v1/trainee/sessions/11` vs `/99999999`; also `trainee/cardio/{id}`, `admin/users/{id}/subscriptions` | Identical response | 403 for existing, 404 for missing | 14-f2-role-binding-check.txt | `role:` middleware (`EnsureUserHasRole`) is not in the priority list before `SubstituteBindings`, so model binding runs first | Add `EnsureUserHasRole` to the priority list before `SubstituteBindings`; add matrix test | Enumeration of sequential ids only; no data exposed |
| P3-01 | P3 | `backend/config/cors.php` | `Access-Control-Allow-Origin: *` on `api/*` | OPTIONS from `https://evil.example` | Restricted origins | `*` | 11 | Default config | Env-driven allow-list (empty in production) | Low (bearer tokens, no credentials) |
| P3-02 | P3 | Hosting | `X-Powered-By: PHP/8.5.12` | `curl -I /api/v1/health` | Absent | Present | 11 | `expose_php=On` (local) | `expose_php = Off` in production (documented in `docs/operations/PRODUCTION_READINESS.md`) | Information disclosure |
| P3-03 | P3 | Session cookie (verify in production) | No `Secure` flag observed | `curl -I /login` | `Secure` on https production | Absent on local http | 11 | Local http | Confirm `SESSION_SECURE_COOKIE=true` / https in production | None locally; must verify in production |
| P3-04 | P3 | Local environment | Scheduler not running | n/a | `schedule:run` every minute | Not configured on this PC | 01 | Windows dev box | Cron/Task Scheduler in staging/production | Expiry sweeps untested in real time |

No P0 defects were found in the executed scope.

## 8. Security findings

- **Confirmed:** P2-01 (id existence oracle on role-gated routes), P3-01 (CORS `*`), P3-02 (`X-Powered-By`).
- **Verified secure in this run:** authentication and role checks, tenant isolation, D-1 progress/workouts, IDOR between trainees, mass-assignment protection on registration/admin user creation/payments, activation code single use and generic errors, discount ownership, duplicate payment reference blocking, CSRF (419), XSS-safe CSP, no exposed debug endpoints, SQL-injection payloads rejected, rate limiting (observed 429s on repeated redemption and logins during testing).
- **Potential risks (not verified here):** production cookie `Secure` flag, production `APP_DEBUG=false` (enforced by `app:production-check`, not run against production), TLS configuration of the future staging/production host.

## 9. Release checklist

| Requirement | Status |
|---|---|
| Backend automated tests | PASS (1837/1837) |
| PostgreSQL integration | PASS (224/224) |
| Flutter analyze / tests | PASS / PASS (823/823) |
| API business rules (roles, codes, vouchers, payments, isolation, expiry) | PASS (78/78) |
| Web dashboards | PASS |
| Release build configuration (not debuggable, R8, https URL, no dev URLs) | PASS (unsigned measurement build) |
| Upload keystore and `key.properties` | **MISSING (P1-01)** |
| Signed APK/AAB with verified signature | **BLOCKED** |
| Release APK installed and tested on device | **BLOCKED** |
| Staging https backend | **MISSING (P1-02)** |
| `expose_php = Off`, secure cookies, HSTS on production | Not verifiable here (owner/deployment) |
| No WhatsApp integration / payment gateway | PASS by code review in this session's audit (no SDKs or links); not re-executed as a runtime test |

## 10. Final verdict

**NOT READY: CRITICAL/HIGH ISSUES REMAIN.** The backend, database, API and dashboards pass every executed test in this run, and the Flutter code passes analysis and its test suite. The release cannot be assessed or shipped because no signed release APK can be produced (P1-01) and there is no staging https backend for a release build (P1-02); consequently the release APK has not been installed or exercised on the device in this run. Automated success does not change this verdict.

## 11. Required fixes before release (by severity)

1. P1-01: owner creates the upload keystore outside the repo and `android/key.properties` (`mobile/scripts/release/new-upload-keystore.ps1`), backs it up, then runs `build-release.ps1` until "ALL CHECKS PASSED".
2. P1-02: provision a staging https API with QA data; build the signed release against it.
3. Re-run this audit's device phases on the signed release APK (lifecycle, auth, UX/RTL, stability, network interruption, online-only behaviour, performance).
4. P2-01: put `EnsureUserHasRole` before `SubstituteBindings` and add a regression test.
5. P3-01..P3-04 as listed.

## 12. Post-QA environment

| Item | State |
|---|---|
| QA accounts created this run | `qa-admin-q0215`, `qa-coach-q0215`, `qa-trainee-q0215` (provisioning command), `qa-coachb-q0215` (created by super admin, password set via invite), `qa-reg-q0215` (self-registered, verified, activated, then subscription cancelled for the expiry test), all `@onemorerep.fit`, local dev DB only |
| Credentials | `backend/storage/app/private/qa-credentials-q0215.json` and `qa-credentials-q0215-extra.json`, git-ignored, ACL limited to the owner account; never printed |
| Other data created | plan "QA q0215 Trainee Monthly" (id 7), activation batch (3 codes: 1 redeemed, 1 revoked, 1 unused), discount id 2, payments (approved with receipt, rejected, duplicate rejected), relationships for coach B and coach A to `qa-reg-q0215`, measurement, workout session 11, cardio, cancelled subscription 13. Nothing deleted. |
| APK | `mobile/build/app/outputs/apk/release/app-release-unsigned.apk` (64,358,970 bytes, sha256 14CA1F41...75AC), UNSIGNED; `flutter-apk/app-release.apk` is a copy, do not distribute |
| Logs and evidence | `docs/qa/full-system/runs/QA-20261118-0215/evidence/01..14` |
| Backend | `php artisan serve` on 127.0.0.1:8000 still running (started 02:16) |
| Device | Redmi Note 9 Pro connected; the previously installed debug build of the app remains on it (not used in this run) |
| Git | 911 changed entries preserved; no commits, pushes, resets, stashes or branch changes |

## Unverified items

All release-APK device phases (installation, first launch, splash, lifecycle, registration/login in app, token persistence, navigation, forms, empty/error states, Arabic/English and RTL, keyboard, accessibility semantics, rapid interactions, background/resume, network interruption and Connection Lost, offline draft restore, server error handling, logcat/ANR monitoring, startup time, memory and frame rendering), TalkBack spoken output, iOS, non-Chromium browsers, production configuration.
