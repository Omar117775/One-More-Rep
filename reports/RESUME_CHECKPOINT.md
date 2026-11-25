# RESUME CHECKPOINT — Backend connectivity diagnosis and repair (One More Rep)

Saved: 2026-11-23 16:50 (laptop local time), at the user's request before an immediate shutdown.
**Status: COMPLETE** (resumed 2026-11-23 ~16:57, finished ~17:35; outcome in §10 below). Sections 1–9 are kept as the paused-state record.

_Paused-state summary (historical):_ **Status: PAUSED, NOT FINISHED.** Root cause **CONFIRMED** and fixed in code. A release build (build 5) loaded real backend data on the emulator in Arabic. Remaining verification is listed in §8.
Branch `staging`. `main` untouched. **Nothing committed, pushed, stashed, reset or reverted.**

Evidence folder: `releases/android-staging/20261122-arabic-l10n/`. Logs are in `logs/` (C01–C06, S17–S18, N04, A06, E09, F06); screenshots are in `screenshots/connection/`.

---

## 1. Original task (user request, 2026-11-23)
The user reported:
- The app opens but appears disconnected from the backend: backend data is not appearing or loading, and it behaves as if the API connection is unavailable.

The request has three parts:
1. Diagnose and fix the cause, not just explain it.
   - Inspect the whole path: Flutter → API config → network/DNS/TLS → Laravel API → database → response → parsing/state → UI.
   - Reproduce with real diagnostics.
   - Fix the root cause without workarounds: no hardcoded tunnel URL, no disabled TLS, no weakened auth, no production data or credentials, no fake data. Keep the staging architecture.
2. Verify end-to-end: backend health, DB connectivity, API responses, emulator connectivity, app restart, real data for these screens:
   - dashboard
   - Nutrition Library
   - workout
   - profile/subscription
   - Arabic and English modes
   - logs
3. Update the QA report with all of the following:
   - root cause, error/HTTP status and files changed;
   - backend, tunnel and URL state, plus API health and emulator results;
   - before/after screenshots, tests, data visible and remaining issues.

Constraints:
- Stay on `staging` and don't touch `main`.
- No reset, clean, stash, revert, commit or push.
- Preserve all uncommitted work.
- No secrets in output.

## 2. Suspected causes investigated (all checked)
- Backend running?
- Local staging (`php -S` on 127.0.0.1:8081) running?
- Cloudflare quick tunnel running?
- API base URL correct or expired?
- DNS, TLS, cleartext.
- Routes, auth/tokens, CORS, rate limits.
- Database.
- JSON parsing; errors swallowed or empty states in Flutter.
- Stale environment config; regression from the localization/release changes.

## 3. Confirmed root cause
**The build-4 release APK compiled in the API base URL `https://differences-adapters-wrapping-approximate.trycloudflare.com/api/v1`.** That was a Cloudflare *quick tunnel* host, which exists only while that tunnel process runs. Local staging and the tunnel were stopped at the end of the previous session (`logs/S16`), so the host stopped resolving. A new tunnel always gets a new random host, so the installed APK could never reconnect.

Proof:
- **Laptop** (`logs/C01`):
  - nothing listening on 8081, and no php/cloudflared process;
  - `nslookup` → **Non-existent domain** (router DNS and 1.1.1.1);
  - `curl` → **error 6 "Could not resolve host"**, `http_code=000`;
  - control: `https://www.cloudflare.com/` → 200, so the internet worked.
- **Emulator** (`logs/C02`):
  - `ping: unknown host` for the tunnel host;
  - control: `www.cloudflare.com` resolves and TCP 443 is open.
- **Failure point:** the failure happened at DNS, before any HTTP. No HTTP status exists (no 401/403/404/419/422/429/500).
  - In the app: `SocketException: Failed host lookup` → `NetworkFailureKind.dnsFailure`.
- **App screen before the fix** (`screenshots/connection/before-01-launch-12s.png`):
  - full-screen "Connection Lost" (انقطع الاتصال) with "**No internet connection. Turn on Wi-Fi or mobile data.**";
  - that is misleading: Wi-Fi worked, and only the server host was gone.
