# One More Rep — Remaining QA Completion & Release Readiness (2026-11-23, evening)

Continuation of `reports/ONE_MORE_REP_FULL_QA_REPORT.md` (see its §12). Branch `staging`; `main` untouched. **Nothing committed, pushed, stashed, reset or reverted.**
Evidence: `releases/android-staging/20261122-arabic-l10n/` (`logs/`, `screenshots/l10n-audit/`, `screenshots/connection/`, `nutrition-audit-20261123/`, `apk/`).

**Approval scope for this session:** you chose **"Read-only audit only"** for staging and dev databases. No accounts, plans, vouchers, subscriptions or other records were created. Every workflow that needs such data is reported as **BLOCKED** below; only independent checks were run for those.

**Update (same night):** you then approved isolated QA-only staging data. The previously blocked workflows were run end to end against real staging data, and the results are in **§15**. The summary table below shows the current status. §6–§10 keep the read-only-phase record.

---

## 1. Executive summary — **PASS WITH ISSUES** (production: not ready)

| Area | Status | Evidence |
|---|---|---|
| Arabic/English localization | **PASS** (8 defects fixed) | Static audit of app, API and dashboards; 30+ screens checked on the device in both languages (§2) |
| Nutrition Library translation | **PASS** | Fresh read-only audit: 374/374 foods and 381/381 portions with Arabic names on dev and staging; fingerprints unchanged (§3) |
| Backend QA | **PASS** | 2060/2060 tests, 20,304 assertions (`logs/B09`); PHPStan 0 errors (`logs/B10`); security review PASS WITH ISSUES (LOW only) (§4) |
| Flutter QA | **PASS** | `flutter analyze` clean; **908/908** tests (`logs/F10`; 906/906 before the last fix, `logs/F09`); release **build 8** ALL CHECKS PASSED (§5, §15) |
| Meal logging | **PASS** (approved QA data, §15) | Save, edit, delete, totals, validation, persistence and the server record verified on real staging data. The read-only phase had stopped at Save (§6) |
| Vouchers | **PASS** (non-payment, §15) | Creation rules, eligibility, expiry, inactive, other-trainee, reuse and the 100% redemption on the device, all on real staging data |
| Checkout / Paymob | **PASS** (non-payment stages) / **BLOCKED** (payments) | Quotes, payable refusal (503) and zero-amount activation on real data. Paymob sandbox payments stay BLOCKED (off by design); 210 automated payment tests pass (§8, §15) |
| Coach dashboard | **PASS** (§15) | Real login (API and web), assigned-trainee scope, program and nutrition plan, AR/EN pages, refusals for other trainees and admin pages |
| Super admin | **PASS** (§15) | Real login (API and web), users, plans, grants, activation, relationships, vouchers (API and web form), payments, receipts, audit; AR/EN pages |
| Emulator release testing | **PASS** | Build 8 installed on Pixel 7 / Android 15 (build 7 tested first); no crashes (§11, §15) |
| Staging connectivity | **PASS**, temporary | Staging running; the API URL is a temporary tunnel (§12) |

"With issues" means: several flows could not run without the staging data you didn't approve, the staging URL is temporary, and the Low items in §13 remain. No test fails.

---

## 2. Localization (Phase 1)

**Arabic default, switching and persistence**
- Arabic is the default for a fresh install. Verified on build 1 (`screenshots/ar/ar-01-splash-fresh-install.png`); the code path is unchanged since.
- An explicit English choice survived a cold restart (build 6). An explicit Arabic choice survived a cold restart (build 6, `logs/L01`).
- Switching language never signed the user out and never lost data. Seen many times this session; the app was returned to Arabic at the end.
- Roles: the mobile app is trainee-only (coaches and super admins use the web dashboards). Dashboards use the same Arabic default, with a cookie-persisted switcher (previous session).

**Static audit (untranslated-string counts)**

| Layer | Found | Result |
|---|---|---|
| Flutter app (`mobile/lib`, outside the localization files) | 6 literals in UI parameters, all non-UI (brand name, internal error codes, "UTC"). A broader scan found 141 sentence-like literals: 90 test-only mock data, the rest internal (debug logs, device name, digit tables) | **0 user-facing hardcoded strings** |
| Flutter runtime text | Raw English "unexpected: <exception>" in 4 screens; untranslated client fallback "Request failed (NNN)"; Western digits in Arabic for profile height and age, Spartan AI plan kcal, chat counter and set numbers | **All fixed** (§5) |
| Backend API and dashboard messages | 74 sentence literals outside `__()` with no Arabic key. 45 reach users (AI, throttles, vouchers, activation codes, subscription middleware, legacy-flow 410s, training validation, web flash messages); 29 internal or false positives | **45 now translated** (38 new keys plus `__()` wraps). A new test fails if a user-facing message lacks Arabic |
| Blade templates (93 views) | No bare text except the brand wordmark, the switcher's own "English" label and Laravel's default welcome page at `/` | `/` page open (Low; not served on the API-only staging) |

