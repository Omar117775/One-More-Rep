# Summary, 2026-11-12: comprehensive project assessment
**Full report:** [`FINAL_COMPREHENSIVE_PROJECT_REPORT.md`](FINAL_COMPREHENSIVE_PROJECT_REPORT.md). It covers the whole project, with verification levels Impl / Auto / Emu / Real and historical vs this-cycle results.

- **Verdict: NOT READY FOR RELEASE.**
- **Acceptance completion: 41 / 88 items = 46.6 %:**
  - 46 screens: 39 PASS, 3 PARTIAL, 4 BLOCKED;
  - 27 real-phone checklist items: 0 done;
  - 12 release gates: 2 done;
  - 2 imports: 0 done;
  - 1 async-AI device check: partial.
  - Totals: 41 completed, 4 partial, 16 blocked, 27 untested.
- **Defects:** 21/21 QA defects fixed (0 open). 9 accepted, deferred or open low-severity items and 7 observations are listed in report §4.3.
- **Tests (this cycle):**
  - Flutter 783/783;
  - backend 1753/1753 (16,514 assertions);
  - PostgreSQL 220/220;
  - live Ollama plan job 1/1 (246 s);
  - 213/213 API routes referenced by tests.
- **Main blockers:**
  1. no real-phone testing;
  2. keystore password prompt pending, and no production API, Terms or Privacy URLs;
  3. coach, payment, receipt and expired journeys untested on a device (Super Admin token);
  4. no production infrastructure or CI;
  5. 829 uncommitted changes and 22 unpushed commits;
  6. dev-DB migration for async AI not applied.

---

# Release readiness, 2026-11-12 (final pass of the day; supersedes everything below)

## Status: NOT RELEASE-READY — engineering complete for what can be done locally; owner and hardware gates remain
There are no known open defects: 21 found, 21 fixed. Every feasible automated suite passes. Release is still blocked by:
- **no real-phone run** (only the emulator is available);
- **no signing**: the keystore is waiting at the owner's password prompt, and there are no production API, Terms or Privacy URLs;
- **coach, payment and receipt journeys untested on a device**: the fixtures need a Super Admin token only the owner can create;
- **the async AI migration not applied to the dev DB**: this session's permission policy blocked database commands.

## Completed this pass
| Area | Result |
|---|---|
| Marketing videos | **B and C re-rendered.** Full QC passed on all three: specs, loudness −16 LUFS / peak ≤ −1.0 dBFS, black and frozen spans only where intended, content frames checked. See `qa/marketing-presentation/reports/VIDEO_QA_REPORT.md` |
| Screen QA (emulator, QA trainee) | Eight screens moved from NOT TESTED/PARTIAL to PASS: forgot_password, program_detail (edit), my_exercises, exercise_performance, performance_summary, nutrition_builder, nutrition_detail; payments moved to PARTIAL. Test data created during QA was deleted or reverted. **46 screens: 39 PASS, 3 PARTIAL, 4 BLOCKED, 0 NOT TESTED** (`qa/full-system/SCREEN_COVERAGE_MATRIX.md`) |
| New defects | **D20 (Medium):** free-text equipment rejected by the API; now a localized picker. **D21 (High):** password reset unusable, because the screen closed when the keyboard opened; the gate now pops routes only on sign-out/expiry. Both device-verified, with regression tests |
| Async AI plan generation | **Implemented.** Backend: table `ai_plan_requests` (additive migration with a guarded rollback), `GenerateAiPlan` job on a dedicated `database-ai` connection (retry_after 660 > timeout 600, failOnTimeout), POST/GET/cancel API, one open request per user, daily, per-user and global limits, run-time entitlement re-check, cooperative cancel, stale sweep, and a production check for a shared cache. Flutter: drafting state with Cancel, back-off polling, resume after restart, preview, and the unchanged explicit "Add to my plans". Coach-plan priority and adoption endpoints are unchanged. Security review: PASS after two rounds of fixes. **Live Ollama run: a valid 3-day plan in 246 s** (previously impossible) |
| Data imports | Reviewed (`release/DATA_IMPORT_REVIEW_2026-11-12.md`). FNDDS rights are clear (CC0), but values are calculated and the file is not on the machine. The exercise content (163 AI-drafted entries) passes offline validation but needs coach review. **Nothing imported** (owner gates; artisan database commands were blocked) |
| Signing | Keystore script launched for `D:\SecureKeys\OneMoreRep` with a hidden prompt; it waits for the owner's password. Backup procedure added (`release/KEYSTORE_PROCEDURE.md`). A signed build is **not attempted**: no genuine production URLs exist, and none were invented |
| Real device | `qa/real-device/device-preflight.ps1` (automated pre-flight: identity, APK SHA-256, allowBackup, debuggable, launch, cold start, crash scan). Self-tested on the emulator. The checklist gained R17–R19. **No physical phone connected**, so all real-phone cases are UNTESTED |