- **App logs** (`logs/C03`): no crash; the release build logs no API errors by design.
- **Not caused by** the localization, backend or API code changes. The backend, DB, routes and auth all work (§5).

Contributing defect, now fixed:
- The app mapped a host-lookup failure with the network up to "No internet, turn on Wi-Fi", which pointed testers at their Wi-Fi.

Not deployed:
- The intended permanent staging host `https://one-more-rep-staging.onrender.com` answers 404 with `x-render-routing: no-server` (`logs/C04`), so the local quick tunnel is the only staging.

## 4. Fixes already made (exact files)
1. `mobile/lib/core/connectivity_service.dart`
   - `_probe()`: `dnsFailure` no longer sets `ConnectivityState.noNetwork`. It is `backendUnreachable` unless the interface is down. A comment explains the incident.
2. `mobile/lib/localization/connection_strings.dart`
   - New field `serverUnreachable`:
     - EN: "Unable to reach One More Rep servers. Check your connection and try again."
     - AR: "تعذّر الوصول إلى خوادم One More Rep. تحقق من اتصالك وحاول مرة أخرى."
   - `statusLine()`, `forKind()` and `messageFor()` map `dnsFailure` to "unreachable", no longer to "no internet".
3. `mobile/lib/core/api_exception.dart`
   - The English fallback message for `dnsFailure` is now the new text, so `networkKindOfMessage()` still round-trips it.
4. Tests (regression):
   - `mobile/test/connectivity_service_test.dart`:
     - "interface up but backend host not found is backendUnreachable";
     - new "host lookup failure recovers once the backend host resolves again".
   - `mobile/test/connection_gate_test.dart`:
     - the Arabic gate test now expects `statusUnreachable` for a host-lookup failure;
     - new "network interface down shows the no-internet status".
   - `mobile/test/error_classification_test.dart`:
     - dnsFailure copy updated;
     - statusLine cases;
     - new "a host-lookup failure never tells the user to turn on Wi-Fi".
5. `mobile/scripts/release/build-release.ps1` (CRLF kept)
   - New `-ApiTimeoutSeconds` (0–300, compiles `API_TIMEOUT_SECONDS`).
   - New pre-build API health check: `<ApiBaseUrl>/health` must return `status=ok, service=one-more-rep`, or the build is refused. `-SkipApiHealthCheck` overrides it.
   - Verified: the script refuses the expired build-4 URL ("remote name could not be resolved") before any build step (`logs/C05`).
6. Docs:
   - `docs/qa/deployment-release/flutter-staging-build.md`: new parameters, and "When the tunnel URL changes" now covers the incident and the fix procedure.
   - `docs/qa/deployment-release/cloudflare-tunnel-setup.md`: new section "Incident (2026-11-23)".
7. Runtime actions:
   - Staging restarted with the official script (`logs/S17`). New URL: `https://protocols-serum-cabin-that.trycloudflare.com/api/v1`.
   - Release **build 5** built with the official script (`logs/A06`) and installed on the emulator (`logs/E09`).
   - Staging was **stopped again** for the shutdown (`logs/S18`), so **build 5's URL is now dead too** (see §7).

### Build 5 (installed on the emulator before shutdown)
- `releases/android-staging/20261122-arabic-l10n/apk/one-more-rep-1.0.0+1-staging-release.apk`:
  - 60,222,010 bytes, SHA-256 `5a77354dabf15584411bf99868d03db9b85ad7dffb729d4f4e26158399f995e7`;
  - `com.onemorerep.mobile` 1.0.0 (versionCode 1), release, not debuggable, pinned upload certificate;
  - **ALL CHECKS PASSED**.
- AAB: SHA-256 `c6ba4e987a97888d3f90fb15bd3a907571ca6ad1c851685b9c0311d58d448561`. Split APKs and `SHA256SUMS.txt` are alongside.
- `build-info/release-verification.txt` and `build-info/dart-symbols-1.0.0+1` belong to build 5.
- Build 4 was moved, not deleted, to `apk/superseded-build4-20261123-1636/`, with its symbols and verification.
- Compiled-in host check (`logs/E09`): only `https://protocols-serum-cabin-that.trycloudflare.com/api/v1` is present in `libapp.so`.