**Device screen coverage (release builds, staging data)**

| Screen | AR | EN | Notes / evidence |
|---|---|---|---|
| Splash, fresh install | ✓ | ✓ | `screenshots/ar`, `screenshots/en` (earlier builds) |
| Onboarding (7 steps, RTL arrows, skip) | ✓ | ✓ | replay `l10n-audit/ar-12`, `en-01`, `en-02` |
| Register, activation, sign-in, forgot password | ✓ | partly | previous session; EN copy also covered by widget tests |
| Connection Lost (expired host) | ✓ | ✓ (tests) | `connection/fixmsg-01-build5-expired-host-ar.png` |
| Home, quick actions | ✓ | ✓ | `b6-*-01-home`, `l10n-audit/ar-02` |
| Progress (ranges, trends, charts) | ✓ | ✓ | fixed in build 7: `b7-ar-02-progress-fixed`, `b7-en-01/02` |
| Cardio list, form, validation | ✓ | ✓ | `ar-04/05/06`, `en-09` |
| Achievements | ✓ | ✓ | digits verified: "المكتسبة · ٠/٧" (`ar-07`, `en-07`) |
| Workout tab, builder, exercise library | ✓ | ✓ | `b6-ar-02/03`, `b6-en-04`, `en-11` |
| Nutrition tab, food log, search, amount sheet | ✓ | ✓ | `b7-ar-03..06`, `b6-en-02/03`, `b7-en-03` |
| Spartan AI (disabled on staging) | ✓ | ✓ | `en-10` |
| Settings, profile, my coaches | ✓ | ✓ | height digits fixed in build 7: "١٧٥ سم" (`b7-ar-01`) |
| Subscriptions, payments, plans (empty) | ✓ | ✓ | `ar-10/11`, `en-05/06` |
| Dialogs (sign-out, cancelled) | ✓ | ✓ | `b7-ar-07`, `b7-en-04` |
| Landscape | ✓ | — | previous session |
| Checkout and voucher entry | BLOCKED | BLOCKED | no plans on staging |
| Notifications | n/a | n/a | not in the release build (`AppFeatures.showMockFeatures`) |
| Coach and admin web dashboards | snapshots | snapshots | 65 pages rendered in each language (previous session); live login BLOCKED |

**RTL and visual checks.** Screenshots inspected this session:
- Cardio form: right-aligned labels, chips flowing right to left.
- Progress: mirrored range selector, icons on the right.
- Amount sheet: RTL chips, Arabic-Indic numbers, inline Arabic error.
- Achievements.
- The connection screens.

No clipped or overlapping text was seen. A latent overflow in the shared state panels (error/empty/loading/success) in short landscape viewports was found by the test suite and fixed (§5).

---

## 3. Nutrition Library (Phase 2)

Fresh **read-only** exports this session: `php artisan foods:export-names` on dev (`logs/D06`) and on staging (`logs/S20`). Output in `nutrition-audit-20261123/{dev,staging}/`.

| Check | Dev | Staging |
|---|---|---|
| Foods total / live / active | 374 / 374 / 374 | 374 / 374 / 374 |
| Foods with Arabic name | **374 (100%)** | **374 (100%)** |
| Foods missing Arabic / missing English | 0 / 0 | 0 / 0 |
| Arabic names without Arabic script | 0 | 0 |
| Duplicate IDs / duplicate source refs | 0 / 0 | 0 / 0 |
| Portions total (before = after) | 381 | 381 |
| Portions with Arabic name / identical to English | 381 (100%) / 0 | 381 (100%) / 0 |
| Categories with an Arabic label | 19 / 19 | 19 / 19 |
| Integrity fingerprints (protected columns, nutrition, English names, portions) | identical to the 2026-11-22 post-translation baseline | identical to dev and to the baseline |
| Export files (foods.csv, portions.csv) | byte-identical to staging | — |

**Ambiguity and review.** 33 translations are marked medium confidence: 32 foods and 1 portion label, listed in `database/data/food_names_ar.csv` and `database/data/food_portion_names_ar.csv` (confidence column). They await owner review; none was guessed silently.

**Aliases.** Dev has 316 search aliases from alias review; staging has 0. This doesn't affect translation coverage, but staging search relies on names alone.

**Search validation**
- Device, Arabic UI:
  - Arabic-typed queries (تفاح; partial شوفا; spelling variant فراوله) on build 4;
  - an English query showing Arabic names on builds 6 and 7.
- Device, English UI: "oats" and "apple" on build 6/7.
- Server tests: the PostgreSQL Arabic search tests (normalization of hamza, ة/ه, ى/ي, diacritics, ال/و/بال/لل prefixes) passed earlier (`logs/B06`, 243/243). The SQLite search tests are included in the 2060/2060 run.

**Import compatibility.**
- **USDA re-import:** a new USDA release updates English names, nutrients, categories and portion grams but never touches Arabic names. Confirmed in `UsdaFoodImporter` and guarded by the new test `FoodReimportKeepsArabicNamesTest` (10 assertions).
- **Foods added by a future import:** they show their English name until translated. Workflow: `foods:export-names --only-missing`, then `foods:import-arabic-names` (keyed by source and source_ref, with an English-name guard).

