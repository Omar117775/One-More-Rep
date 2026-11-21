# One More Rep: updated defect register

**Updated:** 2026-11-14 (stabilization phase).
**Supersedes, for status:** `docs/qa/full-system/DEFECT_REGISTER.md` (D1–D21, all fixed on 2026-11-11/12; unchanged and listed at the end).

## Status vocabulary
- FIXED AND VERIFIED
- FIXED — DEVICE VERIFICATION REQUIRED
- PARTIALLY FIXED
- BLOCKED BY OWNER ACTION
- NOT STARTED
- DEFERRED — PAYMENT PHASE

## Verification levels
- **Auto:** automated tests passed in the final run of 2026-11-14.
- **Emu:** checked on the Android emulator (API 35) against the dev backend with the real Ollama model.
- **Real:** checked on a physical phone. No item has reached this level.

## 1. New defects found and fixed in this phase
| ID | Sev. | Module | Description | Root cause | Fix (files) | Regression test | Result | Status |
|---|---|---|---|---|---|---|---|---|
| D22 | Low | Spartan AI (Flutter) | The AI plan day header read "Day 2 • Day 2" (seen on the emulator, `docs/qa/evidence/emulator-2026-11-14/302-…png`) | The header always appended the model's day name, even when it was just the generic "Day N" | `_isGenericDayName()` hides empty, identical or generic "Day N" / "اليوم N" names for the same day (`mobile/lib/features/spartan_ai/ai_plan_widgets.dart`) | `mobile/test/ai_plan_day_label_test.dart` (4 tests, EN and AR) | Auto PASS | FIXED — DEVICE VERIFICATION REQUIRED (needs a fresh plan on the device) |
| D23 | **Medium** (Play policy) | Account deletion (Flutter) | An account that is not yet activated or verified had no in-app deletion path: the activation screen offered only "Sign out" | The deletion entry existed only in Profile, which the activation gate hides | A "Delete account" button on the activation screen; the deletion screen closes itself on success (`mobile/lib/features/activation/activation_screen.dart`, `mobile/lib/features/profile/delete_account_screen.dart`) | `activation_gate_test.dart` "D23" | Auto PASS. **Emu PASS:** two disposable accounts deleted from the activation screen (evidence 306–309, 312); server login with the old credentials returns 422 afterwards | FIXED AND VERIFIED |
| D24 | Low | Auth gate (Flutter) | After deleting an account straight after registering, the app showed the registration form instead of the "Your account has been deleted" notice (Emu, evidence 309) | The gate's stale `_showRegister` flag took priority over the `accountDeleted` branch | The register branch now requires `!accountDeleted`; "Create account" clears the notice (`mobile/lib/features/auth/auth_gate.dart`) | `activation_gate_test.dart` "D24" | Auto PASS. The sign-in-path deletion showed the notice on the emulator (evidence 312); the register-path re-check was not repeated | FIXED — DEVICE VERIFICATION REQUIRED |
| D25 | **Medium** | Training (backend) | `WorkoutProgramService::createOwn` threw an un-imported `AuthorizationException`, so a non-trainee reaching it got a fatal "class not found" error (500) instead of 403 | Missing `use` statement. Found by PHPStan level 0 | Import added (`backend/app/Services/Training/WorkoutProgramService.php`) | `backend/tests/Feature/WorkoutProgramOwnAuthorizationTest.php` | Auto PASS | FIXED AND VERIFIED |
| D26 | Low | Auth config | `config/sanctum.php` declared `token_prefix` twice; the second declaration (default `''`) overrode `omr_`, so production tokens would lose the secret-scanning prefix when the env var is unset | Duplicated config block. Found by PHPStan level 0 | Duplicate removed (`backend/config/sanctum.php`) | `backend/tests/Unit/SanctumConfigTest.php` | Auto PASS | FIXED AND VERIFIED |
| D27 | Low | Dev tooling | `dev:backup-database` read `env()` directly, which returns null once config is cached | `env()` outside config. Found by PHPStan | `config('database.dev_backup.*')` (`backend/config/database.php`, `DevBackupDatabaseCommand.php`) | PHPStan level 0 (0 findings); full suite | Auto PASS | FIXED AND VERIFIED |
| D28 | **High** (feature broken) | Spartan AI nutrition plan | Live run (2026-11-14, qwen2.5:3b): the async nutrition-plan job failed `ai_invalid_output` after 174 s. The live test passed only because it checks integrity (no plan saved), not success | The parser rejected model-invented numbers that failed the arithmetic checks (item 4/4/9 energy, stated vs summed totals) | Addressed by the D29 rework: the model no longer supplies numbers, so those checks are gone | `tests/Live/AiNutritionPlanJobLiveTest.php` (reports success or failure); `AiPlanRequestTest` (retry) | **Live API run against the real catalog (2026-11-15): succeeded in 92 s.** Emu: the in-app plan succeeded on the automatic second generation (attempt 1 `incomplete_below_floor`, attempt 2 OK, 1 m 46 s). Further causes found and fixed: the catalog holds raw forms only (prompt now asks for raw/dry weights; guarded closest-match fallback), and one regeneration on invalid output. Content-free reason codes are now logged for every invalid answer | FIXED AND VERIFIED (Emu; success not guaranteed per attempt with a 3B CPU model) |
| D29 | **High** (requirement violation) | Spartan AI nutrition plan (backend and Flutter) | AI nutrition plans stored the **model's own** per-item kcal and macros, which became the adopted plan's values and the trainee's targets. That contradicts "the backend owns nutrition calculations; AI never invents nutrient values" | The plan schema asked the model for nutrient numbers; adoption copied them | Backend: the model returns foods and amounts only; foods are resolved with `FoodMatcher`; nutrients come from `NutritionEngine::forGrams`; unmatched foods are listed, not invented; legacy plans refuse adoption (`ai_plan_outdated`). Flutter: source label, unmatched list, legacy flag, `planOutdated` message (`ai_models.dart`, `ai_plan_widgets.dart`, `ai_failure.dart`, `ai_strings.dart`) | Flutter `test/ai_nutrition_plan_card_test.dart` (3); backend `NutritionPlanResolverTest` (16), updated `AiAssistantTest`, `AiAdoptionTest`, `AiPlanRequestTest`, `AiHardeningTest` | Auto PASS. Live API: every stored item has a catalog `food_id`, catalog-computed kcal and macros, and `nutrition_source=food_database`; unmatched foods listed (raw spinach; olive oil in ml). Emu: the card shows catalog names and values with "Nutrition values are calculated from the food database." (evidence 322) | FIXED AND VERIFIED |
| D30 | Low | Food matching (meal parse) | `FoodMatcher` confidently matches a phrase to a different food that merely contains its words: "olive oil" → "Anchovies, canned in olive oil" (the catalog's only food with both words) | The plain-word rule counts whole-word hits anywhere in the name | **Plans:** guarded. The resolver rejects a confident or closest match whose head (text before the first comma) shares no food word with the phrase; USDA class heads such as "Fish," and "Nuts," are exempt. **Meal parse:** unchanged. The user sees the catalog name and must confirm before saving | `NutritionPlanResolverTest::test_closest_match_never_takes_a_different_food_that_merely_contains_the_words` | Auto PASS (plans) | PARTIALLY FIXED (meal parse still relies on user confirmation) |
| D31 | Low (UX, nutrition clarity) | AI meal parse (Flutter) | While a parsed line still asks "Choose the food", the meal-total preview chips (the total of the resolved lines only) are drawn directly under the last food card with no "Total" heading. They read as that line's values: the banana's 146 kcal appeared under the unresolved yogurt (Emu 2026-11-15, `marketing/presentation/source/recordings/p02b-meal-result.mp4` seconds 3–8) | `food_ai_screen.dart:192` renders `parse.totalsPreview` after the line list without a label, and while lines are unresolved | **Fixed 2026-11-16:** `mobile/lib/features/food_log/food_ai_screen.dart` shows the server meal total only when every line is resolved and unedited, under a "Meal total" / "إجمالي الوجبة" heading (`food_log_strings.dart`) | `food_log_screens_test.dart` "D31: …hidden while a line is unresolved…" and "D31: with every line resolved the meal total has a heading" | Auto PASS (22/22). **Emu 2026-11-16:** a fully resolved meal shows "Meal total" with 146 kcal (evidence `docs/qa/evidence/emulator-2026-11-14/341-smoke-d31-meal-total.png`); with "greek yogurt" unresolved no meal total is shown (`342-smoke-d31-unresolved.png`) | FIXED AND VERIFIED (Emu) |
| D32 | Low | Coach web dashboard | The trainee profile showed a bare "cm / kg" when height and weight are missing (found in the redesign screenshots; present before the redesign too) | The Blade view printed null values | `coach/trainees/show.blade.php` shows "— cm / — kg" | `CoachWebManagementTest::test_trainee_page_shows_dashes_for_missing_physical_stats` | Auto PASS | FIXED AND VERIFIED (Auto) |

## 2. Security findings (account-deletion review, 2026-11-14; two rounds by `security-reviewer`)
**Round 1:** PASS WITH ISSUES (0 Critical, 0 High). **Round 2:** PASS WITH NOTES.

| ID | Sev. | Finding | Fix | Test | Status |
|---|---|---|---|---|---|
| SR-1 | Medium | Email-existence timing leak: the dummy hash was built per request (also in the existing login path) | One constant cost-12 hash `LoginService::DUMMY_HASH`; exactly one `Hash::check` on every path | `tests/Unit/DummyPasswordHashTest.php`, hardening tests | FIXED AND VERIFIED |
| SR-2 | Medium | Wrong passwords on the API delete endpoint did not count toward the per-account lockout (password guessing with a stolen token) | `assertNotLockedOut()` plus `recordFailure('api_account_deletion')` | `AccountDeletionHardeningTest` | FIXED AND VERIFIED (accepted trade-off: a token thief can trigger the lockout window) |
| SR-3 | Medium | Retained financial rows still hold PII: receipt name/email snapshot, `payer_identifier`, evidence files, revision `reason` | Documented as knowingly retained, pinned by a test; owner decision **D-R11** | Hardening test | PARTIALLY FIXED — BLOCKED BY OWNER ACTION (legal basis and retention) |
| SR-4 | Low | A payment submit or code redemption in flight could complete for a just-deleted account | Re-check of active and not-deleted after the user-row lock (`PaymentService::submitOnce`, `ActivationCodeService::redeem`); no other rule changed | Hardening tests | FIXED AND VERIFIED |
| SR-5 | Low | Cancelled pending relationships were not audited | Ids recorded in `account.deleted` metadata; rows read with `lockForUpdate` and exactly those ids updated | Hardening test | FIXED AND VERIFIED |
| SR-6 | Low | Browser sessions are revoked only with the database session driver | Documented, plus a new `app:production-check` warning | `ProductionHardeningTest` | FIXED AND VERIFIED |
| SR-7 | Low | A super admin deleting themselves through the web route returned a redirect, not a 403 | Plain 403 | `AccountDeletionTest` | FIXED AND VERIFIED |
| SR-8 | Low | A disabled account cannot self-delete on the web (generic failure) | Documented: support or admin deletion | — | FIXED (documentation) |
| SR-9 | Low (round 2) | The dummy-hash cost is fixed at 12; a different BCRYPT_ROUNDS would silently break timing parity | `app:production-check` fails when BCRYPT_ROUNDS differs from the hash cost | `ProductionHardeningTest` | FIXED AND VERIFIED |
| SR-10 | Low (round 2) | The pending-relationship id read and update were not atomic | `lockForUpdate` plus update by the read ids | Deletion suites | FIXED AND VERIFIED |
| S2 | Medium | 8 dependency advisories (`composer audit`, 2026-11-14 audit) | `laravel/framework` 13.42.0, `symfony/*` 8.1.10–8.1.11, plus transitive packages | `composer audit`: "No security vulnerability advisories found"; full suites | FIXED AND VERIFIED |

## 3. Previously open low-severity items
| ID | Item | Status | Evidence |
|---|---|---|---|
| L1 | Terse follow-ups refused | Accepted (unchanged) | — |
| L2 | Background rest-timer alert | NOT STARTED (P3) | — |
| L3 | Previous-session hints | NOT STARTED (P3) | — |
| L4 | Registration reveals a taken email | Accepted (unchanged) | — |
| L5 | Failed AI turns not counted in the daily token budget | FIXED AND VERIFIED (Auto) | `AiFailedTurnBudgetTest`. Cache-backed counter; provider failures before usage is reported are not counted |
| L6 | Cold model fails the first chat turn | PARTIALLY FIXED | `ai:warm-model` plus opt-in schedule (`AI_WARMUP_ENABLED`), Auto with `Http::fake`. Not enabled or measured live. On 2026-11-14 the first emulator chat turn answered, because the model was already warm from the plan job |
| L7 | Rejected plan POSTs consume counters | Accepted | — |
| L8 | AI request content stored twice | FIXED: removed on account deletion; retention in `docs/legal/DATA_RETENTION_DECISIONS.md` | Deletion tests |
| L9 | Shared cache and pcntl for AI workers | Documented, production-check warning | `PRODUCTION_READINESS.md` |
| O1 | `admin_grant` source semantics | BLOCKED BY OWNER ACTION | — |
| O2 | Meal-parse preview shows no calories | **PARTIALLY FIXED.** Emu: a line resolved at parse shows "146 kcal · P 1.1 g · C 34.5 g · F 0.4 g · Calculated from the food database" before confirming (evidence 315). Lines the user resolves by choosing a food show no preview until saved, because Flutter must not calculate nutrients and the backend has no preview endpoint for user-chosen foods | evidence 313–315 |
| O3 | Model grammar | Accepted | — |
| O4 | Registration timezone defaults to UTC | FIXED AND VERIFIED (Emu: the register screen preselected the device zone "America/Los_Angeles", evidence 305) | `account_features_test.dart` |
| O5 | No white rice; Arabic food names empty | BLOCKED BY OWNER ACTION (content import) | — |
| O6 | Exercise guidance pending | BLOCKED BY OWNER ACTION | — |
| O7 | Answer variance | Accepted | — |

## 4. New observations in this phase (not defects)
| ID | Observation | Notes |
|---|---|---|
| O8 | After the emulator process crashed three times (host display or GPU issue, exit 139), the app had lost its stored session and required sign-in | Session restore after force-stop and relaunch works (Emu, verified). Probably device key-store loss on an unclean emulator crash (logcat: "Device key file not found"). Re-check on real phones (R-items) |
| O9 | The AI workout plan took 8 min 32 s on the emulator run (246 s on 2026-11-12) because backend test suites were using the CPU at the same time | CPU hosting is not viable for interactive plan generation under load (G23) |
| O10 | The activation screen tells users "Pay outside the app" | DEFERRED — PAYMENT PHASE (Google Play payments policy, G04) |
| O12 | One full backend run (2026-11-15) had 1 failure in `DashboardDesignTokenTest::test_admin_pages_use_tokens_only`; it passed in isolation and in the immediate full re-run (1815 / 1815) | Intermittent; the message was truncated, so no root cause is established. Watch it in CI |
| O13 | `tests/Live/AiNutritionPlanJobLiveTest.php` runs on the guarded test DB, which has no food catalog, so it cannot produce a successful plan (all foods unmatched) | The real-catalog check is the live API run against the dev backend. Seeding a catalog sample for the live test is a follow-up |
| O14 | The 3B model often under-shoots requested energy (asked for about 2400 kcal; computed 1689–1739 kcal) | The values shown are honest calculations; the plan is a draft the user reviews. Better hardware or model is the lever (G23) |
| O15 | The earlier main ad (`docs/qa/marketing-presentation/final/one-more-rep-spartan-main-ad.mp4`, scene a09) includes about 2 s of Arabic Settings showing the synthetic QA name and email | Re-cut before any public use; left unmodified under the preservation rule. The new promo (`marketing/presentation/`) avoids it |
| O11 | In the meal-parse clarification UI, the selected food chip is only subtly highlighted | FIXED AND VERIFIED (Auto): a local checkmark on the candidate chips; the global theme is unchanged (`food_log_screens_test.dart`) |

## 5. Earlier defects D1–D21 and J13-D1
All fixed with regression tests (see `docs/qa/full-system/DEFECT_REGISTER.md`). Their tests are part of the final passing suites of 2026-11-14 (Flutter 808/808, backend 1797/1797, PostgreSQL 224/224).

**Totals for D1–D30:** 30 found. 29 fixed; D30 is partially fixed (plans guarded, meal parse relies on confirmation). Device notes: D22 checked on the emulator for no regression only (the model gave meaningful day names); D24 checked automatically only; nothing real-phone verified. 0 open High or Medium defects.
