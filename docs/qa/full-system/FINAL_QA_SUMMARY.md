> **2026-11-12 (final pass):** 21/21 defects fixed (new D20 Medium, D21 High; both device-verified). Screens 39 PASS / 3 PARTIAL / 4 BLOCKED / 0 NOT TESTED. Async AI plan generation implemented (live Ollama: valid 3-day plan in 246 s). Videos A, B, C re-rendered and full QC PASS. Flutter 783/783, backend 1753/1753, PostgreSQL 220/220. Not release-ready: real phones, keystore password, production URLs, coach/payment fixtures (Super Admin token) and the dev-DB migration are owner actions. See `docs/release/RELEASE_READINESS_REPORT.md`.

> **2026-11-12:** D14 device-verified; D19 (language not persisted) fixed and device-verified; 19/19 defects fixed; Flutter 762/762. Video A re-rendered; B and C pending (render stopped by memory pressure). See `docs/release/RELEASE_READINESS_REPORT.md`.

> **Cycle 2 update (2026-11-11, night):** D14 and D15 are fixed (18/18 defects fixed; D14 not yet device-verified). Backend 1712/1712, Flutter 753/753, PostgreSQL integration 218/218. The current status and next steps are in `docs/release/RELEASE_READINESS_REPORT.md`. The figures below are from cycle 1.

# Final QA summary (2026-11-11)

## Final status: **PARTIALLY VERIFIED — TEST COVERAGE INCOMPLETE**

No Critical defects remain, and every High defect found is fixed and verified. The status is not "ready for release-candidate testing" because:
- the coach, payment/receipt and expired-subscription experiences were not tested on a device;
- AI plan generation is blocked on the available hardware;
- there was no real-phone run;
- the signed release build still waits on the owner's keystore.

## Backend
- **Endpoints:** 210 discovered. 210 covered by automated tests (1709/1709 passing; one test added for a previously untested coach API route). 54 exercised live from the emulator, with 0 failing at sign-off.
- **Security:** findings D16 (High), D10 (Medium), D11, D12, D7 (Low), all fixed. One provenance observation for the owner. Details in `SECURITY_AUDIT_REPORT.md`.
- **Database:**
  - PostgreSQL 18.6, 62 tables, integration suite 217/217.
  - D3 and D9 (timezone and timestamp integrity) fixed.
  - Read-only orphan and `EXPLAIN` sweeps were not run (owner approval per database command).

## Flutter
- **Screens:** 46 discovered.

  | Status | Screens |
  |---|---|
  | PASS on the device | 32 |
  | PARTIAL | 3 |
  | NOT TESTED | 8 |
  | BLOCKED | 3 |

- **UI:** D1, D17 fixed.
- **Navigation, focus and session:** D5, D7 fixed.
- **Localization:** D13, D18 fixed; D14 open; Arabic food names missing (data).

## Integration
- **End-to-end journeys:** 19 run; 18 PASS (several after fixes); 1 BLOCKED (AI plan generation).
- **API ↔ database ↔ Flutter consistency:** verified by reading every write back through the API and comparing it with the UI.
- **Offline:** recovered automatically in 7 s without logout.
- **AI:** real qwen2.5:3b answers in English and Arabic (24–65 s); meal parse and confirm with database-only nutrition; clean failure handling after D10, D11 and D12.

## Automated testing

| Check | Result |
|---|---|
| Laravel feature/unit | 1709 / 1709 (16,173 assertions) |
| PostgreSQL integration | 217 / 217 |
| Flutter | 743 / 743 |
| `flutter analyze` / Pint | clean / clean |
| Debug build | built and installed |
| Release build | needs the owner keystore (unchanged) |

## Defects

| Severity | Found | Fixed | Remaining |
|---|---|---|---|
| Critical | 0 | 0 | 0 |
| High | 5 | 5 | 0 |
| Medium | 5 | 5 | 0 |
| Low | 8 | 6 | 2 (D14, D15) |

## Marketing campaign
See `docs/qa/marketing-presentation/reports/VIDEO_QA_REPORT.md`.