---

## 4. Backend QA (Phase 3)

- **Earlier verified results (kept):** SQLite 2055/2055 (`B08`), PostgreSQL integration 243/243 (`B06`), PHPStan 0 (`B07`).
- **This session:**
  - Changes: message localization (45 messages), the re-import test and a localization scanner test.
  - Commands: `php artisan test` → **2060/2060 passed, 0 failed, 0 skipped, 20,304 assertions** (`logs/B09`); `vendor/bin/phpstan analyse` → **0 errors** (`logs/B10`).
  - Pint was run by the implementing agent on the changed folders; only the intended files changed (checked by modification time).
  - The PostgreSQL suite was not re-run: no database-specific code changed.
- **New tests (+5):**
  - user-facing-message scanner (`LocalizationCompletenessTest`);
  - Arabic API assertions for the voucher, activation-code and schedule messages;
  - USDA re-import keeps Arabic names.
- **Security review** (`security-reviewer`): **PASS WITH ISSUES.**
  - Message-only changes: statuses, error codes, rate limits and authorization are unchanged.
  - The voucher and activation-code failures stay one uniform message in Arabic.
  - No placeholder injection or XSS path; no secrets in translations.
  - Only finding (LOW): the whole `backend/lang/` directory is untracked in git and must be committed with this work. Some views print translations raw (`{!! !!}`), so their text needs code review.

**Coverage map: existing automated tests by area.** Counts come from test-file names in `tests/` matched by keyword, so they are approximate and areas overlap (e.g. a nutrition-plan test counts under both subscriptions and nutrition). All of them pass in `B09`.

| Area | Test files / tests | Examples |
|---|---|---|
| Auth, registration, verification, password reset | 6 / 49 (plus login and logout cases inside the security suites) | WebPasswordReset (19), Registration (9), AuthFlow (8), PasswordReset (6), EmailVerification (6) |
| Roles, permissions, tenant isolation | 10 / 105 | AuthorizationTenantIsolation, RoleEnforcement, P0DashboardSecurity, P2BSecurity |
| Coach–trainee relationships | 4 / 36 | AdminRelationship, RelationshipApproval |
| Subscription plans, grants, expiry, renewal | 20 / 248 | SubscriptionLifecycle, SubscriptionEnforcement, PlanCodes |
| Activation codes (legacy) | 6 / 63 | ActivationCodeRedeem, J11ActivationCodeJourney |
| Paymob, checkout, webhooks, refunds | 18 / 210 | PaymobWebhook, Checkout, PaymentRefund, PaymobLegacyRetirement |
| Discount vouchers | 5 / 32 | DiscountVoucher, DiscountConcurrency, VoucherMath |
| Workout programs, sessions, exercises, schedule | 26 / 214 | WorkoutProgram, WorkoutSession, Schedule |
| Progress, analytics, records, achievements | 7 / 83 | AnalyticsOverview, ProgressRecord, Achievements |
| Nutrition library and food search | 34 / 358 | FoodSearch*, FoodArabicNamesImport, FoodImporter* |
| Meal logging | 2 / 27 | FoodLog, FoodLogFlow |
| AI (including the disabled state) | 28 / 332 | AiAssistant, AiHardening, FoodAiParse |
| Profile and account deletion | 4 / 39 | Profile, AccountDeletionFlow |
| Rate limiting | 37 assertions of HTTP 429 across suites | login, register, password, voucher, activation |
| Web dashboards | 14 / 141 | WebDashboard, CoachWebManagement |

**Security checklist (evidence)**

| Requirement | Evidence |
|---|---|
| Trainees can't read other trainees' data; coaches can't reach unassigned trainees | Tests include `test_coach_cannot_access_unassigned_trainee`, `test_coach_cannot_access_another_coach_trainee`, `test_trainee_cannot_access_another_trainees_cardio`; foreign IDs are indistinguishable from missing ones |
| No privilege escalation | `test_profile_update_rejects_privilege_escalation_fields`; role middleware tests |
| Expired subscriptions blocked; personal data still accessible | SubscriptionEnforcement and Lifecycle tests. On the device, meal saving is refused while profile, progress and history stay readable |
| Payments activate only after a verified webhook; idempotency | PaymobWebhook tests: HMAC first, amount, currency, integration, a single claim |
| Vouchers can't be abused | uniform failures, limits, concurrency and math tests |
| No sensitive data in errors or logs | `APP_DEBUG=false` (staging preflight), generic JSON errors; translations contain no secrets (security review) |
| No production secrets or data | staging is Neon staging-only and Paymob is unset (preflight `logs/S19`) |
| No WhatsApp integration | 0 references in `backend/app`, `routes`, `config`, `mobile/lib` |

---

## 5. Flutter QA