## Test results (2026-11-12, final tree)
| Suite | Result |
|---|---|
| Flutter `flutter test` | **783 / 783** passed |
| `flutter analyze` / `dart format` | no issues / clean |
| Backend `php artisan test` | **1753 / 1753** passed, 16,514 assertions (run by the backend agent on the final backend tree; the later changes were integration-test files only) |
| PostgreSQL integration (`phpunit.integration.xml`) | **220 / 220** passed, including the new constraint tests and the migration rollback order |
| Live AI (`OLLAMA_LIVE_TESTS=1`, `AiPlanJobLiveTest`) | **1 / 1** passed: succeeded, 246.3 s, 2,236 tokens |
| Pint | passed |

## Owner actions (exact)
1. **Keystore.** Type the password in the open PowerShell window, or run:
   ```
   cd D:\FitnessApp\mobile
   powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "D:\SecureKeys\OneMoreRep"
   ```
   Then back up the key as described in `KEYSTORE_PROCEDURE.md`.
2. **Production URLs**, then the signed build:
   ```
   powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<api>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"
   ```
   It must end with "ALL CHECKS PASSED".
3. **Async AI on the dev backend:**
   ```
   cd D:\FitnessApp\backend
   php artisan migrate:status        # only 2026_11_20_100001 must be pending
   php artisan migrate
   php artisan queue:work database-ai --queue=ai --timeout=600 --tries=2 --sleep=2
   ```
   Then run R19 on the device. In production, run the worker on Linux, with a shared cache (redis or database) and the scheduler running for `ai:sweep-plan-requests`.
4. **Coach, payment and receipt journeys.** Create a Super Admin token (`powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\admin-token.ps1`), then apply `docs\qa\fixtures\create-qa-fixtures.ps1` (README). For the expired-subscription test, decide between cancelling user 8's subscription or approving a second synthetic trainee.
5. **Real phones.** Connect an Android 13+ phone and an Android 10–12 phone with USB debugging enabled. Run `docs\qa\real-device\device-preflight.ps1`, then `REAL_PHONE_TEST_CHECKLIST.md`.
6. **Imports.** For FNDDS, make the product decision, download the file and back up the database. For exercise content, approve the draft import and name the operator (`DATA_IMPORT_REVIEW_2026-11-12.md`).

## Safety
- Nothing was committed, pushed, deployed, published or uploaded.
- No accounts or codes were created.
- No database commands were run against the dev DB. Tests used the guarded test databases.
- `.env` was not read.
- QA-trainee app actions were limited to normal app usage, and their test data was removed or reverted:
  - one custom exercise (created, then deleted);
  - one nutrition plan (created, then deleted);
  - one program day rename (reverted);
  - one invalid-code attempt;
  - one password-reset email to the dev mail log (the password was unchanged).

---

# Update 2026-11-12: disk cleanup, device verification, re-recording

- **Disk:** C: had 1.98 GB free; cleanup freed 9.25 GB (11.24 GB free). After the emulator ran and the APK was rebuilt, 7.51 GB was free.
- **D14:** device-verified on the emulator. Four remaining Arabic issues were found on the device and fixed:
  - "kg" on the latest-record card;
  - "١ الكارديو";
  - "10 عدد";
  - "٣٦٥ يوم متبقٍ".

  "كغ"/"كجم" are now unified. Evidence: `qa/evidence/emulator-2026-11-11/D14-D19-device-check-2026-11-12.md`.
- **D19 (new, Low, fixed and device-verified):** the language choice was lost on every restart.
- **Defects:** 19 found, 19 fixed, 0 open.
- **Tests:** Flutter **762/762**, analyze clean. Backend 1712/1712 and PostgreSQL integration 218/218 were not re-run, because there were no backend changes since.
- **Videos:**
  - **A** (main ad): re-rendered with the new footage and verified.
  - **B and C**: not re-rendered. Claude Code stopped the render under system memory pressure.
  - B was restored to its previous valid file; C is unchanged.
  - The new B scenes are cached. See `qa/marketing-presentation/reports/VIDEO_QA_REPORT.md`.
- **Stopped processes:** the dev server and the render were stopped for the same memory reason. The emulator is still running.