## 5. Tests and commands executed (actual results)
| Check | Result | Evidence |
|---|---|---|
| Focused Flutter tests (connectivity_service, connection_gate, error_classification, localization_completeness) | **74/74 passed** | console |
| `flutter analyze` | **No issues found** | console |
| Full `flutter test` after the fix | **895/895 passed** (892 earlier + 3 new) | `logs/F06` |
| build-release.ps1 with the dead URL | Refused before building (exit 1) | `logs/C05` |
| Staging preflight | All checks passed, including **DB connection OK** (Neon, PostgreSQL 18.7), 67 tables, 103 migrations | `logs/S17` |
| Local health `http://127.0.0.1:8081/api/v1/health` | 200 `{"status":"ok","service":"one-more-rep","api":"v1"}` | `logs/N04` |
| Tunnel health (HTTPS) | 200; `ssl_verify_result=0`; cert CN=trycloudflare.com, issuer Google Trust Services WE1, valid to 2027-01-03 | `logs/N04` |
| `GET /auth/me` without a token | 401 `{"code":"unauthenticated"}`; with `Accept-Language: ar` an Arabic message and `Content-Language: ar` | `logs/N04` |
| Invalid bearer token | 401 | `logs/N04` |
| DB path: login with a non-existent example.com account | 422 generic "credentials do not match" (9.6 s) | `logs/N04` |
| `/admin` through the tunnel | 404 (dashboards not exposed) | `logs/N04` |
| Emulator → new host | DNS resolves (104.16.231.132), TCP 443 open; old host still unknown | `logs/C06` |
| Cleartext | Not involved: the release manifest has no cleartext flag (https only); debug/profile allow cleartext for local dev only | source |
| Release build 5 | Built, ALL CHECKS PASSED | `logs/A06` |
| Install build 5 (`adb install -r`, data kept) | Success | `logs/E09` |

**On-device results, build 5, Arabic, saved session token still valid (no login needed):**

| Screen | Result | Screenshot |
|---|---|---|
| Home | **Real data**: "مساء الخير — QA Trainee AR", ٢٣ نوفمبر ٢٠٢٦, 30-day analytics (0%, no workouts/cardio/measurements: the test account is empty) | `after-02-home-ar-loaded.png` (`after-01` = loading) |
| Nutrition tab | Coach-plans empty state from the server | `after-03-nutrition-ar.png` |
| Food log | Totals ٠, empty day | `after-04-food-log-ar.png` |
| Food search "apple" | **Real Nutrition Library rows** with Arabic names and Arabic numerals (تفاح فوجي ٦٥ سعرة لكل ١٠٠ جم, جالا ٦١, هوني كريسب ٦٠, جراني سميث ٥٩, أحمر ديليشس ٦٢) | `after-05-food-search-apple-ar.png` |
| Food detail sheet | Server portion "١ حصة مرجعية (RACC) (١٤٠ جم)", ٩١ سعرة | `after-06-food-detail-ar.png` |
| Observation | After the app returned to the foreground, the gate briefly showed "انتهت مهلة الاتصال" (connection timed out), then recovered by itself. Measured local health at that moment: **45.1 s**, then 6.9 s, then 1.9 s (the single-threaded `php -S` was busy). The app's health probe uses a fixed **5 s** timeout (`ConnectivityService.healthTimeout`), shorter than `API_TIMEOUT_SECONDS=90`. | `after-08-resume-timeout-gate.png` |

## 6. Git state at pause
- Branch **`staging`**. HEAD `7520c11` ("build(ios): One More Rep iOS config, icons, launch screen and unsigned staging IPA workflow"). **No commits made.**
- Working tree:
  - **261 tracked files modified** (255 before this task);
  - **53 untracked entries**;
  - **0 staged, 0 deleted**.
- Files touched by this task:
  - tracked `M`: the 3 lib files, the 3 test files and `build-release.ps1` from §4;
  - untracked: `docs/qa/deployment-release/*.md`, `reports/`, `releases/`.