- `flutter analyze`: no issues.
- `flutter test`: **906/906** (`logs/F09`). The first run after the fixes failed 1 test (`logs/F08`): a 6 px panel overflow at 640×320 with text scale 1.3. It was fixed at the root (scrollable panels) and re-run.
- **Defects fixed this session** (with regression tests):
  1. **Progress screen 422 in the evening.** The date window was built from the UTC clock (`progress_view_model.dart`), so `to` could be "tomorrow" in the trainee's timezone. Now `to` is omitted and `from` is the local calendar day. Verified on the device at UTC 03:00 / 19:00 local.
  2. **Raw "unexpected: <exception>" text** on Home, Workout, Cardio and Progress. The localized generic error is shown instead.
  3. **"Request failed (NNN)" fallback** localized in EN/AR, including in the shared error panel.
  4. **Arabic-Indic digits** for profile height and age, Spartan AI plan kcal, the chat counter and set numbers.
  5. **Shared state panels** (loading, error, network error, empty, success) scroll instead of overflowing in short viewports.
- **Release build 7:**
  - built with `scripts/release/build-release.ps1`; the API health pre-check passed;
  - **ALL CHECKS PASSED** (`logs/A08`): package `com.onemorerep.mobile`, 1.0.0 (versionCode 1), minSdk 24, targetSdk 36, release, not debuggable, pinned upload certificate.
  - APK SHA-256 `aaa7897897ec2dd201b182a8d46f360529950cf245db317f854795e6d77598a5`, 60,222,010 bytes; AAB SHA-256 `f9533ec4ca3067401768be0e3ad8e7f9b6b8938e1863a282c8fa539e8b2de07d`.
  - Builds 4, 5 and 6 are archived under `apk/superseded-build*`.

---

## 6. Meal logging (Phase 4)

**Why it was blocked before:** the staging test trainee has no active subscription. Food-log writes require `subscription.active:trainee` and the nutrition feature. Unblocking needs a subscription grant (admin API or 100% voucher checkout), which needs a staging super admin and plans. That setup was not approved this session.

| # | Step | Result |
|---|---|---|
| 1 | Open Nutrition | ✓ AR and EN |
| 2 | Search in Arabic | ✓ Arabic-typed search on build 4. On build 7, Arabic UI with Arabic names shown for an English query (adb cannot type Arabic; the Gboard key mapping was used on build 4) |
| 3 | Search in English | ✓ "oats", "apple" |
| 4–5 | Select food, open details | ✓ |
| 6 | Select serving/portion | ✓ "١ حصة مرجعية (RACC) (١٤٠ جم)" and "1 serving (RACC) (40 g)" |
| 7 | Adjust quantity | ✓ 2 portions; grams mode 100 g and 250 g |
| 8 | Calories and macros | ✓ Consistent with the stored per-100 g values (Fuji apple ≈64.7 kcal, 15.7 g carbs per 100 g): 140 g → 91 kcal; 2 × 140 g → 181 kcal; 100 g → 65 kcal; 250 g → 162 kcal / 39.3 g carbs. Oats 40 g → 153 kcal, P 5.4 g, C 27.5 g, F 2.4 g |
| 9 | Choose the meal (breakfast/lunch/dinner/snack/other) | ✓ |
| 10 | Save | **Refused by the server, as designed**: AR "انتهى اشتراكك، لذلك تعذّر الحفظ…", EN "Your subscription has expired, so this could not be saved…" (`b7-ar-06`, `b7-en-03`). No record created |
| 11–19 | Saved meal in the daily log, daily totals, edit, remove, recalculation, restart persistence, database records | **BLOCKED**: needs an active subscription on the test account. Covered server-side by FoodLog and FoodLogFlow (27 tests, including totals, edit, delete and isolation) |

---

## 7. Vouchers (Phase 5) — device **BLOCKED**

Staging has no subscription plans and no vouchers, so the voucher field in checkout cannot be reached. Creating them needs a super admin (not approved).

| Scenario | Device | Server tests (pass in `B09`) |
|---|---|---|
| Valid, invalid, expired, already used, usage limit | BLOCKED | DiscountVoucher (uniform 422 for every failure), limits, the double-redemption test |
| Percentage discount, calculation, currency in minor units | BLOCKED | VoucherMath, Checkout |
| Fixed-amount discount | n/a | Not supported by design: percentage 15–100% only (AGENTS.md) |
| 100% voucher → zero amount, activated without Paymob (`fully_discounted`) | BLOCKED | Checkout, Subscription tests |
| Concurrent or duplicate redemption | BLOCKED | DiscountConcurrency |
| Error messages AR and EN | BLOCKED | invalid-voucher message now translated; Arabic API test added |
| No negative or invalid totals, no unauthorized discount | BLOCKED | VoucherMath and CodeDiscountSeparation tests |

---

## 8. Checkout / Paymob (Phase 6) — sandbox **BLOCKED**

- **Staging configuration:** Paymob keys are empty by design. The preflight requires that (`logs/S19`: "Paymob keys are empty (no payments on staging)"), and no sandbox credentials exist. No real transaction was attempted.
- **Not testable without plans or credentials:**
  - checkout initialization, the "payment unavailable" answer, sandbox success, failure, cancel and pending, and the redirect;
  - activation after a verified payment;
  - 100% vouchers at checkout.
