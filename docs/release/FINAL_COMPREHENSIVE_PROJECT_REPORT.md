# One More Rep: final comprehensive project status report

**Date:** 2026-11-12
**Branch:** `main` at `7360a85`. **829 working-tree entries are uncommitted** (325 modified, 81 staged-added, 413 untracked, 10 deleted).
**Scope:** the whole project (Laravel API and web dashboards, PostgreSQL, Flutter Android app, Spartan AI/Ollama, marketing campaign, release configuration). It is not limited to the latest tasks.

## How to read this report

| Verification level | Meaning |
|---|---|
| **Impl** | Code exists in the repository |
| **Auto** | Covered by automated tests that passed |
| **Emu** | Exercised by a person or agent on the Android emulator (`OneMoreRep`, Pixel 7 profile, Android 15 / API 35) against the dev backend |
| **Real** | Verified on a physical phone |

**No item in this project is Real-verified.** No physical device was ever connected.

| Timing | Meaning |
|---|---|
| **This cycle (C)** | Executed on 2026-11-12, against the current working tree |
| **Historical (H)** | Taken from earlier cycles' reports (2026-11-01 to 2026-11-11). Reported as such, with the risk that later code changes are not re-proven on the device |

The automated suites (C) cover the whole current tree, so they do re-prove historical behaviour at the automated level.

**Evidence sources:**
- this cycle's command output;
- `docs/qa/full-system/*` (cycle 1–2 QA reports);
- `docs/qa/evidence/emulator-2026-11-11/` (157 files);
- `docs/EXECUTION_STATE.md`;
- `docs/qa/FINAL_RELEASE_REPORT_2026-11-05.md`;
- `docs/operations/*`;
- `git status`;
- `php artisan route:list` (C).

---

## 1. Executive summary

### Overall status
The engineering work that can be done locally is largely complete and well tested at the automated level:
- 783 Flutter tests, 1,753 backend tests (16,514 assertions) and 220 PostgreSQL integration tests all passed this cycle;
- one live Ollama plan-generation test passed;
- 21 of 21 QA defects found in the 2026-11-11/12 cycles are fixed.

**The product has never run on a real phone, is not signed, and has no production infrastructure.** Several money-related and coach journeys have never been exercised end to end on a device.

### Actual release readiness
**Not ready for a release candidate.** Release-candidate testing needs:
- a signed build;
- a real-phone run;
- a device run of the coach, payment, receipt and expired-subscription journeys.

None of these exists yet.

### Completion percentage and how it was calculated
The percentage below is an **acceptance-verification** measure, not a code-volume measure. It counts concrete acceptance items from the project's own checklists. Each item scores **1 only if verified complete**; partial items score 0.

| Item group (source) | Items | Verified complete | Partial | Blocked (owner / credential / external) | Untested (hardware unavailable) |
|---|---|---|---|---|---|
| Flutter screens on the device (`SCREEN_COVERAGE_MATRIX.md`, 46 screen files) | 46 | 39 | 3 | 4 | 0 |
| Real-phone checklist (`REAL_PHONE_TEST_CHECKLIST.md`: R1–R19 regression, P1–P8 device-only) | 27 | 0 | 0 | 0 | 27 |
| Release and deployment gates (section 9 of this report) | 12 | 2 | 0 | 10 | 0 |
| Data and content imports (FNDDS, exercise content) | 2 | 0 | 0 | 2 | 0 |
| Async AI plan flow on the device (needs the dev-DB migration and a worker) | 1 | 0 | 1 | 0 | 0 |
| **Total** | **88** | **41** | **4** | **16** | **27** |

**Acceptance completion: 41 / 88 = 46.6 %.** Counting partial items as half would give 43 / 88 = 48.9 %. That variant is shown only for transparency and is not the headline figure.

Not included in the percentage, but fully green this cycle:
- defects: 21 / 21 fixed;
- automated suites: 4 of 4 passing;
- API routes with backend tests: 213 / 213.

Those numbers say the code that exists is consistent. They do **not** say the product is accepted.

### Item counts (from the table above)
- **Completed:** 41
- **Partially completed:** 4
- **Blocked:** 16
- **Untested:** 27

### Most important remaining risks
1. **No real-device testing at all.** Keystore and secure-storage behaviour, Doze and the rest timer, font scaling, gesture navigation and release-build performance are unknown (P1–P8).
2. **Money and coach paths never exercised end to end on a device.** Payment submission, admin approval, the receipt with its discount line, the coach workspace and coach plans, and expired-subscription read-only mode have backend tests only.
3. **829 uncommitted changes, and 22 local commits not on `origin/main` (local view; the last known `origin/main` is from 2026-11-01).** Many weeks of work exist only on this laptop's disk. A disk failure or an accidental `git clean` would lose it. Owner action: review, then commit and push.
4. **No production infrastructure.** No host, domain, TLS, production database, mail transport, monitoring, backups or CI.
5. **AI capacity.** On the only available hardware (4-core CPU, `qwen2.5:3b`, about 7 tokens/s):
   - chat takes 24–65 s;
   - a cold model fails the first chat turn (observed again this cycle);
   - a 3-day plan takes about 4 minutes.

   Production needs a Linux worker and a decision on hardware or latency.
6. **Unsigned build.** The keystore was not created (password prompt pending), and there are no production API, Terms or Privacy URLs.
7. **Dev-DB schema drift.** The new `ai_plan_requests` migration is not applied. The updated app's plan requests fail with a server error on the dev backend until it is (confirmed on the emulator this cycle).

### Final verdict
**NOT READY FOR RELEASE.** Section 11 gives the evidence.

---

## 2. Completed work (by area, with verification level)

