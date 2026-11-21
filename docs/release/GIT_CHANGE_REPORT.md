# Git change report: Release 1.0 preparation (2026-11-10)

**Nothing has been committed or pushed.** This report describes the uncommitted working tree on `main` (last commit `7360a85`) so the owner can review it and commit in focused groups.

## Totals
- **Working tree:** 796 entries, made up of 320 modified, 81 staged-added, 10 deleted and 385 untracked (directories collapsed).
- **Tracked diff:** 402 files, +29,714 / −6,435 lines.
- **Secret and artefact check:**
  - No `.env`, keystore (`*.jks`, `*.keystore`), `key.properties`, database dump, `.phpunit.result.cache`, `database.sqlite` or build output is tracked or untracked. Each is confirmed gitignored with `git check-ignore`.
  - No untracked file is larger than 500 KB.
- **Line endings:** many files trigger CRLF/LF warnings. That's cosmetic; Git normalises them on commit.

## Verification at the time of this report
| Check | Result |
|---|---|
| `vendor/bin/pint --test app tests routes database config` | pass |
| `php artisan test --compact` (SQLite feature suite) | **1700 / 1700 passed** (16,116 assertions) |
| `vendor/bin/phpunit -c phpunit.integration.xml` (PostgreSQL) | **217 / 217 passed** |
| `flutter analyze` | no issues |
| `flutter test` | **720 / 720 passed** |
| `flutter build apk --debug` | builds |
| `flutter build apk --release` / `appbundle --release` | stop **only** at "android/key.properties is missing" (by design) |
| Release build signed with a throwaway key (outside the repo, deleted) | APK 61.1 MB and AAB 58.6 MB built with R8; manifest verified (no debuggable, no cleartext, allowBackup=false) |
| Live end-to-end test with Ollama and PostgreSQL (`tests/Live/SpartanEndToEndLiveTest.php`) | passed earlier in this mandate (23 assertions) |
| Physical device test | **not performed**: no device connected (see `docs/qa/DEVICE_TEST_PLAN.md`) |

## Changes by area

### 1. Backend: database migrations (all additive; applied on the dev database after verified backups)
- **2026_11_07 – 11_10 (staged):**
  - null-tolerant CHECK fixes;
  - exercise details;
  - multiple active relationships per trainee and relationship services;
  - `client_session_id`;
  - nutrition plans, days, meals and items;
  - service fields on plans, payments and activation codes.
- **2026_11_11 (untracked):** history and attribution FK protection (RESTRICT), missing indexes, payment and activation CHECKs, exercise request state check, unique public exercise names.
- **2026_11_12 – 11_15:**
  - custom exercises;
  - AI tables and program origin;
  - user activation, activation requests, codes, items, batches and plan snapshots;
  - coach plan prices;
  - workout set snapshots and revisions;
  - plan features and instructions, and subscription feature snapshots.
- **2026_11_16 – 11_19:**
  - food catalog: foods, aliases, portions, recipe ingredients and food log entries;
  - knowledge base: sources, documents, chunks and AI message references;
  - sugars, saturated fat and release on foods;
  - alias review fields, with default status pending and the rejected status allowed.

### 2. Backend: domain, API and dashboards
- **Coach and relationship rules:**
  - only Super Admin creates coaches and ends relationships;
  - relationship services;
  - coach plan priority over AI.
- **Subscriptions and activation:**
  - activation codes and vouchers kept separate;
  - batches with plan snapshots;
  - Workout and Nutrition entitlements kept independent;
  - expired users have read-only access;
  - receipts show the original charge, a negative discount line and the final amount.
- **Spartan AI (Ollama only, `qwen2.5:3b` and `bge-m3`):**
  - chat with hybrid knowledge retrieval and sources;
  - meal parsing with a preview and explicit confirmation;
  - nutrition values always come from the engine, never from the model;
  - the production guard keeps Ollama on private hosts only;
  - semaphore, rate limits and circuit breaker.
- **Food catalog:**
  - `UsdaFoodImporter` handles Foundation JSON and CSV; FNDDS support is gated by owner approval;
  - `FoodSearch`, `FoodMatcher` and `FoodState`, where only approved aliases or names can auto-select a food and cooked or raw ambiguity becomes a question to the user;
  - alias import, alias review and the admin review screens.
- **Knowledge base:** time-boxed, unique indexing job, plus `knowledge:resume-indexing`.
- **Console commands (new):**
  - `dev:backup-database`
  - `foods:import-usda`
  - `foods:import-aliases`
  - `foods:review-aliases`
  - `knowledge:resume-indexing`
  - `activation-codes:sweep-expired`
  - grandfathering and report commands
  - the exercise content import and report commands
- **Deleted:** `ResolveDuplicateActiveRelationshipsCommand` and `CoachManagedTraineeException`, both replaced by the multiple-relationship model.
- **Production hardening:** `app:production-check`, trusted proxies and hosts, security headers.