| Video | Path | Duration | Size | Spec |
|---|---|---|---|---|
| A: main ad | `docs/qa/marketing-presentation/final/one-more-rep-spartan-main-ad.mp4` | 73.0 s | 14.3 MB | 1080×1920 |
| B: full presentation | `docs/qa/marketing-presentation/final/one-more-rep-full-flutter-presentation.mp4` | 4:05 | 51.5 MB | 1920×1080 |
| C: teaser | `docs/qa/marketing-presentation/final/one-more-rep-spartan-teaser.mp4` | 15.0 s | 6.7 MB | 1080×1920 |

- **Encoding:** all three are H.264 High at 30 fps with AAC 48 kHz stereo, at −16 LUFS. No unintended black or frozen frames.
- **Editable source:** `docs/qa/marketing-presentation/source/` (FFmpeg pipeline scripts, generated assets, filter graphs, typography text, soundtracks).

## Owner actions
1. Watch the three videos at normal speed, then approve or request edits. No upload was made anywhere.
2. Decide on D14 (numerals and plurals) and D15 (Arabic alias matching).
3. AI: set CPU-appropriate timeouts in `.env`, and provide AI hardware (or asynchronous generation) for plan generation.
4. Confirm the admin-code provenance (`source: admin_grant`).
5. Approve the FNDDS and exercise-content imports.
6. For the remaining device tests, provide a coach test account and payment fixtures.
7. Run real-phone acceptance (`docs/qa/DEVICE_TEST_PLAN.md`).
8. Create the keystore, then build and verify the signed release.
9. Revoke the QA trainee token when QA ends.

---

# QA run 2026-11-17 / 18 (release QA plan, full system)

## Final status: **Internal testing READY; signed release NOT READY (owner signing step); no open S1 defects** (updated 2026-11-18)

Scope: Flutter trainee app on the OneMoreRep Android emulator (Android 15, API 35, x86_64), Laravel API, PostgreSQL, Coach and Super Admin web dashboards. Dedicated QA accounts qa-admin@, qa-coach@, qa-trainee@onemorerep.fit (created by the new create-only `dev:provision-qa-accounts`; no existing account modified). Details: `BACKEND_QA_REPORT.md`, `FLUTTER_QA_REPORT.md`, defect log in `../RELEASE_QA_PLAN.md`.

## Phase status

| Phase | Status | Evidence |
|---|---|---|
| Baseline and environment | PASS | ADB, emulator, PHP 8.5.12, Flutter 3.47.8, PostgreSQL verified; existing working-tree changes preserved |
| Backend suite (SQLite) | PASS | 1832 tests, 17076 assertions, exit 0 (after backend changes) |
| PostgreSQL integration suite | PASS | `vendor/bin/phpunit -c phpunit.integration.xml`: 224 tests, 1486 assertions, exit 0 |
| PostgreSQL exit-code diagnosis | RESOLVED | artisan form exits 1 because Collision appends a second `--configuration`; PHPUnit warns "Option --configuration cannot be used more than once" (hidden by `laravel/pao`). Doc fixed (QA-1117-08) |
| Flutter static analysis and tests | PASS | analyze: no issues; 823 tests pass |
| Role and permission verification | PASS | live API role matrix; guests 401 |
| Trainee workflows on emulator | PASS (after fixes) | login, restart persistence, token revocation, coach program, workout logging, EN/AR RTL, 200 percent font, draft restore after app kill |
| Offline mode | FAIL against plan (by design) | cold start: clear Connection Lost state (PASS); offline logging impossible because of the global ConnectionGate (QA-1117-09, product decision); reconnect after kill and network flap: exactly one session, no lost set (PASS) |
| Payments | PASS | submit, reject with reason, exact-amount approval, receipt, double approve 409, tampering 422, duplicate reference blocked at approval (409) |
| Activation codes | PASS | shown once, reissue revokes old, single redemption, generic 422 for reuse, wrong user, malformed |
| Coach dashboard | PASS | 8 pages 200; roster shows only own trainee; unrelated trainee 404; admin pages 403; nutrition plan created via web form reaches trainee API (read-only for trainee); XSS escaped; Flutter-logged session and PRs visible to coach |
| Super Admin dashboard | PASS | 25 pages 200 with CSP; plan edit and deactivate via web reflected in API and hidden from trainees; double approve shows "already reviewed"; payments, receipts and audit pages show this run's records |
| Web auth and security | PASS | guests and trainees redirected to login; trainee web login refused; CSRF 419; login rate limit 429 after 5 |
| API integration (Flutter to API to PostgreSQL to dashboards) | PASS | session logged on emulator visible via trainee API, coach API and coach dashboard |
| Unsigned release build | PASS (build validation only) | `mobile/build/app/outputs/apk/release/app-release-unsigned.apk`, 24,709,402 bytes (23.56 MB), R8 mapping produced. UNSIGNED: does not verify, install refused. Not a signed release test |
| Signed release fail-fast | PASS | build refuses without `android/key.properties` |
| Signed release installation | BLOCKED | no upload keystore / `key.properties` (owner) |
| TalkBack spoken output, reduced motion, low-end device, iOS, Firefox/Safari, responsive viewports, password reset e-mail, invite forced password change | NOT TESTED | outside what this environment could exercise in this run |