### 2.1 Laravel backend and API
| Item | Impl | Auto | Emu | Real | Notes |
|---|---|---|---|---|---|
| REST API `/api/v1`: **213 routes** (C, `route:list`): admin 86, trainee 51, coach 33, ai 11, auth 9, payments 4, activation 3, receipts 2, profile 2, exercises 2, foods 2, coaches 2, and 1 each for exercise-categories, subscription-plans, subscription, discounts, health, activation-codes | ✔ | ✔ | partly | ✘ | **All 213 routes are referenced by tests** (C): 209 by static URI or route-name match; 4 coach routes through URLs composed in the tests (`AiHardeningTest` `$base`, `ScheduleTest`). A reference is not full behavioural coverage of every branch |
| Live (Emu) route coverage | — | — | 54 distinct routes (H) plus about 15 more (C) | ✘ | C added custom exercises CRUD, trainee nutrition plans CRUD, program update, forgot-password, performance and records reads, payments and receipts lists, activation redeem (invalid), and AI plan-requests (failed: table missing) |
| Web dashboards (Blade, coach and Super Admin): 124 web routes | ✔ | ✔ (119 of 124 referenced by tests; the 5 unreferenced are `/`, `up`, `sanctum/csrf-cookie`, `admin/coach-prices/{id}/deactivate`, `admin/knowledge/{id}/retire`) | ✘ | n/a | **No browser QA evidence exists** for the dashboards in `docs/qa` |
| Architecture: thin controllers, services, Form Requests, API Resources, one error shape `{message, code, errors?}` | ✔ | ✔ | — | — | Backend audits 2026-11-04 (H) |
| Async AI plan generation (new, C) | ✔ | ✔ (34 feature/unit, 2 PG, 1 live) | ✘ (blocked: dev-DB migration) | ✘ | Section 7 |

### 2.2 PostgreSQL, migrations, integrity
| Item | Status |
|---|---|
| Migrations | **94 files** (C). Additive policy; FK RESTRICT on history; NULL-safe CHECKs; partial unique indexes (H, `docs/database/*`) |
| Integration suite on the guarded PG test DB | **220 / 220 (C)**: constraints, concurrency (discount redemption, code claim), food search (pg_trgm), migration rollback order, new `ai_plan_requests` partial unique index and CHECKs |
| Dev DB | PostgreSQL 18.6, 62 tables (H, `db:show`). **This cycle the migration status could not be read**: the permission policy refused `migrate:status`. Confirmed pending: `2026_11_20_100001_create_ai_plan_requests_table` (SQLSTATE 42P01 on the device request) |
| Integrity scans | Not run (section 5.6) |

### 2.3 Flutter application
| Item | Status |
|---|---|
| 46 screen files; 5-tab shell (Home, Workout, Nutrition, Spartan AI, Profile) | Impl ✔. Auto: 783 tests (C). Emu: 39 PASS, 3 PARTIAL, 4 BLOCKED (section 6). Real ✘ |
| Design system (Obsidian Gold tokens, Barlow Condensed, Phosphor icons), skeletons, success feedback | Impl ✔, Auto ✔, Emu ✔ (H). Owner visual sign-off pending (H, M8) |
| Launcher icon, adaptive and monochrome icons, splash | Impl ✔ (generated original artwork from the code-drawn emblem). Real ✘ (P6). Final artwork by the owner or a designer is "pending" per `BRAND_ASSETS.md` |
| Navigation and back behaviour | Emu ✔ (H/C). Gesture vs 3-button navigation untested (P5) |

### 2.4 Authentication, registration, email verification, sessions
| Item | Impl | Auto | Emu | Real |
|---|---|---|---|---|
| Registration with consent, field validation, keyboard Next (D5) | ✔ | ✔ | ✔ (H) | ✘ |
| Slow-registration recovery (D2: sign in once on client timeout) | ✔ | ✔ | n/a (not reproducible) | ✘ |
| Email verification (signed link) | ✔ | ✔ | ✔ (H, via dev mail log) | ✘ |
| Sign-in, Sanctum token in secure storage, restore across app and OS restarts (D7) | ✔ | ✔ | ✔ (H; C sign-in again) | ✘ |
| 401 expiry: single sign-out, routes dropped | ✔ | ✔ (C, including the new D21 test) | ✔ (H) | ✘ |
| **Forgot password** (D21 fixed C) | ✔ | ✔ | ✔ (C: request sent, neutral message) | ✘ |
| Reset completion (link → new password) | ✔ | ✔ | ✘ (not completed, to keep the QA password) | ✘ |
| Activation gate, plan selection, activation request with plan (D4) | ✔ | ✔ | ✔ (H) | ✘ |

### 2.5 Trainee and coach functionality
| Item | Impl | Auto | Emu | Real |
|---|---|---|---|---|
| Trainee: programs, builder, program detail editing, my exercises, sessions, history, records, performance, progress, cardio, schedule, achievements | ✔ | ✔ | ✔ (H; program edit, my exercises and performance in C) | ✘ |
| Trainee: "My coaches" (empty state) | ✔ | ✔ | ✔ (H): "No coach assigned" | ✘ |
| Coach API (33 routes) and coach web dashboard | ✔ | ✔ (tenant isolation, service gating; historical known defect J13-D1 now passes, C) | ✘ | ✘ |
| Coach app screens (coach_workspace, coach_service_plans, assignment_detail) | ✔ | ✔ (widget tests) | **BLOCKED** (no coach account; fixtures need a Super Admin token) | ✘ |
| Coach-plan priority over AI or own plans | ✔ | ✔ | ✘ (no coach plan exists for the QA trainee) | ✘ |

### 2.6 Super Admin
| Item | Impl | Auto | Emu / live | Real |
|---|---|---|---|---|
| Admin API (86 routes): accounts, coaches, relationships, plans, prices, discounts, activation codes and batches, payments approve/reject, receipts/void, foods, aliases, exercises, knowledge, audit log | ✔ | ✔ | Live API calls with a temporary owner token (H): activation-request cancel, code issue, user and audit reads. Web dashboard: no browser QA | n/a |