### 3. Backend: data files (`backend/database/data/`)
- `exercise_content.json`: the exercise catalog content.
- `food_aliases_ar.csv`: 316 curated Arabic and Egyptian alias rows covering 197 Foundation foods. Every FDC id was verified.
- `food_aliases_ar_review.csv`: review decisions under rule V1. 165 names are approved, covering 275 rows; 29 names stay pending with reasons, covering 41 rows.
- `make_food_aliases_review.py`: reproducible generator for the review file.

### 4. Backend: tests (131 files)
- Feature tests cover every new endpoint, including authorization and tenant isolation.
- PostgreSQL integration tests cover discount concurrency, food search and FNDDS import.
- One live end-to-end test (`tests/Live`), which is not part of the default suite.

### 5. Mobile (`mobile/`)
- Features:
  - food log with search, the AI parse preview and confirmation;
  - Spartan chat with sources and knowledge notices;
  - the coach program is featured on the home screen;
  - subscriptions, receipts and the activation gate;
  - achievements, the redesigned design tokens and components, and RTL support.
- Fonts: Barlow Condensed, untracked under `mobile/assets/fonts/`.
- **Android release configuration (this round):**
  - **Manifest:** `@string/app_name` ("One More Rep"); `allowBackup=false`, `fullBackupContent=false` and `dataExtractionRules`; `supportsRtl`; `roundIcon`.
  - **Icons:** adaptive launcher icons (background, foreground and a monochrome layer for themed icons) and a round icon. The legacy PNGs were regenerated in all five densities from the in-app emblem geometry.
  - **Splash:** Android 12+ splash styles and a new launch background.
  - **Signing:** `android/key.properties.example` with placeholders only.
  - **Play Store:** `docs/design/assets/play_store_icon_512.png`.
- Tests: 49 test files changed or added.

### 6. Documentation
- `docs/EXECUTION_STATE.md`
- `docs/qa/FINAL_RELEASE_REPORT_2026-11-05.md`
- `docs/qa/DEVICE_TEST_PLAN.md` (new)
- `docs/operations/DEPLOYMENT.md` (new)
- `docs/release/ANDROID_RELEASE_CHECKLIST.md`
- `docs/release/GIT_CHANGE_REPORT.md` (this file)
- `docs/architecture/*`, including `FOOD_DATABASE.md` with the FNDDS and review sections
- `docs/database/*`
- `mobile/docs/*`

## Round 2 additions (Android release-ready, 2026-11-10)
- `.gitignore` (root): signing material is ignored anywhere (key.properties, *.jks, *.keystore, *.p12, *.pfx).
- `mobile/android/app/build.gradle.kts`: key.properties validation (complete, keystore exists, keystore outside the repo; values never printed).
- `mobile/scripts/release/` (new): new-upload-keystore.ps1, build-release.ps1, verify-release.ps1.
- `backend/app/Http/Requests/Admin/UpdateFoodRequest.php`, `resources/views/admin/foods/form.blade.php`, `app/Services/Nutrition/Food/FoodLogService.php`: FNDDS calculated-quality compatibility; tests in FoodAdminTest and FoodLogTest.
- `mobile/lib/localization/food_log_strings.dart`: quality badge maps API values (EN/AR); tests in food_quality_label_test.dart (new), with fixtures updated.
- `backend/tests/Live/KnowledgeWorkflowLiveTest.php` (new, opt-in).
- Docs: ANDROID_RELEASE_CHECKLIST section 4, DEPLOYMENT (Ollama cold start), DEVICE_TEST_PLAN (22 cases), FOOD_DATABASE, EXECUTION_STATE, FINAL_RELEASE_REPORT.
- After the owner creates the key: commit `mobile/android/upload-cert.sha256` (public pin). Never commit key.properties or the .jks.
- Verification now: backend 1703/1703, PostgreSQL 217/217, Flutter 722/722, analyze and Pint clean.

## Owner review items before committing
1. `mobile/Complete_World_Workout_Exercises.xlsx` is an owner source spreadsheet, untracked. Commit it only if it is meant to be in the repo.
2. `mobile/android/gradle.properties` adds `kotlin.compiler.execution.strategy=in-process` (a Windows Kotlin-daemon workaround, safe on all OSes; recommended to keep).
3. `CLAUDE.md` is modified. Review the wording.
4. The `.claude/settings.local.json` `.env` deny rules are restored (2026-11-10). That file is local configuration (in .git/info/exclude) and is not part of the repo history.

## Suggested commit grouping (small, focused)
1. `feat(db)`: the migrations in date order, together with their models and enums.
2. `feat(subscriptions)`: activation, batches, entitlements, receipts and coach services, with their tests.
3. `feat(ai)`: Ollama provider, chat, knowledge base and indexing jobs, with their tests.
4. `feat(food)`: catalog, importer (Foundation and gated FNDDS), search and matcher, aliases and review, with the data files and tests.
5. `feat(mobile)`: the food log, chat and home features, with their tests.
6. `build(android)`: the release identity, icons, backup rules and key.properties.example.
7. `docs`: deployment, device test plan, release checklist, execution state and this report.