- **Server tests (210) cover, and pass:**
  - Paymob webhook HMAC-SHA512 checked first;
  - matching by the signed order ID; amount, currency and integration validation;
  - idempotent processing (a single claim; pending → paid only);
  - refunds and voids;
  - checkout initialization with a faked gateway;
  - legacy-flow retirement (410).

---

## 9. Coach dashboard (Phase 7) — live **BLOCKED**

- **Why:** no coach account exists on staging, and creating one wasn't approved. The local staging server is also API-only by design: dashboards answer 404 through the tunnel.
- **Independent evidence:**
  - 141 web-dashboard tests and 113 role/isolation tests pass, including coach-only access to assigned trainees and identical errors for foreign IDs;
  - 36 relationship tests;
  - previous session: all 65 dashboard pages rendered in Arabic and English with visual inspection of key pages (`docs/ui/snapshots/l10n-20261122-{ar,en}/`).
- Dashboard flash messages that were English-only in Arabic (coach subscription, knowledge base) are now translated.

## 10. Super admin (Phase 8) — live **BLOCKED**

- **Why:** no staging super admin exists. The project's `user:create-super-admin` command needs an interactive password prompt, and creating one wasn't approved.
- **Independent evidence:**
  - admin API and web tests are included in the role, subscription, voucher, payment and relationship suites above;
  - `test_super_admin_with_coach_role_not_assigned_gets_403`;
  - audit-log tests;
  - admin pages are in the 65-page snapshot set.

---

## 11. Emulator QA (Phase 9)

- **Emulator:** `Pixel_7_API_35`, Android 15 (API 35), x86_64, 1080×2400 @ 420 dpi.
- **Build 7 on the device:**
  - installed as an update with data kept; the installed APK hash matches build 7;
  - the compiled-in API host is `https://ordering-aims-cet-establishment.trycloudflare.com/api/v1` (`logs/E13`).
- **Functional checks:**
  - real staging data on Home, Progress, Nutrition and the meal sheet;
  - language switching and persistence;
  - dialogs;
  - the meal-save refusal in AR and EN.
- **Logs:** no crashes, no FATAL entries, no app errors (`logs/E14`). Staging served 184 connections with no logged server error.
- **Screenshots:** `screenshots/l10n-audit/` (68 files: screenshots plus text dumps) and `screenshots/connection/`. The screenshots named in §2 and §6 were opened and inspected.

## 12. Connectivity, staging and permanent hosting (Phase 10)

**Current state**
- Local staging is **running**. Loopback `php -S`, `APP_ENV=staging`, Neon, plus a queue worker and scheduler.
- The quick tunnel is active: `https://ordering-aims-cet-establishment.trycloudflare.com/api/v1`. Health is 200 locally and through the tunnel.
- The database is healthy: preflight all PASS (`logs/S19`); the read-only export succeeded (`logs/S20`).
- **Tunnel dependency:** the URL lives only while this PC stays on, awake and online with staging running. A restart or stop kills it, and every installed APK must be rebuilt.
- **Startup procedure:** a step-by-step runbook was added to `docs/qa/deployment-release/flutter-staging-build.md` ("Runbook: staging after a laptop shutdown or restart").

**Permanent hosting assessment.** Prices are approximate as of my last information; check current pricing before deciding.

| Option | What it fixes | Limits | Cost |
|---|---|---|---|
| Render web service (blueprint `render.yaml`: Docker, Frankfurt, branch `staging`, health check) + Neon | Always-reachable HTTPS URL; no laptop needed | Free plan sleeps after inactivity (slow first request), ephemeral disk, monthly hour limits. Uploads are lost on redeploy unless object storage is added | Free tier for occasional QA; roughly $7/month for an always-on starter instance; Neon free tier is fine for staging |
| Named Cloudflare Tunnel on a domain you own | A stable hostname; no rebuilds after restarts | Still needs this PC on and awake | Tunnel free; a domain is about $10–15/year |

**Recommendation**
1. Register a domain you own and choose a permanent staging hostname, e.g. `api-staging.<your-domain>`. Compile **that** hostname into the app. Changing hosting later then needs no app update.
2. **Short term:** point it at a named Cloudflare Tunnel (no hosting cost) to stop the rebuild cycle.
3. **For beta testers:** deploy the existing Render blueprint on an always-on paid instance, with Neon (staging project) and the custom domain (managed TLS). Add object storage for uploads.
4. **For production:**
   - a separate production database with backups;
   - a paid always-on host;
   - monitoring and alerts;
   - Paymob live keys (separate owner approval);
   - hosted legal pages;
   - secrets only in the provider's environment;
   - `TRUSTED_HOSTS`/`TRUSTED_PROXIES` set and `APP_DEBUG=false`.

Deploying or changing DNS needs your accounts and explicit approval; nothing was deployed.

---