### 2.7 Subscriptions, activation codes, discounts, invoices, receipts
| Item | Impl | Auto | Emu | Real |
|---|---|---|---|---|
| Plan-based single-use activation codes (peppered hash, reveal-once, audited) | ✔ | ✔ | ✔ (H): redemption; reuse refused 422. C: invalid code refused with the right copy | ✘ |
| Subscriptions, Workout and Nutrition entitlements, renewal display | ✔ | ✔ | ✔ (H/C): "365 days remaining" | ✘ |
| Expired subscription is read-only | ✔ | ✔ (`J09ExpiryJourneyTest`) | **BLOCKED** (owner decision) | ✘ |
| Discount vouchers (separate from codes, concurrency-safe) | ✔ | ✔ (PG concurrency) | ✘ | ✘ |
| Manual Vodafone Cash payment with reference and admin approval | ✔ | ✔ (`J10PaymentJourneyTest`) | View only (C: empty history). Submission **BLOCKED** | ✘ |
| Receipts with original, negative discount line and final amount; void | ✔ | ✔ | **BLOCKED** (no approved payment) | ✘ |

### 2.8 Workouts, exercises, cardio, progress, schedules
| Item | Impl | Auto | Emu | Real |
|---|---|---|---|---|
| Exercise catalog, categories, library, detail | ✔ | ✔ | ✔ (H). Detailed guidance pending the content import (PARTIAL) | ✘ |
| Custom exercises (D20 fixed C) | ✔ | ✔ | ✔ (C) | ✘ |
| Session logging, rest timer (D8 "1m 30s"), volume, records, e1RM | ✔ | ✔ | ✔ (H/C) | ✘ |
| Rest timer while backgrounded | Partial: completion fires **on resume only** (known limitation, H) | — | ✘ | ✘ (P3) |
| Previous-session hints in the workout log | **Not implemented** (known limitation, H) | — | — | — |
| Cardio (UTC timestamps, D9) | ✔ | ✔ | ✔ (H) | ✘ |
| Body measurements as dated records | ✔ | ✔ | ✔ (H) | ✘ |
| Schedule generation, rest days (D17) | ✔ | ✔ | ✔ (H) | ✘ |

### 2.9 Nutrition, food database, search, logging
| Item | Impl | Auto | Emu | Real |
|---|---|---|---|---|
| Food DB: 374 USDA Foundation foods (CC0), provenance and quality badges, deterministic Nutrition Engine (nulls stay unknown) | ✔ | ✔ | ✔ (H) | ✘ |
| Food search EN/AR, Arabic token matching (D15) | ✔ | ✔ (PG pg_trgm) | ✔ (H; Arabic typing via API only, because adb cannot type Arabic) | ✘ |
| Manual food log, totals, targets from the active plan only | ✔ | ✔ | ✔ (H) | ✘ |
| Trainee nutrition plans (builder, detail, delete) | ✔ | ✔ | ✔ (C) | ✘ |
| Coach nutrition plans | ✔ | ✔ | ✘ (no coach) | ✘ |
| FNDDS import, Arabic food names (`name_ar` empty) | Importer ✔, gated | ✔ | Not imported | — |

### 2.10 Spartan AI
Section 7 has the details. In summary:
- **Real Ollama, device-verified:** chat (EN/AR), meal parse and confirm.
- **Real Ollama, live test only:** plan generation.

### 2.11 Localization and RTL
| Item | Impl | Auto | Emu | Real |
|---|---|---|---|---|
| English and Arabic UI, full RTL mirroring | ✔ | ✔ | ✔ (H): settings, home, workout, nutrition, AI, offline | ✘ |
| One Arabic digit policy (Arabic-Indic), plural bands, units "كجم", bidi isolation (D13/D14/D18) | ✔ | ✔ | ✔ (C, D14 device-verified) | ✘ |
| Arabic-keyboard digit input accepted | ✔ | ✔ | ✘ (adb cannot type Arabic digits) | ✘ (R13) |
| Language choice persisted (D19) | ✔ | ✔ | ✔ (C) | ✘ |
| New strings this cycle (equipment labels, drafting state) | ✔ | ✔ (drafting RTL test) | Equipment picker checked in English only | ✘ |

### 2.12 Security, authorization, validation, errors
| Item | Status |
|---|---|
| Roles (super_admin, coach, trainee), tenant isolation, coach service gating, audit trail | Impl ✔, Auto ✔ (authorization matrix J13, isolation suites; C 1,753 passing) |
| Server-side validation, mass-assignment protection, rate limits (auth, codes, AI) | Impl ✔, Auto ✔ |
| Production hardening: trusted proxies and hosts, CSP (nonce), HSTS, secure cookies, `app:production-check` | Impl ✔, Auto ✔ (H; C added a shared-cache check) |
| Security reviews | Several historical (H). **This cycle (C):** two rounds on async AI. The final verdict was PASS, with three LOW items fixed and residual notes accepted (section 5.4) |
| Error handling: localized AI and provider errors, no raw server text (D11), no PII or SQL in logs | Auto ✔. Emu ✔ (C: plan request failure showed the localized error; the server log held only the SQLSTATE) |
| `.env` and secrets | `.env` was never read by Claude. Secrets live only in the host environment, per `PRODUCTION_READINESS.md` |

### 2.13 Offline and network recovery
- Connection-lost screen with automatic recovery, without logout: Auto ✔, Emu ✔ (H: airplane mode, recovered in 7 s; server stopped).
- Wi-Fi to mobile-data switch: Real ✘ (P2).
- Async-plan polling: retries with back-off, giving up after 5 failures with Retry (Auto ✔, C).

### 2.14 Automated tests and device testing (this cycle)
| Suite | Result (C) |
|---|---|
| Flutter `flutter test` | **783 / 783** passed; `flutter analyze` 0 issues; `dart format` clean |
| Backend `php artisan test` (SQLite) | **1753 / 1753** passed, **16,514 assertions**, 248 s (re-run by Claude for this report on the final tree) |
| PostgreSQL integration (`phpunit.integration.xml`) | **220 / 220** passed, 1,438 assertions |
| Live Ollama (`OLLAMA_LIVE_TESTS=1`, `AiPlanJobLiveTest`) | **1 / 1** passed (246.3 s) |
| Pint | passed |
| Emulator | Eight more screens in C; D14, D19, D20 and D21 device-verified; chat re-verified after the async client change |
| Real phone | **None, ever** |
| Static analysis for PHP (PHPStan/Larastan) | **Not configured** in the repository |
| CI | **Not configured** (`docs/operations/CI_PROPOSAL.md` is only a proposal) |

