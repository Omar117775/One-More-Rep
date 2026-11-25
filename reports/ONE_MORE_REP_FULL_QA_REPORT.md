# One More Rep — Arabic localization, Nutrition Library, Backend/Flutter QA and emulator release testing

Dates: 2026-11-22 to 2026-11-23 (resumed after a laptop restart). Branch: `staging` (`main` untouched). **No commits, pushes or deployments.**
Evidence: `releases/android-staging/20261122-arabic-l10n/` (`logs/`, `screenshots/`, `apk/`, `reports/`, `build-info/`, `CHECKPOINT.md`).

## 1. Executive summary: **PASS WITH ISSUES**
| Area | Status | Verified evidence |
|---|---|---|
| Nutrition Library Arabic translation | **PASS** | 374/374 foods and 381/381 portions translated on dev and staging, with nutrition/English/portion fingerprints identical before and after. On the device, Arabic-typed search works, including partial words and spelling variants. |
| Backend QA | **PASS** | SQLite 2055/2055 (20,280 assertions); PostgreSQL integration 243/243; PHPStan 0 errors; Pint clean. Security review: PASS WITH ISSUES (LOW only, all fixed). |
| Dashboards (coach / super admin) AR + EN | **PASS** | 1,683 Arabic keys. Arabic default with a cookie-persisted switcher. 65 pages rendered in each language; key pages visually inspected. |
| Flutter QA | **PASS** | `flutter analyze` clean; **full `flutter test` 897/897** after the connectivity fixes (`logs/F07`; 892/892 before them, `logs/F05`). |
| Release APK on emulator | **PASS** | Signed release **build 6** installed on Pixel 7 / Android 15 (builds 4 and 5 superseded, §6). All six device-found defects fixed and re-verified on the device. No app crashes in logcat. |
| Backend connectivity (incident 2026-11-23) | **FIXED** | Root cause: the APK pointed at an expired temporary tunnel host (DNS NXDOMAIN, no HTTP status). Staging restored, APK rebuilt, two app connectivity defects fixed. Real backend data verified in Arabic and English (§11). |

"With issues" is not a failing test. It covers flows that **cannot run on the current staging setup** (§7, BLOCKED) and the open items in §9.

## 2. Localization
- **Arabic is the default** for new installs and for users with no saved choice. Verified on a fresh install on an en-US device (`screenshots/ar/ar-01-splash-fresh-install.png`). English is fully supported.
- **Switching:**
  - Settings > Language.
  - A **pre-login toggle** on splash, onboarding, sign-in, register, forgot-password and activation; it's screen-reader activatable, verified on the device.
  - The choice persisted across app restarts and **across a full laptop reboot and reinstall** (verified).
- **RTL:**
  - Mobile: directional layout and self-mirroring icons; the double-mirrored onboarding arrows were fixed; LTR isolation for email and other LTR values; landscape rotation renders.
  - Dashboards: logical CSS, sidebar and drawer on the right, Arabic font stack.
- **Numerals:** the app uses Arabic-Indic numerals in Arabic, now also inside database-provided food and portion names and in the achievements header. Gram unit unified to "جم" (kg "كجم").
- **API:** the app sends `Accept-Language`, and the backend localizes validation and errors (verified on the device: duplicate email, unverified email, wrong password, subscription required).
- **Completeness tests:**
  - Flutter: no empty or identical Arabic values.
  - Backend: every literal key exists in `lang/ar.json`, no unused keys, enum and model labels translated, and no translated label used as a form field name.
- **Intentionally English:** brand names (One More Rep, Spartan AI, Paymob, USDA); data typed by users or coaches; the 163 exercise names (no Arabic column exists, and adding one needs an approved migration).