**Next commands (owner, when memory allows; close other apps or shut the emulator down first):**
```powershell
cd D:\FitnessApp\docs\qa\marketing-presentation
powershell -ExecutionPolicy Bypass -File source\compositing\video-b-presentation.ps1
powershell -ExecutionPolicy Bypass -File source\compositing\video-c-teaser.ps1
powershell -ExecutionPolicy Bypass -File source\compositing\03-qc.ps1
```

---

# Release-readiness report (QA cycle 2, 2026-11-11)

## Status: PARTIALLY VERIFIED — NOT YET READY FOR RELEASE-CANDIDATE TESTING
All 18 defects found so far are fixed, and there are no known open defects. The remaining blockers are verification and owner actions, not known bugs:
- the emulator cannot start (disk space on C:);
- no real phone has been tested;
- coach, payment and expired-subscription paths are untested on a device;
- AI plan generation needs the async design or faster hardware;
- the signed build waits on the keystore.

## 1. Completed this cycle

| # | Task | Result | Evidence |
|---|---|---|---|
| 1 | **D14** Arabic numerals and plurals | **Fixed** (details below) | `mobile/test/arabic_numerals_plurals_test.dart` (10 tests); Flutter **753/753** |
| 2 | **D15** Arabic food search | **Fixed**. Arabic words of 3+ letters match whole words or genuine inflections (ة/ه/ات/ان/ين/ون); 1–2-letter fragments keep prefix matching for live typing; English unchanged | `FoodSearchArabicTokenTest` (3), `FoodSearchPgTest` (pg_trgm); real catalog through the API: "بيض" returns 6 results (was 10), egg products first, no beans (`evidence/emulator-2026-11-11/api-arabic-food-search-after-D15.txt`) |
| 3 | Untested-screen review | Classified (section 3) | — |
| 4 | Coach and payment fixtures | **Prepared, not executed**: dry-run script through the real API, synthetic data, local-only guard, token from file | `docs/qa/fixtures/` (dry run verified) |
| 5 | Async AI plan generation | **Proposal**: dedicated queue connection (`retry_after` greater than the job timeout), streamed two-phase generation, preview-only result, existing confirmation endpoints | `docs/architecture/AI_PLAN_ASYNC_PROPOSAL.md` |
| 6 | Re-record outdated footage and re-render | **BLOCKED** (emulator cannot start: disk space on C:). Affected scenes identified | `marketing-presentation/reports/VIDEO_QA_REPORT.md` (review update) |
| 7 | Review videos and QA reports | Done: hashes recorded, specs re-probed; new accuracy finding (Arabic scenes predate D14) documented | same report |
| 8 | Real-phone checklist and keystore procedure | Done | `docs/qa/REAL_PHONE_TEST_CHECKLIST.md`, `docs/release/KEYSTORE_PROCEDURE.md` |

**D14 details:**
- **One digit policy.** Arabic uses Arabic-Indic digits for numbers **and** dates, controlled by one switch (`arabicNumberLocale` in `mobile/lib/core/formatters.dart`).
- **Plural rules** in `count_strings.dart`: Arabic 1 / 2 / 3–10 / 11–99 / 100+ ("يوم واحد", "يومان", "٣ أيام", "١١ يومًا", "١٠٠ يوم"), and English singular/plural. This also fixes the English "1 days" and "1 month(s)".
- **Arabic units:** "كجم", "كم", and duration units "١ د ٣٠ ث".
- **Latin digits removed** from the Arabic copy.
- **Arabic-keyboard input** ("٨٢٫٥", "١٬٢٠٠") is now accepted by every numeric form.
- **Not yet device-verified**; the emulator is blocked.

## 2. Test results (this cycle)

| Suite | Result |
|---|---|
| Flutter (`flutter test`) | **762 / 762** passed on 2026-11-12 (753 + 5 device-finding tests + 4 D19 tests) |
| `flutter analyze` | no issues |
| Backend feature/unit (`php artisan test`) | **1712 / 1712** passed, 16,194 assertions (run after the D15 change) |
| PostgreSQL integration | **218 / 218** passed (217 + 1 D15) |
| Pint | passed |

## 3. Untested Flutter screens: what can be tested without new credentials