### 2.15 Marketing videos and source assets
Section 8. All three finals were re-rendered with the current footage and passed full QC (C). The editable sources are preserved.

### 2.16 Android build and release configuration
| Item | Status |
|---|---|
| Debug APK | Built and installed this cycle (C) |
| Release configuration | Impl ✔ (H): R8 minify, release signing from `key.properties` with fail-fast, https-only `API_BASE_URL`, `allowBackup=false` (C: pre-flight confirmed), minSdk 24 / targetSdk 36 checked by `verify-release.ps1`. Tested end to end with a **throwaway** key (H) |
| Version | `1.0.0+1` |
| Permanent keystore, signed APK and AAB | **Not created** (section 9) |

---

## 3. Incomplete and untested work

### 3.1 Not implemented
| Item | Reason | Next action |
|---|---|---|
| Notifications feed (server) | No backend feed exists; the screen shows an empty state after D16 removed fabricated items | Product decision; design a feed API |
| Previous-session hints in the workout log | Known limitation since 2026-11-05 | Product decision |
| Background rest-timer completion alert | Fires on resume only | Optional local notification |
| AI plan two-phase or streaming generation, progress indicator, OllamaSlot semaphore for plans | Deferred: single-phase works but takes about 4 minutes per plan on CPU | Implement if CPU hosting is kept |
| "Plan ready" local notification | Optional in the design | Later |
| CI pipeline, PHP static analysis | Proposal only | Owner approves CI and a repo host |
| iOS app | Out of scope (Android only); never built | — |
| Approved nutrition knowledge documents | Feature implemented; no document with confirmed rights is approved, so answers show "not covered by approved sources" | Owner supplies documents with confirmed rights |

### 3.2 Partially implemented or partially verified
| Item | What is missing | Next action |
|---|---|---|
| exercise_detail | Detailed guidance empty until the content import | Owner approves the draft import and names an operator (`DATA_IMPORT_REVIEW_2026-11-12.md`) |
| payments screen | Only history and the empty state were verified; submission not run | Fixture kit with a Super Admin token |
| coach (trainee view) | Only "No coach assigned" was verified | Fixture kit |
| Async AI plan flow on the device | Backend and app done; live job verified; the dev DB lacks the table and no worker runs | Owner: `php artisan migrate` and `queue:work database-ai …`, then R19 |
| Launcher artwork | Generated original icon exists; final brand artwork pending | Owner or designer |

### 3.3 Implemented but not tested on any device
| Item | Why |
|---|---|
| Password-reset completion (opening the link, setting a new password) | Would change the synthetic QA password |
| Arabic-keyboard digit entry | adb cannot type Arabic |
| Landscape, tablets, small screens, font scale 130 %+, TalkBack | Only the Pixel 7 profile was used; no accessibility pass. Widget tests cover some text scaling |
| Coach web dashboard and Super Admin web dashboard in a browser | No browser QA was performed in any cycle |
| Release-build performance (cold start, jank) | No release build without the keystore |
| Every real-phone item (R1–R19, P1–P8) | No physical device |

