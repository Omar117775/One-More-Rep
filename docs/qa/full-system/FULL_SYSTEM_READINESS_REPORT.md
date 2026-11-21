# Full-system readiness report (2026-11-18)

Created 2026-11-18 as the consolidated verdict of the QA run of 2026-11-17/18 (this file did not exist before). Evidence and per-phase detail: `FINAL_QA_SUMMARY.md` (section "QA run 2026-11-17 / 18"), `BACKEND_QA_REPORT.md`, `FLUTTER_QA_REPORT.md`; defects: `../RELEASE_QA_PLAN.md` section 5.

## Verdict

| Target | Verdict |
|---|---|
| **Internal testing (debug build on emulator or device against a local or staging backend)** | **READY.** All automated suites pass; trainee, coach and super admin workflows, payments, activation codes and Flutter-to-dashboard integration pass end to end; no open S1 or S2 defects (the only S2 items are fixed or accepted by decision). |
| **Signed release APK / AAB** | **NOT READY: BLOCKED on the owner signing step.** No upload keystore, no `mobile/android/key.properties`, no `upload-cert.sha256` pin exist on this machine (only Android debug keystores were found; nothing generated or replaced). The only release artifact is UNSIGNED. |
| Production | Not assessed as ready: owner steps below (signing, `expose_php = Off`, legal URLs, Play listing) remain. |

## Automated evidence (last runs)

| Suite | Result |
|---|---|
| Backend full suite (SQLite) | 1832 tests, 17076 assertions, exit 0 (2026-11-17, after the QA command was added) |
| Provisioning tests after the 2026-11-18 port fix | 15 tests, 180 assertions, pass (targeted: only the guard changed) |
| PostgreSQL integration | 224 tests, 1486 assertions, exit 0 via `vendor/bin/phpunit -c phpunit.integration.xml` |
| Flutter | `flutter analyze` no issues; `flutter test` 823 pass |

## Decisions recorded 2026-11-18

- **Online-only for this release (QA-1117-09).** No offline workout sync. Verified: an interrupted workout is kept (state preserved under the "Connection Lost" gate, unsent sets restored after an app kill, exactly one session after reconnect) and the user gets a clear connection error with Retry.
- **Dashboard timestamps are UTC (QA-1117-03).** Documented in `docs/architecture/COACH_DASHBOARD.md`; behaviour unchanged pending approval.
- **`expose_php = Off` required in production (QA-1117-05).** Documented in `docs/operations/PRODUCTION_READINESS.md`; production configuration not changed.
- **Provisioning guard port allow-list (QA-1117-07).** Fixed with regression tests (`DEV_PROVISION_PORTS`, default 5432).

## QA accounts (local dev database `one_more_rep` only)

| Email | User id | Role | Active | Verified |
|---|---|---|---|---|
| qa-admin@onemorerep.fit | 11 | super_admin | yes | yes |
| qa-coach@onemorerep.fit | 12 | coach | yes | yes |
| qa-trainee@onemorerep.fit | 13 | trainee | yes | yes |

Passwords are only in `backend/storage/app/private/qa-credentials.json` (git-ignored, ACL limited to the owner account); delete it after QA.

## Release artifact status

- `mobile/build/app/outputs/apk/release/app-release-unsigned.apk`: 24,709,402 bytes, x86_64, R8 applied, **UNSIGNED** (apksigner "DOES NOT VERIFY", install refused).
- `mobile/build/app/outputs/flutter-apk/app-release.apk` is a byte-identical copy of that unsigned file. Do not distribute it; it is overwritten by the signed build below.

## Exact remaining steps for a signed release APK (owner)

From `docs/release/ANDROID_RELEASE_CHECKLIST.md` section 4. Do these on the owner's machine; nothing here was run by QA.

1. Choose a secure folder **outside** `D:\FitnessApp` (for example an encrypted drive).
2. Create the upload key and `key.properties` (passwords typed at a secure prompt, never on the command line):
   `cd D:\FitnessApp\mobile`
   `powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "<SECURE_ABSOLUTE_FOLDER_OUTSIDE_REPO>"`
   It writes `android\key.properties` (git-ignored) and the public pin `android\upload-cert.sha256`.
3. Back up the `.jks` and its password immediately (password manager plus encrypted offline copy). Losing it requires a Play upload-key reset.
4. Bump `version:` in `mobile/pubspec.yaml` (currently `1.0.0+1`) for every Play upload.
5. Build and verify the signed APK and AAB (https API only):
   `powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<api-host>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"`
   It must end with **ALL CHECKS PASSED** (signature v2, one signer equal to the pinned certificate, package `com.onemorerep.mobile`, not debuggable, version matches pubspec).
6. Artifacts: `mobile\build\app\outputs\flutter-apk\app-release.apk` (device test: `adb install -r`), `mobile\build\app\outputs\bundle\release\app-release.aab` (Play, only after publication approval), `mobile\build\release-verification.txt`.
7. Install-test the signed APK on a physical arm64 device against the staging https API (plan section 2), then commit the public pin `android\upload-cert.sha256` (never `key.properties` or the `.jks`).

## Open items after this run

| ID | Item | Owner |
|---|---|---|
| Signing | Upload keystore and `key.properties` (steps above) | owner |
| QA-1117-03 | Approve dashboard timezone behaviour (viewer timezone or explicit UTC label) | owner |
| QA-1117-05 | Apply `expose_php = Off` on the production host | owner |
| QA-1117-06, QA-1117-10 | Copy inconsistencies (S4) | unassigned |
| QA-1117-11 | Emulator on this PC needs `-gpu host -feature -Vulkan` (environment only) | owner |
| Not tested | TalkBack spoken output, reduced motion, low-end device, iOS, Firefox/Safari, password-reset e-mail, invite forced password change | next QA cycle |