## 3. Nutrition Library
Full audit: `releases/android-staging/20261122-arabic-l10n/reports/NUTRITION_LIBRARY_TRANSLATION_AUDIT.md`.
- **Counts:**

  | | Dev before | Dev after | Staging before | Staging after |
  |---|---|---|---|---|
  | Foods | 374 | 374 | 0, then 374 imported | 374 |
  | Foods with Arabic name | 0 | 374 | 0 | 374 |
  | Portions | 381 | 381 | 381 | 381 |
  | Portions with Arabic name | 0 | 381 | 0 | 381 |

  There are no duplicate ids or source refs. The integrity fingerprints (nutrition, English names, portions) are identical before and after, and identical between dev and staging.
- **Mechanism:** existing `name_ar` columns (no migration). Versioned data files `backend/database/data/food_names_ar.csv` and `food_portion_names_ar.csv`; `foods:export-names` / `foods:import-arabic-names` (dry run by default, transactional integrity guard, audited). The API adds `category_ar`, and food-log entries return `food_name_ar` / `portion_name_ar`.
- **Search:**
  - Automated: SQLite 12/12, PostgreSQL 3/3.
  - On the device (Arabic keyboard):
    - "تفاح" → Fuji, Gala and Honeycrisp apples;
    - "شوفا" (unfinished) → oats;
    - "فراوله" (ه for ة) → strawberries;
    - English "chicken breast" in the Arabic UI → Arabic names;
    - "oats" in the English UI → English names.

  Displayed kcal values match the data.
- **33 medium-confidence translations** are flagged for owner review (see the audit).

## 4. Backend QA
| Command | Result |
|---|---|
| `php artisan test --compact` (baseline) | 2018/2018 |
| `php artisan test --compact` (final, `logs/B08`) | **2055/2055**, 20,280 assertions, 0 skipped |
| `vendor/bin/phpunit -c phpunit.integration.xml` (PostgreSQL `one_more_rep_test`, `logs/B06`) | **243/243** |
| `vendor/bin/phpstan analyse` (`logs/B07`) | 0 errors |
| `vendor/bin/pint --test` (changed PHP files) | pass |

No backend code changed after B08. Defects fixed:
- the Arabic coach nutrition-plan form posted the kcal field as `[سعرة]` (every plan with food items was rejected);
- raw role, source and entity tokens appeared in the Arabic dashboards;
- the validation summary suffix "(and N more error)" stayed English;
- locale redirect hardening;
- an array-safe translation guard.

**Security:** no change to authorization, tenant isolation, payments, vouchers or subscriptions. Error codes, statuses and field keys are identical before and after (175 tokens). There is no WhatsApp code or dependency and no secrets in code or the APK. Staging returns no stack traces and the dashboards are not exposed through the tunnel. Subscription enforcement was verified on the device: meals cannot be logged without a subscription, while the profile stays editable.

## 5. Flutter QA
- `flutter analyze`: clean (`logs/F03` plus targeted runs after each later fix).
- `flutter test`: 854/854 at baseline. After the resume, the full run found **2 real failures** (Arabic 320 dp overflow on the nutrition plan detail screen, caused by the longer "جم"). Fixed, and the final full run passed **892/892** (`logs/F05`).
- **Defects fixed in Flutter during QA**, all with regression tests:
  - Arabic default and the pre-login toggle;
  - onboarding RTL arrows (double mirroring);
  - toggle screen-reader tap;
  - home analytics sent the UTC date (rejected every evening west of UTC);
  - gram unit consistency;
  - Arabic digits in catalogue names;
  - nutrition macro row overflow at 320 dp;
  - achievements header digits;
  - logged foods shown in Arabic.

## 6. Virtual device and release build
- **Emulator:** existing AVD `Pixel_7_API_35`, Android 15 (API 35), x86_64, 1080×2400 @ 420 dpi.
  - C: filled during the first session (an emulator RAM file, deleted with your approval). The AVD was moved to `D:\AndroidAVD` with a junction left at the old path.
  - The AVD's Android data was corrupted by the full disk; it was backed up (`D:\AndroidAVD\backup-Pixel_7_API_35-corrupted-20261122`) and wiped. After the restart it booted normally, without a wipe.