- All of the user's earlier uncommitted work is untouched.

## 7. Runtime state at pause (relevant for resuming)
- **Local staging: STOPPED** cleanly (`logs/S18`): no listener on 8081, no cloudflared, `staging-pids.json` removed, so the start script will run.
- **The build-5 tunnel URL `protocols-serum-cabin-that` is DEAD.** Restarting staging gives a NEW random URL, so **build 5 must be rebuilt (build 6)** for that URL. This is the same structural limit that caused the incident.
- **Emulator `Pixel_7_API_35`: powered off cleanly** (`adb shell reboot -p`, no forced kill).
  - Build 5 is installed with the trainee session saved.
  - Gboard has English + Arabic (Egypt).
  - The AVD is on `D:\AndroidAVD` (junction at the old path).
- No builds or tests running. No background processes left.

## 8. Exact next steps after restarting
1. Read this file. Check it against the repo:
   - `git status` (expect 261 M / 53 ??);
   - `git diff -- mobile/lib/core/connectivity_service.dart mobile/lib/localization/connection_strings.dart mobile/lib/core/api_exception.dart mobile/scripts/release/build-release.ps1`.
2. Boot the emulator **without wiping**, in the background:
   `D:\Android\Sdk\emulator\emulator -avd Pixel_7_API_35 -gpu host -no-snapshot-load -no-snapshot-save -no-boot-anim`
3. Start staging and note the printed `STAGING API BASE URL`:
   `powershell -ExecutionPolicy Bypass -File D:\FitnessApp\deploy\local-staging\start-local-staging.ps1`
   The preflight checks the DB; save the output as `logs/S19-...`.
4. Rebuild with the project script (≈5 min); it refuses a URL whose `/health` fails:
   `cd D:\FitnessApp\mobile; powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl <NEW_URL>/api/v1 -TermsUrl https://onemorerep.invalid/terms -PrivacyUrl https://onemorerep.invalid/privacy -ApiTimeoutSeconds 90 -ExpectedCertSha256 61158cd51f243ba720b680e4cb0790464cd804804c7cb197a92c981b0fd5d3cf`
   - Move build 5 to `apk/superseded-build5-<stamp>/` (APKs, AAB, SHA256SUMS, `build-info/release-verification.txt`, `build-info/dart-symbols-1.0.0+1`).
   - Copy the new outputs from `mobile/build/app/outputs/...` and `mobile/build/symbols/android/1.0.0+1`, then regenerate `SHA256SUMS.txt`.
5. `adb install -r apk/one-more-rep-1.0.0+1-staging-release.apk` and check the compiled-in host in `libapp.so`.
6. Finish the device verification still **PENDING**:
   - Arabic: Workout tab data; Profile and Subscriptions screens (subscription status from the server); re-check Home and the Nutrition search on build 6.
   - **English mode** (Settings → Language, or the toggle): Home (name and date), food search ("oats" or "apple"), food detail, Workout, Profile/Subscriptions.
   - Save the build-6 logcat (`logcat -d --pid=<pid>`): no crash and no connection failures.
   - Before/after screenshots exist; add the English ones under `screenshots/connection/`.
7. Investigate the **5 s health-probe timeout** against slow staging (false "connection timed out" gates).
   - Where it lives: `ConnectivityService(healthTimeout: 5 s)` default and the construction in the app controller or main.
   - Decide whether to tie it to the configured request/connect timeout. If you change it, add a test, re-run the focused and full Flutter tests, then rebuild.
8. Update `reports/ONE_MORE_REP_FULL_QA_REPORT.md` §11 with the final results, then copy it to `releases/.../reports/`.
9. When testing ends, stop staging with `deploy\local-staging\stop-local-staging.ps1`, unless the user wants it left running. The PC must stay awake while staging runs.

**Proof that backend data loads in the app** (must hold on the rebuilt APK):
- Home shows the server's user name "QA Trainee AR" and the 30-day analytics block, not the Connection Lost screen.
- Food search returns Nutrition Library rows with server values (e.g. Fuji apple 65 kcal/100 g) in both languages.
- The food detail shows the server portion (RACC 140 g).
- Workout and Profile/Subscriptions load server states without an error panel.
- Logcat shows no crash. The staging web log shows the requests.

