# One More Rep: checkpoint (stabilization phase, end of 2026-11-15 session)

**Branch:** `main` at `7360a85`. **874 working-tree entries are uncommitted**, and 22 local commits are not on `origin/main`. **Nothing was committed, pushed, reset, stashed, cleaned or reverted.**
**Payment and Google Play billing remain DEFERRED** to the final payment phase. No gateway, Play Billing, WhatsApp or purchase-flow work was done.

## Status
**All independently executable stabilization tasks are complete or genuinely blocked.**

| Document | Contents |
|---|---|
| [`ONE_MORE_REP_FINAL_TECHNICAL_READINESS.md`](ONE_MORE_REP_FINAL_TECHNICAL_READINESS.md) | Final report: the G01–G62 status table and results |
| [`UPDATED_DEFECT_REGISTER.md`](UPDATED_DEFECT_REGISTER.md) | Defects D22–D30, security findings SR-1–SR-10, items O1–O14 |
| [`ONE_MORE_REP_IMPLEMENTATION_PROGRESS.md`](ONE_MORE_REP_IMPLEMENTATION_PROGRESS.md) | Batch log 1–16 |
| [`OWNER_ACTIONS_REQUIRED.md`](OWNER_ACTIONS_REQUIRED.md) | Everything that needs the owner |

## Done in the 2026-11-15 session
1. **D29 (High, requirement):** AI nutrition plans had stored model-invented kcal and macros.
   - Now the model returns foods and amounts only.
   - `NutritionPlanResolver` matches catalog foods. Values come from `NutritionEngine`. Unmatched foods are listed and never invented. Legacy plans are refused at adoption (`ai_plan_outdated`).
   - Flutter shows the source label, the unmatched list, a legacy flag and a `planOutdated` message.
2. **D28 (High):** the nutrition-plan job failed `ai_invalid_output`. Causes found with new content-free reason codes:
   - model arithmetic checks (removed by D29);
   - a catalog of raw forms only (prompt now asks for raw/dry weights, plus a guarded closest-match fallback);
   - model variance (one automatic regeneration).

   **Live API against the dev catalog: succeeded in 92 s. Emu: succeeded on the regeneration** (evidence `docs/qa/evidence/emulator-2026-11-14/320–323`).
3. **D30 (Low):** `FoodMatcher` matched "olive oil" to "Anchovies, canned in olive oil". Plans are guarded by a head-word check with class-head exemptions. Meal parsing still relies on user confirmation (partially fixed).
4. **G44:** deprecation headers on the synchronous plan path.
5. **G42 (partial):** OpenAPI route inventory, `docs/api/openapi.route-inventory.json`.
6. **G47/G48 (partial):** 320 dp × 1.3 text tests for Delete account and Settings, EN and AR.
7. **O11:** checkmark on the selected food candidate.
8. **D22:** checked on the emulator for no regression (meaningful day names kept).

## Last test results (final tree, 2026-11-15)
| Suite | Result |
|---|---|
| Backend | **1816 / 1816 passed** (16,936 assertions). One earlier full run had 1 intermittent failure in `DashboardDesignTokenTest` (O12); it passed in isolation and in every re-run |
| PostgreSQL integration | **224 / 224 passed** (before the header-only G44 change) |
| Pint, PHPStan level 0, `composer audit` | pass; 0 findings; 0 advisories |
| `flutter analyze`, `dart format` | clean |
| `flutter test` | **815 / 815 passed** |

## Processes
The dev server and AI worker are stopped, and the emulator is shut down. Ollama is left running (an owner service).

## Files changed in the 2026-11-15 session
**Backend:**
- `app/Services/AI/Plans/NutritionPlanResolver.php` (new)
- `app/Services/AI/Parsers/{NutritionPlanParser,Schemas}.php`
- `app/Services/AI/Prompts/PromptManager.php`
- `app/Services/AI/{SpartanAssistant,PlanAdoptionService}.php`
- `app/Services/AI/Providers/OpenAiCompatibleProvider.php`
- `app/Exceptions/AI/AiInvalidOutputException.php`
- `app/Jobs/GenerateAiPlan.php`
- `app/Http/Controllers/Api/V1/Ai/MessageController.php`
- tests:
  - `tests/Feature/{NutritionPlanResolverTest (new),AiAssistantTest,AiAdoptionTest,AiPlanRequestTest,AiHardeningTest}.php`
  - `tests/Concerns/FakesAi.php`
  - `tests/Live/AiNutritionPlanJobLiveTest.php`

**Mobile:**
- `lib/features/spartan_ai/{ai_models,ai_plan_widgets,ai_failure}.dart`
- `lib/localization/ai_strings.dart`
- `lib/features/food_log/food_ai_screen.dart`
- tests: `test/{ai_nutrition_plan_card_test (new),account_features_test,food_log_screens_test}.dart`

**Docs:**
- `docs/architecture/SPARTAN_AI.md`
- `docs/api/openapi.route-inventory.json` (new)
- `docs/release/*` (readiness, register, progress, this checkpoint)

## Remaining (not independently executable)
- **Owner actions** (`OWNER_ACTIONS_REQUIRED.md`):
  - commit and push;
  - keystore;
  - hosting, database, mail and domain;
  - legal approval and publication;
  - retention decisions D-R1–D-R11;
  - Super Admin token (`docs/qa/fixtures/admin-token.txt` still absent) for live coach and admin tests;
  - physical phones;
  - Play account and testers;
  - content imports;
  - AI hardware decision.
- **Needs approval:** G41 read-only `EXPLAIN` and integrity queries on the dev DB.
- **Needs infrastructure:** G29 DAST, G40 load test, G21/G22 drills.
- **Product decisions:** G51–G53. **P3:** G54–G57, G61, G62.
- **Follow-ups (P2):**
  - seed a catalog sample for the live nutrition test (O13);
  - a backend preview endpoint for user-chosen foods (O2);
  - D30 head guard for meal parsing (behaviour change; owner may prefer to keep confirmation-only);
  - TalkBack and landscape passes.
- **DEFERRED — PAYMENT PHASE:** G04, G59, D-R5, D-R6.

## Next action when resuming
1. If `docs/qa/fixtures/admin-token.txt` exists: start the dev server and the emulator (headless: `-no-window -gpu host`), run `docs\qa\fixtures\create-qa-fixtures.ps1`, and test the coach, admin, payment-view and receipt journeys.
2. Otherwise, work through owner actions as they arrive, then the P2 follow-ups above.