## 13. Remaining issues

| Severity | Issue | State |
|---|---|---|
| Critical | none | — |
| High | Staging API URL is a temporary tunnel; every restart needs a rebuild and reinstall | Documented (runbook); permanent fix needs your accounts (§12) |
| High | Meal logging save/edit/delete, vouchers, checkout, coach and super-admin flows not verified end-to-end on staging | **BLOCKED**: needs approved staging data (super admin, plans, subscription, vouchers, coach) |
| High | Paymob sandbox never exercised | **BLOCKED**: no sandbox credentials; Paymob is off on staging by design |
| Medium | `backend/lang/` (all translations) and other new files are untracked in git | Must be committed with this work (security review finding; commits need your approval) |
| Medium | Local staging is slow (single-threaded `php -S` + remote DB): home takes 30–60 s on a cold start | Mitigated by the 90 s timeout; fixed by real hosting |
| Medium | Terms/Privacy URLs are placeholders (`onemorerep.invalid`) | Open: needs hosted legal pages |
| Low | 33 medium-confidence food translations | Awaiting owner review |
| Low | Exercise names and categories are English-only | Needs an approved data migration |
| Low | Laravel's default welcome page at `/` (English) | Open; not exposed on API-only staging |
| Low | Payments empty state mentions "review status" (manual-payment era wording) | Open copy tweak |
| Low | The "subscription expired" message is also shown to accounts that never had a subscription | Open copy tweak |
| Low | Workout builder discards edits on back without asking | Open UX item |
| Low | Stored notes (`ActivationRequest.resolution_note`, recipe `source_note`) are saved in English | Open; needs a design decision |
| Low | Suggested extra tests: Arabic-header runs of the uniform voucher and activation failure cases; status/code invariance for 403/409/410 with Arabic | Open (security-review suggestion) |

**Fixed and verified this session:**
- Progress 422;
- raw unexpected-error text;
- the untranslated request-failed fallback;
- 4 Arabic-digit gaps;
- panel overflow;
- 45 untranslated backend messages;
- the import-compatibility test gap.

## 14. Release readiness

- **More staging testing:** **Yes.** Build 7 works against the running staging server. Keep the PC on and awake; after any restart, follow the runbook.
- **Beta testers:** **Not yet.** First:
  - a stable staging host and domain;
  - approve the staging QA data setup so meal logging, vouchers, 100% voucher checkout, coach and super-admin flows can be verified end to end;
  - commit the untracked work, including `backend/lang/`;
  - host the legal pages.
- **Production:** **No.** Additionally required:
  - Paymob sandbox, then live verification (separate owner approval);
  - a production environment with backups and monitoring;
  - full end-to-end QA on the permanent host;
  - code review of the complete uncommitted diff;
  - store listing and privacy requirements.

---

## 15. Approved staging QA data: end-to-end results (2026-11-23, 19:30–22:30 PST)

You approved isolated, QA-only test data on staging. Safeguards kept:
- No existing record or account was modified or deleted; your own account (user 1) was not touched.
- Credentials exist only in git-ignored files (`backend/storage/app/private/staging-qa-accounts.json`, `staging-qa-trainee.json`); none appear in logs or reports.
- Paymob stayed off: no real or simulated payment. The only activation path used is the real checkout code with a 100% voucher (zero amount, `fully_discounted`).
- No destructive commands, and no clean-up of the QA data.

### 15.1 How the QA data was created
| Item | How | Evidence |
|---|---|---|
| QA super admin (user **3**) | A local script that mirrors `php artisan user:create-super-admin` step by step: same validation, verified + active, `super_admin` role, `user.super_admin_created` audit entry. The command itself reads its password only from an interactive console (Windows hidden input), so it can't be scripted | `logs/Q01` |
| QA trainee B (user **4**) | Real public registration API | `logs/Q02` |
| QA coach (user **5**) | Real admin API (`POST /admin/users`), as the QA super admin | `logs/Q02` |
| Email steps for users 4 and 5 | Staging can't send email (see 15.4) and the inbox is your Mailtrap account. A local script did exactly what the links do (verified email; coach password) for these two fresh QA accounts only | `logs/Q03` |
| Plans, grants, activation, relationship, vouchers | Real admin API | `logs/Q04` |
| Coach program, assignment, nutrition plan | Real coach API | `logs/Q08` |
| Trainee A subscription | Real checkout on the device with the 100% voucher | `screenshots/qa-e2e/ar-01…ar-07` |

**QA records (IDs only; purposes are in the git-ignored `backend/storage/app/private/staging-qa-inventory.json`)**
- Users:
  - 2 QA trainee A (existing QA account);
  - 3 QA super admin;
  - 4 QA trainee B;
  - 5 QA coach.
- Plans:
  - 1 "QA Trainee Monthly (staging test)", 300.00 EGP, 1 month, workout + nutrition;
  - 2 "QA Coach Monthly (staging test)", 500.00 EGP.