## 9. Blockers and user actions
- **Permanent fix needs the owner:** a stable staging host, either the Render service from `render.yaml` (not deployed) or a named Cloudflare tunnel on an owned domain. Both need the owner's accounts. Until then, **every PC restart or staging stop kills the URL**, and the APK must be rebuilt and reinstalled.
- Local staging is slow (single-threaded `php -S` + remote Neon). That is why the build uses `-ApiTimeoutSeconds 90`, and why the 5 s health probe can falsely time out.
- Still blocked from the earlier QA, unrelated to connectivity: meal logging (no subscription), vouchers/Paymob checkout (no plans, Paymob off), coach/admin screens (no staging super admin).
- If the trainee token ever expires (Sanctum default 7 days), sign in with the safe staging test account `qa.trainee.ar1122@example.com`. Its credentials are git-ignored in `backend/storage/app/private/staging-qa-trainee.json`; never print them.
- Emulator tips:
  - On the first tap in a text field, Gboard may show a "stylus handwriting" tutorial: tap **إلغاء** (Cancel).
  - Don't press BACK repeatedly: it leaves the app into Gboard settings.

## 10. Resume outcome (2026-11-23, after the restart) — COMPLETE
- Checkpoint verified against the repo before resuming:
  - git 261 M / 53 ?? / 0 staged on `staging`;
  - the code fixes, logs and the build-5 hash all matched;
  - no processes were running.
- The build-5 host failed exactly as predicted after the shutdown (`logs/N05`, `logs/C07`).
- On the device, build 5 then showed the corrected "Unable to reach One More Rep servers" message (`fixmsg-01-build5-expired-host-ar.png`).
- Staging restarted (`logs/S19`: preflight all PASS, DB OK). URL `https://ordering-aims-cet-establishment.trycloudflare.com/api/v1` (`logs/N05`).
- **Pending item 7 (health probe) done:**
  - `mobile/lib/core/app_controller.dart` now passes `healthTimeout: apiRequestTimeout`.
  - 2 new regression tests (`connectivity_service_test.dart`, `connection_gate_test.dart`).
  - Device check: with the server busy (health 6.7 s), the app stayed usable for 40 s with no gate (`logs/C08`).
- Tests:
  - focused 35/35;
  - `flutter analyze` clean;
  - **full suite 897/897** (`logs/F07`).
- **Build 6:**
  - ALL CHECKS PASSED (`logs/A07`), SHA-256 `f36a48155c310baf9443f20bb27d26cdccc24b108ba419df2f509d736a49a49b`;
  - build 5 archived in `apk/superseded-build5-20261123-1709/`;
  - installed (`logs/E11`).
- **Pending item 6 (device verification) done.** Real backend data was shown on these screens:
  - Arabic: home, workout and exercise catalog, profile, subscriptions, food search;
  - English: home after a cold restart, food search "oats", food detail, workout, subscriptions;
  - logcat: no crash (`logs/E12`);
  - the app was returned to Arabic.
- **Item 8 done:** QA report §11 rewritten as final; §1, §6, §9 and §10 updated; release copy refreshed.
- **Item 9:** staging and the emulator were **left running on purpose**, so the installed build 6 keeps working. Stopping staging (or a restart or sleep) kills the URL. To stop it, run `deploy\local-staging\stop-local-staging.ps1`.
- `screenshots/connection/after-07-workout-ar.*` was renamed to `after-07-misnavigation-gboard-settings-not-workout.*`, because it showed the keyboard settings, not the Workout tab.

## 11. Later session (2026-11-23 evening): remaining QA — COMPLETE within the read-only scope
- Build 7 is current (the connectivity fixes plus the localization fixes). Staging is still running at the same URL.
- See `reports/REMAINING_QA_COMPLETION_REPORT.md` for results, blockers and next steps.
- To resume after a restart, follow the runbook in `docs/qa/deployment-release/flutter-staging-build.md`.