- **Current installed build (build 6, 2026-11-23):** `releases/android-staging/20261122-arabic-l10n/apk/one-more-rep-1.0.0+1-staging-release.apk`.
  - **60,222,010 bytes**, SHA-256 `f36a48155c310baf9443f20bb27d26cdccc24b108ba419df2f509d736a49a49b`; AAB `767f60ab2ccb4064bc834798dfd85a4630da60ed475df9d5424d75011c18781d`.
  - Same identity and signing as build 4 below; **ALL CHECKS PASSED** (`logs/A07`). Built with `scripts/release/build-release.ps1` against `https://ordering-aims-cet-establishment.trycloudflare.com/api/v1` (API health pre-check passed) with `-ApiTimeoutSeconds 90`.
  - Builds 4 and 5 are archived in `apk/superseded-build4-20261123-1636/` and `apk/superseded-build5-20261123-1709/`, with their Dart symbols and verification files.
- **Superseded build 4** (details kept for the record):
  - **60,222,010 bytes**, SHA-256 `7e0ffd7e0c9437b6df3eaada9edbb65fa46564f16c2241c81eea843622e7e447`.
  - `com.onemorerep.mobile`, **1.0.0 (versionCode 1)**, minSdk 24, targetSdk 36, release, not debuggable, signed with the pinned upload certificate.
  - **ALL CHECKS PASSED** (`logs/A05`). Per-ABI APKs and the AAB are alongside with `SHA256SUMS.txt`.
  - Built against staging `https://differences-adapters-wrapping-approximate.trycloudflare.com/api/v1`, a temporary tunnel that was later stopped. That expired host was the root cause of the 2026-11-23 connectivity incident (§11). Staging-only `API_TIMEOUT_SECONDS=90`, because local staging is a single-threaded `php -S` against Neon at about 1.85 s per DB request.
  - Earlier builds are preserved in `apk/superseded-build1-*` and `apk/superseded-build3-*`, and in `mobile/build/release-previous/`.
- Install as an update over the existing app: Success (data kept). Launch: cold start 3.5–6.7 s.