### 3.4 Blocked
| Item | Blocked by | Next action |
|---|---|---|
| Coach workspace, coach service plans, assignment detail, receipts, payment submission | Owner credential (Super Admin token) | `docs\qa\fixtures\admin-token.ps1`, then `create-qa-fixtures.ps1 -Apply` |
| Expired-subscription device test | Owner decision (cancel user 8's subscription, or approve a second synthetic trainee) | Decide |
| Signed APK/AAB, release-build tests | Owner keystore password; production URLs | Section 10 |
| FNDDS and exercise-content imports | Owner product decision and approval; artisan database commands blocked in this session | `DATA_IMPORT_REVIEW_2026-11-12.md` |
| Dev-DB migration for async AI | Session permission policy (database commands refused) | Owner runs `php artisan migrate` |
| Real-phone acceptance | Hardware | Connect phones, then run `device-preflight.ps1` and the checklist |
| Production hosting, DB, mail, monitoring, backups, Play Console | External accounts and owner approval | Section 9 |

---

## 4. Defect register (complete)

### 4.1 QA cycle defects (2026-11-11/12), from `docs/qa/full-system/DEFECT_REGISTER.md`
| ID | Sev. | Module | Description | Status | Fix | Regression test | Verification |
|---|---|---|---|---|---|---|---|
| D1 | Low | Onboarding | "Previous" truncated | Fixed | Equal button widths | `onboarding_test` D1 | Emu (H) |
| D2 | Medium | Registration | Client timeout while the account was created | Fixed | Sign in once on receive timeout | `activation_gate_test` D2 ×3 | Auto |
| D3 | Medium | Backend accounts | Profile timezone differed from the account | Fixed | Profile created with the account timezone | `RegistrationTest`, `AccountProvisioningTest` | API live (H) |
| D4 | High | Activation | Chosen plan not sent with the request | Fixed | Plan remembered and sent | `plan_codes_test` D4, `ActivationGateTest` | Emu (H) |
| D5 | Low | Registration | Keyboard Next did not advance | Fixed | `textInputAction` | `activation_gate_test` D5 | Auto |
| D6 | Low | Home copy | Coach copy shown to an independent trainee | Fixed | Neutral copy | `home_no_program_copy_test` | Auto |
| D7 | High | Session | Signed out after restart (2 s keystore budget) | Fixed | 10 s budget | `release_foundation_test` D7 | Emu (H) |
| D8 | Medium | Formatting | 90 s rest shown as "1m" | Fixed | Keeps seconds | `formatters_duration_test` | Auto; footage C |
| D9 | High | Data integrity | Timestamps 8 h off (no offset) | Fixed | UTC with `Z` | `api_instant_test` | Emu (H). **Session 6 data keeps its wrong timestamp (accepted QA data)** |
| D10 | High | AI backend | PHP 30 s fatal in chat | Fixed | Time-limit guard | `AiHardeningTest` | Emu (H) |
| D11 | Medium | AI app | Raw server text in the chat | Fixed | 5xx localized | `spartan_ai_test` D11 | Auto |
| D12 | Medium | AI backend | Echoed `<assistant_message>` tags | Fixed | Tags stripped | `AiHardeningTest` D12 | Emu (H) |
| D13 | Low | RTL | Units and numbers reordered | Fixed | FSI/PDI isolates | `home_volume_caption_test` | Emu (H) |
| D14 | Low | RTL | Mixed numerals, wrong plurals, Arabic digits rejected | Fixed | Digit policy, plural bands, parsers | `arabic_numerals_plurals_test` | Emu (C) |
| D15 | Low | Food search AR | "بيض" matched beans | Fixed | Whole-word and inflection matching | `FoodSearchArabicTokenTest`, `FoodSearchPgTest` | API on the real catalog (H) |
| D16 | High | Notifications | Fabricated notifications | Fixed | Empty state | `feature_screens_test` D16 | Emu (H) |
| D17 | Low | Schedule | Rest day offered "Cancel workout" | Fixed | "Remove rest day" | `schedule_rest_day_label_test` | Auto |
| D18 | Low | RTL | "kg 82.5" in RTL | Fixed | `withUnit()` | `home_volume_caption_test` D18 | Auto |
| D19 | Low | Settings | Language lost on restart | Fixed | `LocaleStore` | `locale_persistence_test` | Emu (C) |
| D20 | Medium | My exercises | Typed equipment rejected by the API | Fixed (C) | Localized picker of server codes | `independent_builder_test` D20 | Emu (C) |
| D21 | High | Auth | Reset password closed when the keyboard opened | Fixed (C) | Gate pops routes only on the transition into the signed-out state | `auth_gate_routes_test` (2) | Emu (C) |

**Totals:**
- High 6, Medium 6, Low 9: **21 found, 21 fixed, 0 open.**
- **No item is Real-verified.**

### 4.2 Earlier-cycle defect still tracked in tests
| ID | Sev. | Module | Description | Status | Verification |
|---|---|---|---|---|---|
| J13-D1 | Medium (information disclosure) | Coach API | A coach without the service could tell an existing child id (403) from a missing one (404) | **Fixed.** `J13AuthorizationMatrixTest::test_known_defect_d1…` passes (C, 4 assertions; would be marked incomplete if still open) | Auto (C) |

Other earlier-cycle findings (backend audits 2026-11-04, security reviews M1–M13) are recorded as fixed or documented in `docs/architecture/BACKEND_AUDIT_2026-11-04.md` and `docs/EXECUTION_STATE.md`. They are covered by the current passing suites, but were not individually re-listed here.

### 4.3 Accepted, deferred and open issues (not counted as defects; shown for transparency)
| ID | Sev. | Area | Issue | Status |
|---|---|---|---|---|
| L1 | Low | AI scope | Terse follow-ups without fitness words ("make it 4 days") are refused unless the plan intent is selected | Accepted (H) |
| L2 | Low | Workout | Rest-timer completion in the background fires on resume only | Deferred |
| L3 | Low | Workout | Previous-session hints not implemented | Deferred |
| L4 | Low | Privacy | Registration reveals that an email is taken | Accepted trade-off (rate-limited) |
| L5 | Low | AI budget | The daily token budget does not count failed AI turns | Open (H) |
| L6 | Low | AI | A cold model fails the first chat turn with the 20 s classifier timeout (observed C; Retry succeeded) | Open: infrastructure (keep the model warm, or faster hardware) |
| L7 | Low | AI plans | Rejected plan POSTs (409/429) consume the shared rate-limit counters | Accepted, documented (C) |
| L8 | Info | AI plans | Request content stored in both `ai_plan_requests` and `ai_messages` | Open: cover in the data-retention policy |
| L9 | Low | AI plans | Cancel-slot marker needs a shared cache; worker timeouts need Linux pcntl | Accepted, documented; production check warns on an `array`/`null` cache |
| O1 | Info | Activation | Admin-code redemption shows `source: admin_grant`, with a null `redeemed_subscription_id` | Owner to confirm |
| O2 | Low | AI preview | Meal-parse preview shows no calories before confirmation | Open (UX) |
| O3 | Low | AI copy | Grammar: "There is no boiled eggs" (model output) | Open |
| O4 | Low | Registration | Timezone defaults to UTC, not the device zone | Open |
| O5 | Medium (content) | Food DB | No plain white rice; `name_ar` empty, so the Arabic UI lists English food names | Open (FNDDS import and Arabic names) |
| O6 | Medium (content) | Exercises | Detail reads "Guidance pending coach review" | Blocked on the content import |
| O7 | Low | AI | Answers vary between runs (e.g. protein advice) | Accepted; labelled as unverified guidance |

---

## 5. Backend and database assessment

### 5.1 Endpoints
| Measure | Value |
|---|---|
| API routes | **213** (C). There were 210 in H; the 3 async plan-request routes are new |
| API routes referenced by tests | **213 / 213** (C; method stated in section 2.1) |
| Web dashboard routes | 124; 119 referenced by tests |
| API routes exercised live from the app | 54 (H) plus about 15 (C) |
| API routes exercised live, coach and payments areas | **0** |

### 5.2 Automated results
- **This cycle (C):**
  - backend **1753 / 1753**, 16,514 assertions;
  - PostgreSQL **220 / 220**, 1,438 assertions;
  - live AI plan **1 / 1**;
  - Pint passed.
- **History (H):**
  - 1709 / 217 (2026-11-11 cycle 1);
  - 1712 / 218 (cycle 2);
  - 1223 / 157 (2026-11-05).

### 5.3 Schema and migrations
- 94 migration files, including the new `2026_11_20_100001_create_ai_plan_requests_table`. It is additive: RESTRICT FKs, a CHECK on status, a partial unique index "one open request per user", and a `down()` that refuses to drop the table while it holds rows. Its rollback is verified in PG (C).
- **Dev DB:** status not readable this cycle (permission policy). At least one migration is pending (the new one).
- There is a deferred migration (`database/deferred_migrations/2026_11_14_100008`, NOT NULL snapshots) whose dev-DB status is recorded as applied (H, 2026-11-05).

### 5.4 Security findings
- Historical (H): see `SECURITY_AUDIT_REPORT.md`. D7, D10, D11, D12 and D16 were fixed; controls verified (Sanctum, roles, activation codes, mass assignment).
- This cycle (C), async AI review. Round 1: 3 Medium and 3 Low findings plus 1 Info, all fixed; round 2 found 3 Low (2 fixed, 1 accepted). **Final: PASS.**
- Open notes: L7, L8 and L9 above.
- No penetration testing was ever performed, and there is no dependency vulnerability scan evidence (`composer audit` / `flutter pub outdated` not run in QA cycles).

### 5.5 Performance bottlenecks
| Area | Finding |
|---|---|
| AI throughput | About 7.3 tokens/s (H). Chat 24–65 s (H); 35 s warm (C). Meal parse 32–50 s (H). **Plan 246 s (C)** |
| Dev server | About 0.5 s constant overhead per request from `php artisan serve` with the database cache (H). Not representative of production; no production-like (PHP-FPM, Redis) run was ever done |
| Database | No `EXPLAIN` / `EXPLAIN ANALYZE` was ever run on the dev DB (H) |
| Load testing | `docs/LOAD_TEST_PLAN.md` exists; **no load test executed** |

### 5.6 Not executed
- Orphan and duplicate scans and `EXPLAIN` on the dev DB: never run (permission rules).
- `migrate:status`: refused this cycle.
- Backup-restore drill: documented only, never executed against a production-like target.
- PHP static analysis: not configured.

### 5.7 Pending data imports
- **FNDDS:** 5,431 calculated survey foods. Rights are clear (CC0); needs the product decision, the file, and a backup.
- **Exercise content:** 163 AI-drafted entries; valid offline; to be imported as draft and reviewed by a coach.
- Details: `DATA_IMPORT_REVIEW_2026-11-12.md`.

---

## 6. Flutter assessment

### 6.1 Screens: 46 discovered (`mobile/lib/features/**/*_screen.dart`)
| Status | Count | Screens |
|---|---|---|
| PASS (Emu) | 39 | splash, onboarding, sign_in, register, forgot_password (C), activation, plans, home, train, programs, program_builder, exercise_picker, program_detail (C), my_exercises (C), session_log, session_history, library, exercise_performance (C), performance_summary (C), progress, progress_form, cardio, cardio_form, personal_records, achievements, schedule, nutrition, nutrition_builder (C), nutrition_detail (C), food_log, food_search, food_ai, spartan_ai (chat re-verified C; plan flow not on the device), profile, profile_edit, settings, subscriptions, notifications, connection_lost |
| PARTIAL | 3 | exercise_detail (content), payments (view only), coach (empty state only) |
| BLOCKED | 4 | assignment_detail, receipts, coach_workspace, coach_service_plans |
| NOT TESTED | 0 | — |

**Caveat.** Screens marked PASS from historical runs were not re-run after the later code changes. Those changes were D14 and the formatting work, D19, D20, D21, and the async AI client. Automated tests (C) cover them; device re-checks this cycle covered only the screens listed as (C).

### 6.2 Localization and accessibility
- EN/AR complete for the screens checked, with full RTL mirroring.
- Arabic food names are missing at the data level (O5).
- No TalkBack or screen-reader pass.
- No large-font device check (P4). Widget tests cover some text scaling.
- No contrast audit beyond the design-token review (H).

### 6.3 Performance and memory
| Measurement | Value |
|---|---|
| Debug cold start (emulator) | 8.8–11.6 s (H); **10.4 s (C)** |
| Release-build performance | Never measured |
| Emulator frame stalls under host memory pressure | Seen in H (host had 1.57 GB free) |
| Profiling | No Flutter DevTools profiling or memory profiling ever performed |

### 6.4 Android compatibility
- minSdk 24 (Android 7.0) / targetSdk 36. API 24–25 icon fallbacks are present.
- **Only API 35 (emulator) was exercised.** Android 10–12 and 13+ physical devices are required by the checklist; none was tested.

### 6.5 Real-device status
**0 of 27 checklist items; no physical phone ever connected.** An automated pre-flight script (`docs/qa/real-device/device-preflight.ps1`) is ready. It was self-tested on the emulator (C), which does not count as acceptance.

---

## 7. AI assessment

### 7.1 Models (installed on the dev host, C)
| Model | Use |
|---|---|
| `qwen2.5:3b` (1.8 GB) | Configured for chat, the domain classifier, meal parsing and plans |
| `bge-m3` (1.1 GB) | Knowledge-base embeddings |
| `qwen3:4b`, `gemma3:4b`, `qwen2.5-coder:3b` | Installed but not configured |

The provider abstraction allows replacement. `AI_PROVIDER` is empty in `.env.example`, so the provider is off unless configured.

### 7.2 Working with real Ollama responses
| Feature | Evidence | Observed time |
|---|---|---|
| Spartan chat EN/AR, with domain guard, refusals and output safety guard | Emu (H) English and Arabic. **Emu (C) after the async client change:** first turn failed (cold model, classifier timeout), Retry answered | 24–65 s (H); 35 s warm (C) |
| Meal parsing to a food id and amount, then confirm (numbers come from the database) | Emu (H) | 31.7 s warm; 50.5 s timeout once (H) |
| **Plan generation through the async job** | **Live test (C):** `succeeded`, validated `workout_plan` "Full Body Workout", 3 days × 5 exercises, 2,236 tokens | **246.3 s** |

### 7.3 Deterministic (no AI)
- Nutrition Engine (food values, totals, targets).
- BMR and energy formulas.
- Volume, e1RM and records.
- Food search ranking.
- Plan adoption and caps.
- Subscription and entitlement checks.

AI output never supplies nutrient numbers.

### 7.4 Incomplete or blocked
| Feature | Status |
|---|---|
| Plan flow in the app (drafting, polling, preview, adopt) | Widget-tested (18 tests); **not run on the device** (dev-DB migration and worker pending, owner) |
| Knowledge-grounded answers | Implemented; no approved documents |
| Two-phase or streaming generation, progress indicator | Not implemented |
| Legacy synchronous plan path | Kept for older clients. It cannot finish plans on this hardware (H: >88 s) |

### 7.5 Async architecture, queue, timeouts, failures and retries
**Flow.** POST `/ai/plan-requests` returns 202. The `GenerateAiPlan` job runs on connection `database-ai`, queue `ai`. The client polls GET (3 → 5 → 8 → 10 s back-off). A succeeded request carries the preview message; the user adopts it with the explicit existing endpoint.

**Timeouts.** The job timeout is 600 s, with a per-call cap of 540 s. `retry_after` is 660 s (a config test asserts it is greater than the timeout). `failOnTimeout` is on: a worker timeout fails the request as `ai_timeout` and is never re-run.

**Retries.**
- `tries` = 2, with a 30 s backoff, only for provider-unavailable and connection errors.
- Invalid output and timeouts fail immediately.
- Failure codes: `ai_timeout`, `ai_invalid_output`, `ai_unavailable`, `ai_budget_exhausted`, `ai_conversation_full`, `ai_conversation_unavailable`, `ai_internal_error`, `subscription_inactive`.

**Limits.**
- One open request per user, enforced by a partial unique index.
- Cancel keeps the slot until the worker exits.
- A daily plan cap, plus the shared per-user and global AI limits.
- A run-time re-check of account and subscription state.
- `ai:sweep-plan-requests` runs every 5 minutes and marks stale rows.

**Integrity.**
- A refusal is stored as a refusal message, never as a plan.
- A failure stores no plan.
- Cancel is atomic with saving.
- Coach-plan priority and the adoption endpoints are unchanged.

### 7.6 Production infrastructure dependencies
- A Linux queue worker (pcntl), supervised, one per Ollama host.
- A shared cache store (redis or database).
- The scheduler running.
- Ollama on a private network, never public.
- A warm model (`OLLAMA_KEEP_ALIVE`).
- A decision on hardware: CPU (about 4 minutes per plan, chat up to about 1 minute) or GPU (10–50× faster).

---

## 8. Marketing campaign
All three finals were re-rendered on 2026-11-12 from the current footage. Full QC ran this cycle with `03-qc.ps1`: ffprobe, `blackdetect`, `freezedetect`, EBU R128.

| | A: Main ad | B: Full presentation | C: Teaser |
|---|---|---|---|
| Path | `docs/qa/marketing-presentation/final/one-more-rep-spartan-main-ad.mp4` | `…/final/one-more-rep-full-flutter-presentation.mp4` | `…/final/one-more-rep-spartan-teaser.mp4` |
| Duration | 73.0 s | 244.6 s | 14.97 s |
| Resolution / fps | 1080×1920 / 30 | 1920×1080 / 30 | 1080×1920 / 30 |
| Codec | H.264 High yuv420p + AAC 48 kHz stereo 192 kbit/s | same | same |
| Size | 14,246,609 B | 51,505,836 B | 6,671,976 B |
| SHA-256 | `27a2a32c…0ead0b` | `002a1143…d8d5ea` | `d8fdb630…5b9184` |
| Newly rendered | Yes (C) | Yes (C) | Yes (C) |
| Full QC | **PASS**: −16.0 LUFS, peak −1.1 dBFS; one intended fade | **PASS**: −16.0 LUFS, peak −1.0 dBFS; three intended chapter fades; three static title cards ≥ 3 s (by design) | **PASS**: −16.0 LUFS, peak −1.3 dBFS; no black or frozen spans |
| Matches the current app | Yes for the corrected scenes (rest "1m 30s", Arabic digits and "كجم"; frames checked C). Screens changed by D20/D21 do not appear in any video | Same; `b09` and `b17` frames checked (C) | Same; `c03` frame checked (C) |
| Editable sources preserved | Yes: `source/` (compositing scripts, ffgraphs, scenes, typography, audio, mockups), `assets/recordings/` (17 clips, originals kept), previous finals in `final/superseded-2026-11-11/` | Yes | Yes |

**Caveats:**
- The footage comes from the emulator with a synthetic QA account and carries the on-screen note "Real app footage · dedicated QA account · waiting times shortened".
- AI waiting times are shortened in the edit.
- The plan-generation feature is not shown as instant.

---

## 9. Release and deployment readiness
| Gate | Status | Evidence / blocker |
|---|---|---|
| 1. Debug build | **DONE** | Built and installed (C) |
| 2. Release configuration (R8, signing fail-fast, https-only API URL, allowBackup=false, SDK levels) | **DONE** (verified with a throwaway key, H) | `KEYSTORE_PROCEDURE.md`, `verify-release.ps1` |
| 3. Permanent upload keystore | **NOT DONE** | Script started for `D:\SecureKeys\OneMoreRep`; the folder is **empty**, waiting at the owner's hidden password prompt. Claude cannot and must not type it |
| 4. Signed release APK and `verify-release` | **NOT DONE** | Needs gate 3 and production URLs |
| 5. Signed AAB | **NOT DONE** | Same |
| 6. API hosting, domain, TLS | **NOT DONE** | No host or domain chosen (`DEPLOYMENT.md` documents the target) |
| 7. Production PostgreSQL (provisioned, migrated, backups) | **NOT DONE** | — |
| 8. Production AI infrastructure | **NOT DONE** | Section 7.6 |
| 9. Terms and Privacy URLs (published) | **NOT DONE** | None exist; Claude did not invent any. Registration shows the links only when they are configured |
| 10. Google Play (listing, data-safety form, content rating, Play App Signing, store assets, privacy policy) | **NOT DONE** | Play icon 512 px exists; no screenshots or feature graphic for Play; no Console account evidence |
| 11. Backups, monitoring, alerting, incident runbook | **Documented only** | `PRODUCTION_READINESS.md` (cron, workers, backup drill, rollback, incident basics). Nothing provisioned |
| 12. Production mail transport | **NOT DONE** | Dev uses the `log` mailer |

**2 / 12 gates done.**

---

## 10. Remaining problems and owner actions (prioritized)

Column key: **C** = can Claude solve it alone? **Needs** = what is required. **Blocks** = T (testing), RC (release-candidate readiness), PL (production launch).

| # | Problem | Why unresolved | C | Needs | Exact next action | Blocks |
|---|---|---|---|---|---|---|
| 1 | 829 uncommitted changes, unpushed commits | Commit and push were not authorized | No | Approval | Review `git status`, then commit in focused commits and push (or authorize Claude to commit) | Data loss risk for everything |
| 2 | No real-phone testing | No hardware | No | Hardware | Connect an Android 13+ phone and an Android 10–12 phone (USB debugging); run `docs\qa\real-device\device-preflight.ps1 -Apk <apk>`, then `REAL_PHONE_TEST_CHECKLIST.md` | T, RC, PL |
| 3 | Keystore not created | Owner password needed | No | Owner input | Type it in the open window, or run `cd D:\FitnessApp\mobile; powershell -ExecutionPolicy Bypass -File scripts\release\new-upload-keystore.ps1 -KeystoreDir "D:\SecureKeys\OneMoreRep"`; back up as in `KEYSTORE_PROCEDURE.md` | RC, PL |
| 4 | No production API, Terms and Privacy URLs | Hosting and legal pages don't exist | No | External service, legal text | Publish Terms and Privacy; choose the API domain; run `scripts\release\build-release.ps1 -ApiBaseUrl … -TermsUrl … -PrivacyUrl …` (must end "ALL CHECKS PASSED") | RC, PL |
| 5 | Coach, payment, receipt and expired journeys never device-tested | Super Admin token is owner-only; expiry is an owner decision | Partly (Claude can run the kit once a token exists) | Credential, decision | `powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\admin-token.ps1`, then `create-qa-fixtures.ps1 -Apply …`; decide on expiry | T, RC |
| 6 | Async AI not on the dev DB | DB commands refused in this session | Yes, if permitted | Approval or permission rule | `cd backend; php artisan migrate:status` (only `2026_11_20_100001` pending) → `php artisan migrate` → `php artisan queue:work database-ai --queue=ai --timeout=600 --tries=2 --sleep=2`; then R19 on the device | T |
| 7 | Production infrastructure absent (host, DB, mail, cache, worker, scheduler, monitoring, backups, CI) | External accounts and costs | No | External services, approval | Choose providers, then follow `docs/operations/DEPLOYMENT.md` and `PRODUCTION_READINESS.md` | PL |
| 8 | AI capacity on CPU | Hardware | No | Hardware or budget decision | Decide GPU vs accepted latency; set `OLLAMA_KEEP_ALIVE`; Linux worker | PL (UX) |
| 9 | Exercise guidance empty, Arabic food names, FNDDS | Owner approvals; coach review | Partly (dry runs) | Approval, operator name, coach | `php artisan exercises:import-content --apply --operator="<name>"`; FNDDS steps in `DATA_IMPORT_REVIEW_2026-11-12.md` | PL (content quality) |
| 10 | Google Play setup | Owner account | No | External account | Play Console listing, data safety, content rating, Play App Signing, store graphics | PL |
| 11 | Browser QA of the coach and admin dashboards | Never scheduled; needs coach and admin credentials | Partly | Credentials | Run a dashboard pass with fixture accounts | RC |
| 12 | Accessibility, large font, landscape, tablets | Not run | Yes on the emulator (partly) | — | Emulator pass with font scale 1.3, TalkBack, landscape; then real phones | RC |
| 13 | Release-build performance, DevTools profiling, `EXPLAIN` checks, load test | Needs a signed build or DB permission | Partly | Keystore; DB approval | After #3/#4 measure the release build; approve read-only `EXPLAIN` and orphan scans | RC |
| 14 | Open low-severity items L5, L6, O2–O4, L8 retention | Low priority, product choices | Yes (most) | Product decisions for O2/O4 | Schedule a small fix batch | — |
| 15 | Final launcher artwork; owner design sign-off (M8) | Owner or designer | No | Owner | Approve the generated icon or supply artwork | PL |

---

## 11. Final verdict

**NOT READY FOR RELEASE**

**Evidence for this verdict:**
- **No real-device verification of any item** (0 / 27 checklist items). Emulator results cannot stand in for Keystore, Doze, OEM and release-build behaviour.
- **No signed artifact.** The permanent keystore does not exist and production URLs do not exist (gates 3–5 and 9 are open), so a release candidate cannot even be built.
- **Revenue and coach journeys untested on any device**: payment submission and approval, the receipt with its discount line, the coach workspace and plans, and expired read-only mode (4 BLOCKED and 2 PARTIAL screens).
- **No production infrastructure** (gates 6–8 and 10–12) and **no CI**. The whole recent body of work is **uncommitted**.

**What is genuinely strong** (evidence, not assumption):
- 783 / 783 Flutter, 1,753 / 1,753 backend (16,514 assertions) and 220 / 220 PostgreSQL tests pass on the current tree (run this cycle);
- 213 / 213 API routes have tests;
- 21 / 21 QA defects are fixed, 6 of them High, each with a regression test;
- 39 of 46 screens passed on the emulator;
- the async AI plan generation that was previously impossible on this hardware produced a valid plan with real Ollama;
- all three marketing videos passed full QC.

"PARTIALLY VERIFIED — TESTING INCOMPLETE" would understate the gap. It implies a release candidate exists and only coverage is missing, whereas here the signing, hosting and legal prerequisites for a candidate are also absent.

**Safety this cycle:**
- nothing was committed, pushed, deployed, published or uploaded;
- `.env` was not read;
- no passwords, tokens or keys appear in this report;
- no dev-DB commands were run;
- test data created through the app was removed or reverted.