- Subscriptions:
  - 1 coach, admin grant;
  - 2 trainee B, admin grant, then **canceled** by the admin for the access test;
  - 3 trainee A, zero-value voucher checkout, active 24 Nov → 24 Dec. Receipt **OMR-2026-000001**.
- Relationship 1: coach 5 → trainee A, workout + nutrition.
- Vouchers:
  - 1 `QA-FULL100-A1123` (100%, A only, plan 1, limit 1; redeemed 1/1);
  - 2 `QA-PCT25-1123` (25%, limit 5);
  - 3 `QA-EXPIRED-1123`;
  - 4 `QA-NOTYET-1123`;
  - 5 `QA-BONLY-1123` (B only);
  - 6 `QA-INACTIVE-1123` (deactivated);
  - 7 `QA-WEB15-1123` (15%, created through the admin web form).
- Coach: workout program 1, assignment 1 (to A), nutrition plan 1 (for A).
- Trainee A's own nutrition plan 2.
- Food log:
  - A: entry 1 kept (140 g Fuji apple, 91 kcal); entry 2 deleted in the delete test;
  - B: entry 3.

### 15.2 Results against real staging data (device, API and dashboards)
| Workflow | Status | What was verified | Evidence |
|---|---|---|---|
| Meal logging | **PASS** | See the details below the table | `qa-e2e/ar-08…ar-15`, `logs/Q07` |
| Vouchers | **PASS** (non-payment) | Every eligibility and validation case; see below | `logs/Q04`, `Q05` (15/15), `Q06` (2/2), `Q10` |
| Checkout | **PASS** (non-payment) / **BLOCKED** (payment) | Quotes and refusals; see below | `logs/Q05`, `qa-e2e/ar-01…ar-07` |
| Subscription lifecycle | **PASS** | Grants, activation, cancellation and access control; see below | `logs/Q04`, `Q07` |
| Role isolation and security | **PASS** | Trainees, coach scope and admin-only endpoints; see below | `logs/Q07` (32/32), `Q08`, `Q10` |
| Coach | **PASS** | API and web dashboard; see below | `logs/Q08` (12/12), `Q10`, `qa-e2e/ar-16/17` |
| Super admin | **PASS** | API setup and web dashboard; see below | `logs/Q04`, `Q10` |

- **Meal logging:**
  - On the device (Arabic): save 2 × 140 g Fuji apple = 181 kcal, then add 40 g oats = 153 kcal. The day total became **334 kcal, P 5.8 g, C 71.5 g, F 2.8 g**.
  - Editing the apple to 1 portion gave **244 kcal / P 5.6 / C 49.5 / F 2.6**. Deleting the oats (Arabic confirmation dialog) gave **91 kcal**.
  - A zero amount is blocked ("أدخل كمية أكبر من صفر"), and the entry survives a cold restart.
  - Server side: entry 1 is stored for the local date 2026-11-23 and the summary is 91 kcal. The server rejects 0 g and client-supplied kcal, with Arabic validation text.
- **Vouchers:**
  - Admin creation rejects <15%, >100%, short codes, duplicates and reversed windows (5/5). The admin web form creates a 15% voucher and rejects 10%.
  - Quotes: no voucher = 30000 minor; 25% = discount 7500, final 22500; codes are case-insensitive; 100% = final 0.
  - Expired, not-yet-valid, inactive, other-trainee and unknown codes all get the same 422 `voucher_invalid` ("This voucher cannot be applied." / "لا يمكن تطبيق هذه القسيمة.").
  - Coaches can't buy trainee plans. On the device: apply, see the separate −300.00 line, remove, re-apply, activate. Reuse after redemption is refused for A and B; the admin view shows 1/1 redeemed.
- **Checkout:**
  - A payable checkout is refused with 503 `payments_unavailable` (EN/AR) and creates no payment record. A client-supplied price is rejected.
  - The zero-amount checkout activates the subscription with receipt OMR-2026-000001. The device shows "تم تفعيل الاشتراك", then active until ٢٣ ديسمبر ٢٠٢٦, 1 receipt.
- **Subscription lifecycle:**
  - Admin grants work for the coach and trainee B; admin activation of trainee B works; voucher activation works for A.
  - After the admin cancels B: `has_access=false`, and food-log writes get 403 `subscription_expired` ("انتهى اشتراكك. جدّد اشتراكك لاستخدام هذه الميزة."). B can still read its own history.
  - Time-based expiry can't be observed with 1-month plans; it is covered by automated tests.
- **Role isolation and security:**
  - A and B see only their own food log; editing or deleting the other's entry → 404. B can't see or open A's coach assignment.
  - The coach lists only A; trainee B, your account and B's progress, workouts and nutrition plans → 403/404.
  - `/admin/*` → 403 for trainees and the coach; the coach can't create plans; trainees can't create vouchers or use coach endpoints.
  - On the web: anonymous users are sent to login; the admin without a coach role is refused on `/coach`; the coach is refused on `/admin`; a trainee can't sign in to the dashboards.