## Defects from this run

| ID | Sev | Status |
|---|---|---|
| QA-1117-01 segmented controls not activatable by screen readers | S2 | Fixed, test, verified on emulator |
| QA-1117-02 unlabeled password visibility toggles | S3 | Fixed, test |
| QA-1117-04 workout started_at equalled completed_at | S3 | Fixed, test, verified on emulator (77 s session) |
| QA-1117-08 integration-suite command in plan exits 1 | S3 | Fixed (doc) |
| QA-1117-09 offline logging required by plan but app is online-only | S2 | Accepted 2026-11-18: online-only for this release |
| QA-1117-03 dashboard timestamps shown in UTC without label | S3 | Documented as UTC 2026-11-18; change awaits approval |
| QA-1117-07 provisioning guard ignores DB port | S3 | Fixed 2026-11-18, tests |
| QA-1117-05 `X-Powered-By` exposed | S4 | Documented 2026-11-18; owner applies `expose_php = Off` |
| QA-1117-06, QA-1117-10 copy inconsistencies | S4 | Open |
| QA-1117-11 emulator crashes on software renderer | env | Workaround `-gpu host -feature -Vulkan` |

## Owner actions

1. Decided 2026-11-18: online-only (QA-1117-09); dashboard times stay UTC pending approval (QA-1117-03).
2. Provide the upload keystore and `android/key.properties` outside the repo, then run the signed release install test.
3. Set `expose_php=Off` in production.
4. Delete `backend/storage/app/private/qa-credentials.json` after QA (git-ignored, ACL limited to the owner account).
5. Review and commit this run's changes (nothing was committed).

## Addendum 2026-11-18 (final verification)

- Decisions: online-only for this release (QA-1117-09 accepted; interrupted workouts preserved, clear "Connection Lost" error verified); dashboard timestamps documented as UTC (QA-1117-03, no behaviour change); `expose_php = Off` documented as a production requirement (QA-1117-05, no production config changed).
- Fixed: QA-1117-07 provisioning guard now requires an allow-listed port (`DEV_PROVISION_PORTS`, default 5432); provisioning tests 15/15 pass, the new assertions fail without the fix.
- QA accounts re-verified via the admin API: exactly three (ids 11, 12, 13), one role each, active, verified; passwords unchanged.
- Signing: only Android debug keystores exist on this machine; no upload keystore, `key.properties` or pin. Nothing generated or replaced.
- Git: HEAD `7360a85` unchanged, reflog shows no operations since 2026-11-01; no commits, pushes, resets, stashes or branch changes.
- Consolidated verdict and the exact signed-release steps: `FULL_SYSTEM_READINESS_REPORT.md`. **Internal testing: READY. Signed release: NOT READY (blocked on owner signing step).**