## 7. Application testing (device, release build, staging)
| Workflow | Result |
|---|---|
| Fresh install, launch, Arabic default on en-US device | PASS |
| Splash AR/EN, pre-login toggle, language persistence (restart, reboot + reinstall) | PASS |
| Toggle accessibility (exposed as an activatable button) | PASS (fixed, re-verified on build 4) |
| Onboarding AR (content, RTL progress, Skip, Next/Previous arrows) | PASS (arrows fixed, re-verified on build 4) |
| Register: Arabic client validation, success, duplicate email (Arabic server error) | PASS |
| Activation gate AR/EN, "not verified" server message | PASS |
| Sign in (wrong password Arabic error, success), sign out, session persistence | PASS |
| Forgot password (Arabic, non-enumerating message) | PASS |
| Offline (airplane mode) Arabic screen + recovery | PASS |
| Home dashboard AR/EN (greeting, date, 30-day analytics ring, today's workout) | PASS (build 4; timezone fix proven by unit test, since the device check ran at an hour when UTC and local dates matched) |
| Nutrition tab, food log, Arabic-typed / English food search, food detail (Arabic portions, Arabic numerals, "جم") | PASS |
| Workout tab, Settings AR/EN, profile view and edit (height saved) | PASS |
| Achievements / progress | PASS (header digits fixed in code + test; device screenshot predates the fix) |
| Spartan AI tab (AI disabled on staging) | PASS (graceful Arabic "not connected" state) |
| Subscriptions & payments, payments history, plans screen | PASS (empty states, Arabic) |
| Landscape rotation | PASS (renders; connection screen is scrollable). A timeout overlay appeared after rotation, caused by the slow staging server; it recovered on retry. |
| Add meal | BLOCKED (no subscription on staging; correct enforcement, Arabic message) |
| Voucher entry and Paymob checkout | BLOCKED (staging has no plans; Paymob keys are off by design) |
| Coach and super admin mobile screens | BLOCKED (staging needs a super admin created by the owner) |
| Charts with real data | NOT TESTED (no workout or cardio data on the test account) |

**Staging test-account actions (approved):** registered `qa.trainee.ar1122@example.com` (credentials in git-ignored `backend/storage/app/private/staging-qa-trainee.json`), then marked that one account email-verified and activated through `ActivationService::grandfather()`. Its profile height was set to 175 cm during testing. Staging also has a second user not created by this session.

## 8. Screenshots
- `screenshots/ar/`:
  - pre-login: splash, onboarding (before and after the arrow fix), register (validation, filled, duplicate error), activation, offline, sign-in and wrong password, forgot password and snackbar;
  - main app: home (builds 1 and 4), nutrition, food log, searches (English query, تفاح, شوفا, فراوله), amount sheets, workout, settings, Spartan AI, achievements, profile and edit, subscriptions, plans, payments, landscape.
- `screenshots/en/`: splash, activation, settings, search (oats), home (build 4).
- `screenshots/dashboard-ar/` and `dashboard-en/`: login, admin dashboard (before and after the role fix), coach dashboard, program editor, vouchers, payments, mobile drawer.
- HTML snapshots of all dashboard pages: `docs/ui/snapshots/l10n-20261122-{ar,en}/`.

## 9. Remaining issues
- **Critical:** none.
- **High:** none open.
- **Medium:**
  - **The staging API URL is a temporary Cloudflare quick tunnel.** It lives only while this PC stays on, awake and online with staging running. A restart, sleep or `stop-local-staging.ps1` kills it, and the APK must then be rebuilt and reinstalled (procedure: `docs/qa/deployment-release/flutter-staging-build.md`). A stable host (Render service from `render.yaml`, or a named tunnel on an owned domain) needs the owner's accounts.
  - Local staging throughput (single-threaded `php -S` + Neon latency): home takes 30–60 s to fill on a cold start. A concurrent host is needed for realistic QA; the staging APK uses a 90 s timeout.
  - Staging has no plans, no Paymob and no super admin, so the voucher/checkout, meal-logging and coach/admin flows could not be exercised on the device.
- **Low:**
  - `/` on the web server shows Laravel's default welcome page.
  - Exercise names are English-only (needs an approved migration).
  - The achievements digit fix is verified by a widget test but not re-screenshotted on the device.
  - 33 medium-confidence food translations await owner review.
  - The staging start script now enables opcache (`deploy/local-staging/start-local-staging.ps1`).

## 10. Git status
- Branch `staging`, last commit `7520c11` (unchanged); **no commits made**.
- 261 tracked files modified (255 before the connectivity work) and 53 untracked entries, including new `backend/lang/`, the new commands, services and tests, the data files, `.claude/launch.json`, `reports/`, the release folder and the snapshot folders.
- No files deleted. Your pre-existing changes (`CreateSuperAdminCommand.php`, its test, `all_seeders.txt` and the others) were left untouched.

## 11. Connection incident (2026-11-23): app disconnected from the backend — **FIXED and verified**
- Evidence:
  - logs: `C01`–`C08`, `S17`–`S19`, `N04`–`N05`, `A06`–`A07`, `E09`–`E12`, `F06`–`F07`;
  - screenshots: `screenshots/connection/`.
- Notes from the interrupted session: `reports/RESUME_CHECKPOINT.md`.

### Root cause (confirmed)
The staging APK has its API base URL compiled in. Build 4 pointed at a Cloudflare quick-tunnel host, `https://differences-adapters-wrapping-approximate.trycloudflare.com/api/v1`. That host exists only while its tunnel process runs. Staging was stopped after QA (`logs/S16`), so the host stopped resolving. A new tunnel always gets a new random host, so the installed APK could never reconnect.
- **Error:** the request failed at DNS and never reached a server, so there is **no HTTP status** (no 401/403/404/419/422/429/500 or timeout).
  - Laptop (router DNS and 1.1.1.1): `Non-existent domain`, curl error 6 "Could not resolve host" (`logs/C01`).
  - Emulator: `unknown host` (`logs/C02`).
  - App: `SocketException: Failed host lookup` → `dnsFailure`.
- **What was ruled out:**
  - The internet worked: cloudflare.com answered from the laptop and the emulator.
  - Once a live host was used, the backend, database, routes, auth, TLS and JSON parsing were all fine.
  - Not caused by the localization, API or release changes.
- **The mechanism recurred:** after the laptop shutdown, build 5's host failed the same way (`logs/N05`: old host NXDOMAIN; `logs/C07`).

### Contributing app defects (fixed)
1. **Misleading message.** A server-host lookup failure while Wi-Fi worked was shown as "No internet connection. Turn on Wi-Fi or mobile data." (`before-01-launch-12s.png`).
   - Now it reads "Unable to reach One More Rep servers" (EN) / "تعذّر الوصول إلى خوادم One More Rep" (AR).
   - Verified on the device against the expired host (`fixmsg-01-build5-expired-host-ar.png`).
2. **False "connection lost" on a slow server.** The health probe had a fixed 5 s timeout, while API requests allow 90 s on this staging build.
   - With the single-threaded staging server busy (health answered in 45 s), the app blocked everything with "Connection timed out" although the backend was reachable (`after-08-resume-timeout-gate.png`).
   - The probe now uses the build's request timeout (`API_TIMEOUT_SECONDS`).
   - Verified on the device: with the server busy (health 6.7 s), resuming the app showed no gate for 40 s (`logs/C08`).

### Files changed for this incident
| File | Change |
|---|---|
| `mobile/lib/core/connectivity_service.dart` | A host-lookup failure with the network up → `backendUnreachable`, not `noNetwork` |
| `mobile/lib/localization/connection_strings.dart` | New `serverUnreachable` text (EN/AR); `statusLine`, `forKind` and `messageFor` use it for `dnsFailure` |
| `mobile/lib/core/api_exception.dart` | `dnsFailure` fallback text |
| `mobile/lib/core/app_controller.dart` | Health-probe timeout = `apiRequestTimeout` (was the fixed 5 s default) |
| `mobile/test/connectivity_service_test.dart`, `connection_gate_test.dart`, `error_classification_test.dart` | 5 new regression tests, 3 updated expectations |
| `mobile/scripts/release/build-release.ps1` | Refuses an API URL whose `/health` doesn't answer as One More Rep (`-SkipApiHealthCheck` overrides); new `-ApiTimeoutSeconds`. Refused the dead URL in a test (`logs/C05`) |
| `docs/qa/deployment-release/flutter-staging-build.md`, `cloudflare-tunnel-setup.md` | The incident and the restart → rebuild → reinstall procedure |

### Environment state (end of this session)
- **Local backend: running.**
  - `php -S` on 127.0.0.1:8081, APP_ENV=staging, Neon database, queue worker and scheduler.
  - Started with `deploy/local-staging/start-local-staging.ps1` (`logs/S19`): preflight all PASS, **DB connection OK**, 67 tables, 103 migrations.
- **Staging tunnel: running.** API URL **`https://ordering-aims-cet-establishment.trycloudflare.com/api/v1`**.
  - That URL is correct for build 6: it is the only host compiled into the APK (`logs/E11`).
- **API checks:**
  - Health 200 locally and through the tunnel (`logs/N05`).
  - TLS verified: CN=trycloudflare.com, Google Trust Services WE1, valid to 2027-01-03.
  - Unauthenticated `/auth/me` → 401 JSON; Arabic message with `Accept-Language: ar`.
  - The login path reached the database (422 for an unknown account).
  - Dashboards are not exposed: 404 (`logs/N04`).
- **Emulator:** resolves the host, TCP 443 open (`logs/C07`).
- **Cleartext:** not involved. Release builds are https-only (no cleartext flag in the release manifest).

### Build 6 (installed now)
- `apk/one-more-rep-1.0.0+1-staging-release.apk`, 60,222,010 bytes.
  - SHA-256 `f36a48155c310baf9443f20bb27d26cdccc24b108ba419df2f509d736a49a49b`.
  - AAB SHA-256 `767f60ab2ccb4064bc834798dfd85a4630da60ed475df9d5424d75011c18781d`.
- Built with the official script (API health pre-check passed): **ALL CHECKS PASSED** (`logs/A07`).
- Installed as an update with app data kept (`logs/E11`).

### Backend data shown in the app (build 6, real staging data)
The saved session was still valid, so no login was needed. The test account has no workouts, meals or subscription, so the empty states are the server's real answers.

| Screen | Arabic | English |
|---|---|---|
| Home | Server user name "QA Trainee AR", date, 30-day analytics (`b6-ar-01-home`) | "GOOD EVENING, QA Trainee AR", Nov 23, 2026. English survived a cold restart (`b6-en-01-home`) |
| Nutrition Library | "apple" → تفاح فوجي ٦٥ سعرة لكل ١٠٠ جم, جالا ٦١, هوني كريسب ٦٠… (`b6-ar-07-food-search-apple`). Detail: RACC ١٤٠ جم, ٩١ سعرة (build 5, `after-06`) | "oats" → rolled oats 382 kcal/100 g, steel cut 381, oat milk 48… Detail: "1 serving (RACC) (40 g)", 153 kcal, P 5.4 g, C 27.5 g, F 2.4 g (`b6-en-02`, `b6-en-03`) |
| Workout | Independent mode: no plans, sessions ٠, volume ٠ كجم. Server exercise catalog: Ab Wheel Rollout, Arnold Press, Barbell Back Squat… (`b6-ar-02`, `b6-ar-03`) | Same, in English (`b6-en-04`) |
| Profile / subscriptions | Account name and email; "No active subscription", receipts ٠ (`b6-ar-04`, `b6-ar-05`) | Same (`b6-en-05`) |
| Resume while the server is busy | No connection gate for 40 s (`logs/C08`, `b6-ar-06`) | — |

- **Logs:** logcat for build 6 (`logs/E12`) shows no crash and no FATAL entry, only harmless system messages. Staging served 67 connections with no logged error.
- **Language:** the app was returned to Arabic at the end.

### Tests
- Flutter full suite **897/897** (`logs/F07`). It was 895/895 after the message fix (`logs/F06`).
- `flutter analyze` clean.
- Focused suites: 74/74 and 35/35.
- No backend code changed, so the backend suites were not re-run.

### Remaining issues
- **Temporary staging URL.** It works only while this PC stays on, awake and online and staging keeps running.
  - A restart, sleep, network drop or `stop-local-staging.ps1` kills it. The APK must then be rebuilt and reinstalled (about 10 minutes).
  - A permanent fix needs the owner's accounts: the Render service from `render.yaml` (not deployed; `logs/C04`) or a named Cloudflare tunnel on an owned domain.
- **Slow local staging:** the home screen takes 30–60 s to fill on a cold start.
- **Unchanged from §7:** meal logging, vouchers/checkout and coach/admin mobile screens remain blocked by the staging setup. Exercise names and categories are English-only (§9).

## 12. Continuation — remaining QA and release readiness (2026-11-23, evening)
Full details: **`reports/REMAINING_QA_COMPLETION_REPORT.md`**. Earlier sections are kept as recorded. Where they differ, this section is newer: the current build is **7**.

**Overall: PASS WITH ISSUES; production not ready.**

Database approval this session: **read-only audit only**. No staging accounts, plans, vouchers or subscriptions were created, so those flows stay BLOCKED.

**Localization (audit and 8 defects fixed)**
- App: 0 user-facing hardcoded strings outside the localization files.
- Fixed in the app:
  - the Progress screen failed with 422 in the evening (date window built from UTC);
  - raw "unexpected: …" error text;
  - the untranslated "Request failed (NNN)" fallback;
  - Western digits in Arabic for profile height and age, AI kcal, the chat counter and set numbers;
  - state panels overflowing in short landscape viewports.
- Fixed in the backend: 45 user-facing API and dashboard messages had no Arabic translation. Added 38 keys plus `__()` wraps; a new test now enforces it.
- 30+ screens checked on the device in Arabic and English; Arabic and English choices persist across restarts.

**Nutrition Library (fresh read-only audit of dev and staging)**
- 374/374 foods and 381/381 portions with Arabic names; 0 missing; 0 duplicates; 19/19 categories labelled.
- Fingerprints identical to the 2026-11-22 baseline; dev and staging exports byte-identical.
- 33 medium-confidence translations await review.
- A USDA re-import keeps Arabic names (new test).

**Tests**
- Backend 2060/2060, 20,304 assertions (`logs/B09`); PHPStan 0 (`logs/B10`).
- Flutter 906/906 (`logs/F09`); analyze clean.
- Security review of the backend change: PASS WITH ISSUES. LOW: `backend/lang/` is untracked and must be committed.

**Device (Pixel 7 / Android 15)**
- **Release build 7:** ALL CHECKS PASSED (`logs/A08`). SHA-256 `aaa7897897ec2dd201b182a8d46f360529950cf245db317f854795e6d77598a5`; installed, no crashes (`logs/E14`). Build 6 is archived in `apk/superseded-build6-20261123-1859/`.
- **Meal logging:** steps 1–10 verified (search, portion, quantity, calorie and macro maths). Saving is refused because the account has no subscription. Steps 11–19 are BLOCKED.
- **Blocked:** vouchers, checkout/Paymob sandbox (no credentials), coach and super admin live testing (no accounts). Their server tests pass.

**Staging**
- Running at `https://ordering-aims-cet-establishment.trycloudflare.com/api/v1`. The URL is temporary.
- Restart runbook: `docs/qa/deployment-release/flutter-staging-build.md`.
- Permanent hosting recommendation: an owned domain with a stable API hostname, then Render (always-on) and Neon (§12 of the completion report).

**Release readiness**
- Ready for more staging testing.
- Not yet for beta testers: needs a stable host, approved staging data for the blocked flows, committed work and legal pages.
- Not for production.

## 13. Approved staging QA data: end-to-end results (2026-11-23, 19:30–22:30 PST)
Full details: **`reports/REMAINING_QA_COMPLETION_REPORT.md` §15**. Earlier sections are kept as recorded; where they differ, this is newer. The current build is **8**.

**Scope:** you approved isolated QA-only data on staging.
- No existing data or accounts were changed; your account was untouched.
- Credentials are only in git-ignored files.
- Paymob stayed off and nothing was cleaned up.

**QA records created (IDs only):**
- Users: super admin 3, trainee B 4, coach 5 (trainee A 2 already existed).
- Plans 1–2; subscriptions 1–3 (subscription 2 canceled for the access test).
- Relationship 1; vouchers 1–7.
- Coach program 1, assignment 1, nutrition plan 1; trainee A's own nutrition plan 2.
- Food-log entries 1 and 3 (entry 2 deleted in the delete test).
- IDs and purposes: git-ignored `backend/storage/app/private/staging-qa-inventory.json`.

**Results on real staging data (device, API, web dashboards)**
| Workflow | Status | Evidence |
|---|---|---|
| Meal logging: save, edit, delete, totals 334→244→91 kcal, validation, persistence, server record | **PASS** | `screenshots/qa-e2e/ar-08…ar-15`, `logs/Q07` |
| Vouchers: rules, eligibility, expiry, inactive, other-trainee, reuse, 100% redemption | **PASS** (non-payment) | `logs/Q04`, `Q05` 15/15, `Q06` 2/2, `Q10` |
| Checkout: quotes, payable refused (503 `payments_unavailable`), zero-amount activation with receipt OMR-2026-000001 | **PASS** | `logs/Q05`, `qa-e2e/ar-01…ar-07` |
| Paymob sandbox payments, webhooks, pending/failed/refund | **BLOCKED** (Paymob off by design) | automated tests only (210) |
| Subscription lifecycle: grants, activation, admin cancel, access control | **PASS** | `logs/Q04`, `Q07` |
| Role isolation: trainee vs trainee, coach scope, admin-only endpoints, web cross-role | **PASS** | `logs/Q07` 32/32, `Q08`, `Q10` |
| Coach: API program, assignment, nutrition; web dashboard AR/EN; trainee sees coach content | **PASS** | `logs/Q08` 12/12, `Q10`, `qa-e2e/ar-16/17` |
| Super admin: API and web dashboard AR/EN (users, plans, vouchers, payments, receipts, audit) | **PASS** | `logs/Q04`, `Q10` (dashboards 55/55) |

**Automated tests**
- Flutter **908/908** (`logs/F10`).
- Backend unchanged since `logs/B09` (2060/2060), so not re-run.

**Build 8** (`logs/A09`): ALL CHECKS PASSED. SHA-256 `626a55abdc43359fa7aa7ea875e016551fbba1c2e4c60de3c4a165284e208011`; installed; no crashes.

**Fixed in this phase**
- The app's empty nutrition tabs couldn't be pulled to refresh. Fixed and verified on the device.
- The staging queue worker never restarted after its 1-hour limit. Fixed in the start script; takes effect at the next staging start.

**Open**
- Staging email delivery fails (SMTP error). Needs your Mailtrap settings.
- Low items: dashboard date order, plan-card price digits, and the subscriptions screen reload delay.

**Readiness:** ready for more staging testing. Not yet for beta testers: needs a stable host, working email, committed work and legal pages. Not for production.

## 14. Free hosting migration (Render + Neon), started 2026-11-23 22:40 PST
Details: `reports/FREE_HOSTING_MIGRATION_REPORT.md`, `FREE_HOSTING_SETUP_GUIDE.md` and `FREE_HOSTING_ROLLBACK_GUIDE.md`.

**Done so far**
- **Audit:** the staging database is already a dedicated **Neon** project (PG 18.7, 15.8 MB, 67 tables, 1,392 rows), so the move is zero-copy. Render will use the same database.
- **Backup:** verified (`pg_dump` custom format, readable, all 67 tables): `D:\FitnessApp-backups\hosting-migration-20261123\`.
- **Integrity:** 149 foreign keys with 0 orphan rows; 374 foods / 381 portions; 0 pending migrations.
- **Free tiers verified on the official pages:** Render sleeps after 15 min (about 1 min to wake) and has an ephemeral disk; no free workers, cron or disks. Neon gives 1 GB/project, 100 CU-h/month and scale-to-zero.
- **New upload guard:** `FILESYSTEM_PERSISTENT=false` on Render refuses uploads instead of losing them (backend 2062/2062).
- **Independent security review: PASS** after fixes (2026-11-25):
  - High: forged `X-Forwarded-For` could bypass the rate limits. Fixed with `TRUSTED_PROXIES=PRIVATE_SUBNETS` and trusting only the XFF and Proto headers.
  - Medium: no access log (reset tokens), and migrations are opt-in.
  - Low: blocking production check, strict hosts, own queue name, and equal-time web login.
  - Backend **2064/2064**; web-login suites 127/127.
- **APP_KEY:** generated by Render (`generateValue`) and never seen or stored anywhere else.

**Status (2026-11-25):**
- Committed and **pushed to `origin/staging`** with your approval (`bc3e49b`, `b9ad0cf`, `bd90f3d`, `06bd7c7` and the docs commit; `main` untouched).
- A deploy blocker was found and fixed first (`06bd7c7`): Render's health check uses an internal Host and got 400 from the strict host list. Backend **2068/2068**; independent security review PASS.
- What's left: your Render sign-in and Blueprint (`DB_URL` pasted by you), then hosted smoke tests and build 9. Details: `reports/FREE_HOSTING_MIGRATION_REPORT.md`.