- **Coach:**
  - API: exercise search; create program 1 and assign it to A; create nutrition plan 1 for A. Both are refused for unassigned B (422/403). Reads of A's workouts, analytics and progress work.
  - Web dashboard (real login): dashboard, trainees, A's profile, programs, program 1, subscription and exercises render in AR (RTL) and EN (LTR) with the QA data.
  - Device: A sees "QA Coach (staging test)", the program (1 day, 1 exercise, starts ٢٣ نوفمبر ٢٠٢٦) and the read-only coach nutrition plan (153 kcal).
- **Super admin:**
  - API: users, plans, grants, activation, relationships, vouchers, deactivation and cancellation.
  - Web dashboard (real login), AR and EN: dashboard, users, coach and trainee pages, relationships, plans, plan 1, vouchers, voucher 1, payments, receipts, nutrition plans and audit log. Key pages were visually inspected (vouchers AR, coach trainees AR, receipts AR).

**BLOCKED because Paymob is disabled (by design on staging; no sandbox credentials):**
- sandbox card/wallet payment;
- Paymob redirect and webhook delivery;
- pending → paid;
- failed, cancelled and expired payments;
- provider refunds and voids;
- payable checkout with a below-100% voucher.

These are covered only by the automated payment tests (210, faked gateway and HMAC; pass in `logs/B09`).

### 15.3 Automated tests (separate from the real-data tests above)
- Flutter: **908/908** (`logs/F10`), including 2 new regression tests for the pull-to-refresh fix; `flutter analyze` clean.
- Backend: no backend code changed in this phase, so the last full run stands: **2060/2060**, PHPStan 0 (`logs/B09`, `B10`). Not re-run.
- Release **build 8**: SHA-256 `626a55abdc43359fa7aa7ea875e016551fbba1c2e4c60de3c4a165284e208011`; **ALL CHECKS PASSED** (`logs/A09`); installed (`logs/E15`); no crashes (`logs/E16`). Build 7 is archived in `apk/superseded-build7-20261123-2222/`.

### 15.4 Defects and findings from this phase
| Item | Severity | State |
|---|---|---|
| Empty Nutrition tabs ("From my coaches", "My plans") and the coach-workspace nutrition section couldn't be pulled to refresh; a new coach plan appeared only after an app restart | Medium | **FIXED**: shared `OmrRefreshableEmpty`; 2 regression tests. Verified on the device (build 8): plan 2 appeared on the empty tab after a pull, with no restart |
| Staging queue worker stopped after its 1-hour `--max-time` and was never restarted, so queued jobs (e.g. emails) stay pending | Medium | **FIXED in `deploy/local-staging/start-local-staging.ps1`** (restart loop; syntax dry-run verified). Takes effect at the next staging start; not exercised live, because restarting staging changes the URL |
| Staging email delivery fails (`Symfony Mailer UnexpectedResponseException`); invitations, verification and password-reset emails aren't delivered | High for onboarding testers | **OPEN, needs you**: check the Mailtrap credentials/limits in `.env.staging` (I can't read that file or your Mailtrap account) |
| Coach dashboard date "نوفمبر 24, 2026" (English order, Arabic month) | Low | Open |
| Arabic plan card shows "300.00 EGP" (Western digits) while the checkout breakdown shows "٣٠٠٫٠٠ EGP" | Low | Open |
| After a checkout, the subscriptions screen shows the previous state for a few seconds while it reloads (no indicator on the slow staging server) | Low | Open |

### 15.5 Updated release readiness
- **More staging testing:** **Yes.** All core trainee, coach and admin workflows now pass end to end on real staging data (except the payment-provider steps).
- **Beta testers:** **Not yet.** Still needed:
  - a stable staging host and domain;
  - working staging email (onboarding needs verification and reset emails);
  - committing the work, including `backend/lang/`;
  - hosted legal pages;
  - ideally the Paymob sandbox, to exercise paid checkout.
- **Production:** **No.** Also needed:
  - Paymob sandbox, then live verification;
  - production hosting with backups and monitoring;
  - full regression on the permanent host;
  - code review of the full uncommitted diff.
- **QA data left on staging** (as instructed): the QA plans are visible to staging trainees. An admin can deactivate them later if wanted.

---

## 16. Hosting status (2026-11-23, 23:15 PST)
- Staging is moving from the laptop and tunnel to **Render (free) + the existing Neon staging database**; see `reports/FREE_HOSTING_MIGRATION_REPORT.md`.
- **Verified:** backup, integrity baseline, free-tier limits, and the upload guard (backend **2062/2062**).
- **Update 2026-11-25:**
  - The independent security review **passed** after fixes: proxy trust, no access log, opt-in migrations, blocking production check, and equal-time web login.
  - Backend **2064/2064**.
  - The changes are committed and pushed to `origin/staging` with your approval (`main` untouched).
  - A deploy blocker was found and fixed first (`06bd7c7`): Render's health check got 400 from the strict host list. Backend **2068/2068**.
- **Pending:** your Render Blueprint (sign-in, plus pasting `DB_URL`) and the hosted verification. The laptop staging stays the fallback until you accept.