| Screen | Testable with existing QA data? | Notes |
|---|---|---|
| my_exercises (custom exercises) | **Yes** | Create, edit and delete a private exercise as user 8 |
| exercise_performance, performance_summary | **Yes** | Session 6 and its records exist |
| program_detail (editing) | **Yes** | Program 4 belongs to user 8 |
| nutrition_builder, nutrition_detail | **Yes** | User 8 has the nutrition entitlement; creates a trainee-owned plan |
| forgot_password | **Yes** (with care) | Reset mail goes to the dev log; completing the reset changes the synthetic QA password (new value kept only in the scratchpad) |
| payments (view) | **Yes** (view only) | Submitting a payment creates a payment record, so use the fixture kit |
| payments (submit), receipts with discount line | No: needs fixtures | `docs/qa/fixtures/` (owner approval and admin token) |
| coach_workspace, coach_service_plans, assignment_detail | No: needs fixtures | synthetic coach via the fixture kit |
| expired subscription is read-only | No: owner decision | cancelling user 8's subscription changes history permanently; or approve a second synthetic trainee |

All "Yes" rows are **ready to run as soon as the emulator can start**. They are **not yet run**, and are not marked verified.

## 4. Blockers
1. **Disk space on C:** 2.06 GB free.
   - The emulator refuses to start ("not enough disk space to run avd"). The AVD lives in `C:\Users\Soft LapTop\.android\avd`.
   - Claude's attempt to delete stale `%TEMP%\flutter_tools.*` folders (~312 MB) was denied by the permission policy, so nothing was deleted.
   - **Owner:** free at least 5 GB on C: (Disk Cleanup / Storage Sense), or move the AVD to D: (Android Studio, Device Manager).
2. **Keystore:** `docs/release/KEYSTORE_PROCEDURE.md`.
3. **Real phones:** `docs/qa/REAL_PHONE_TEST_CHECKLIST.md`.
4. **AI plan generation:** approve the async design (`AI_PLAN_ASYNC_PROPOSAL.md`), or provide AI hardware.
5. **Coach, payment and expired tests:** approve and run the fixture kit; decide on the expired-subscription test.

## 5. Owner decisions
1. Free disk space on C: (or relocate the AVD). This unblocks D14 device verification, the six "Yes" screens and the footage re-record.
2. Approve the fixture run (`docs/qa/fixtures/README.md`) and decide on the expired-subscription test.
3. Approve the async AI plan design and its **additive migration** (`ai_plan_requests`).
4. Create the keystore (location and passwords are yours).
5. Confirm the D14 digit policy. Arabic-Indic is the current default and consistent with the existing Arabic copy; switching to Latin is one constant.
6. Still pending from cycle 1: FNDDS import, exercise-content import, AI timeouts in `.env` for CPU hosts, admin-code provenance (`source: admin_grant`), revoke the QA trainee token when done.

## 6. Exact commands for the next approved steps
```powershell
# A. After freeing disk space on C: (emulator + backend; AI overrides are process-only, .env untouched)
Start-Process D:\Android\Sdk\emulator\emulator.exe -ArgumentList '-avd','OneMoreRep','-gpu','host','-no-snapshot-load','-no-snapshot-save','-no-boot-anim'
cd D:\FitnessApp\backend; $env:AI_CLASSIFIER_TIMEOUT='20'; $env:AI_TIMEOUT='80'; $env:OLLAMA_TIMEOUT='80'; $env:AI_TURN_DEADLINE='88'; php artisan serve --host=127.0.0.1 --port=8000
cd D:\FitnessApp\mobile; flutter build apk --debug; D:\Android\Sdk\platform-tools\adb.exe install -r build\app\outputs\flutter-apk\app-debug.apk

# B. Re-render the marketing videos after re-recording the affected clips (only changed scenes re-render)
cd D:\FitnessApp\docs\qa\marketing-presentation
powershell -ExecutionPolicy Bypass -File source\compositing\video-a-main-ad.ps1
powershell -ExecutionPolicy Bypass -File source\compositing\video-b-presentation.ps1
powershell -ExecutionPolicy Bypass -File source\compositing\video-c-teaser.ps1

# C. Fixtures (after approval): token at a hidden prompt, dry run, then apply
cd D:\FitnessApp
powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\admin-token.ps1
powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\create-qa-fixtures.ps1
powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\create-qa-fixtures.ps1 -Apply -AdminTokenFile docs\qa\fixtures\admin-token.txt -TraineeTokenFile <QA trainee token file>

# D. Keystore and signed build (owner)
cd D:\FitnessApp\mobile
powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "<secure folder outside the repo>"
powershell -ExecutionPolicy Bypass -File scripts\release\build-release.ps1 -ApiBaseUrl "https://<api>/api/v1" -TermsUrl "https://<site>/terms" -PrivacyUrl "https://<site>/privacy"
```

## 7. Safety confirmation
- Nothing was committed, pushed, deployed, published or uploaded.
- No account was created and no code was issued.
- FNDDS and exercise content were not imported.
- `.env` was not read.
- No database data was edited directly. The only dev-DB requests this cycle were read-only food searches through the API.
