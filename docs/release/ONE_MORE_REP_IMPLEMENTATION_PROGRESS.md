# One More Rep: implementation progress (stabilization phase)

**Started:** 2026-11-14. Paused, then resumed the same day; see [`ONE_MORE_REP_PAUSE_CHECKPOINT.md`](ONE_MORE_REP_PAUSE_CHECKPOINT.md).
**Branch:** `main` at `7360a85`. Nothing committed, pushed, stashed, reset or cleaned.
**Payment and Google Play billing:** DEFERRED to the final payment phase; untouched.

## Owner approvals received (2026-11-14, in session)
1. Run `php artisan migrate` (additive only) on the local **dev** DB. Done for `2026_11_20_100001_create_ai_plan_requests_table`; the account-deletion migration follows once written.
2. Register one or two disposable synthetic trainee accounts (`@example.test`) on the dev backend for the deletion and reset tests. They are to be removed through the deletion flow itself.
3. The owner will create a Super Admin token with `docs\qa\fixtures\admin-token.ps1` for the coach and admin fixtures.

## Baseline (2026-11-14, before any change)
| Suite | Result |
|---|---|
| Backend | 1753 / 1753 passed (16,514 assertions) |
| PostgreSQL integration | 220 / 220 passed |
| Pint | pass |
| Flutter analyze | 0 issues |
| Flutter test | 783 / 783 passed |

## Batch log
| # | Batch | Gap IDs | Result | Tests (exact) |
|---|---|---|---|---|
| 1 | Legal drafts, CI workflow, production env template, retention decisions | G05 (draft), G28 (draft), G38 | Done. Drafts are clearly marked DRAFT / NOT PUBLISHED. The env template moved to `docs/operations/env.production.template` so the `.env.*` secret-ignore rule stays intact | n/a (docs and config; CI runs only after a push) |
| 2 | Backend dependency security patches | G12 / S2 | **FIXED AND VERIFIED.** Patch and minor updates within the existing constraints: `laravel/framework` 13.39.0 → 13.42.0; `symfony/http-foundation`, `http-kernel` and `routing` 8.1.9 → 8.1.11; `symfony/mime` 8.1.7 → 8.1.10; `symfony/mailer` 8.1.7 → 8.1.10; plus transitive packages (guzzle 8.3.1 → 8.5.0 and others). Pre-update lock kept in the session scratchpad | `composer audit`: **No security vulnerability advisories found**. Backend **1753 / 1753**; PostgreSQL **220 / 220**; Pint pass |
| 3 | Flutter: account-deletion UI, Privacy/Terms in Settings, meal-preview calories, device timezone at registration | G02 (client), G06, G49 / O2, G50 / O4 | Done by `flutter-specialist`. New deps `url_launcher` 6.3.3 and `flutter_timezone` 5.1.1. Device check pending | Agent-reported: analyze 0 issues; **802 / 802**. Re-verified in the final run (below) |
| 4 | Dev DB migration `ai_plan_requests` (owner-approved) | G25 | Done: `migrate:status --pending` showed only this migration, which was applied (157 ms); no pending migrations remain | — |
| 5 | Operations docs: worker and cron list, monitoring preparation | G18, G20 (prep) | Done in `docs/operations/PRODUCTION_READINESS.md` | n/a |
| 6 | Backend account deletion:<br>• `AccountDeletionService`;<br>• `POST /api/v1/auth/account/delete`;<br>• public `/account/delete`;<br>• super-admin API and web delete.<br>Also `ai:warm-model`, the failed-turn AI budget, web-route tests, live nutrition test file | G02, G03, G34, G24 / L6, G45 / L5, G43, G33 | Done (`laravel-specialist`). Dev-DB migration `2026_11_21_100001` applied (owner-approved) | Backend 1783 → 1793 after the hardening fixes; PostgreSQL 224 / 224 |
| 7 | Security review of deletion, 2 rounds (`security-reviewer`) | SR-1–SR-10 | Round 1: PASS WITH ISSUES (3 Medium, 4 Low), all fixed. Round 2: PASS WITH NOTES; both Low notes fixed by Claude | Backend 1793 / 1793 |
| 8 | Emulator tests with the real Ollama model (evidence `docs/qa/evidence/emulator-2026-11-14/300–317`) | G25, G31, G02, D23 | AI workout plan from the app, EN and AR chat, meal parse, password-reset completion (app → mail → web → app), deletion of 2 disposable accounts, Legal section EN and AR | See `UPDATED_DEFECT_REGISTER.md` and the checkpoint |
| 9 | New defects D22–D27 found and fixed (D23 deletion from activation, D24 deleted notice, D25 missing import (500 instead of 403), D26 duplicate Sanctum prefix, D27 `env()` outside config) | — | Done | Flutter 808 / 808; backend 1797 / 1797 |
| 10 | PHPStan/Larastan (G39), docs (`DEPLOYMENT.md`, `PRODUCTION_READINESS.md`), `OWNER_ACTIONS_REQUIRED.md`, `UPDATED_DEFECT_REGISTER.md` | G39, G18, G20 | Level 0 enforced, 0 findings, no baseline | PHPStan pass; PostgreSQL 224 / 224 |
| 11 | Live nutrition-plan test (2026-11-14) | G33 | **The job FAILED** with `ai_invalid_output` (174 s, qwen2.5:3b). The test checks integrity only → defect **D28** | — |
| 12 | (2026-11-15) **D29:** AI nutrition plans stored model-invented kcal and macros. Rework so values are computed by the backend from the food catalog: the model returns foods and amounts only; unmatched foods are listed, never invented; legacy plans refuse adoption with `ai_plan_outdated` | D29, D28 | **Done.** Backend (`laravel-specialist`): `NutritionPlanResolver`, a draft-only schema, adoption with `ai_plan_outdated`. Claude then added reason codes, a raw-weight prompt, the guarded closest match (D30 head guard, class heads, plain-food preference) and one regeneration on invalid output. Flutter: source label, unmatched list, legacy flag, `planOutdated` | Live API succeeded (92 s); Emu succeeded on the regeneration; backend 1815 / 1815; PostgreSQL 224 / 224; Flutter 815 / 815 |
| 13 | (2026-11-15) Small screens and large text: Delete account and Settings at 320 dp × 1.3, EN and AR, scrolled | G47 (partial), G48 (partial) | Done; no overflow | 4 / 4 |
| 14 | (2026-11-15) OpenAPI route inventory `docs/api/openapi.route-inventory.json` (167 paths, 215 operations; no schemas) | G42 (partial) | Done | — |
| 15 | (2026-11-15) O11: checkmark on the selected food candidate | O11 | Done | `food_log_screens_test.dart` 20 / 20 |

(This log is updated after each batch.)

| 16 | (2026-11-15) G44: deprecation headers on the synchronous plan path | G44 | Done | `AiAssistantTest` 33 / 33 |

## Final state (2026-11-15)
All suites are green on the final tree:

| Suite | Result |
|---|---|
| Backend | 1816 / 1816 (after G44) |
| PostgreSQL integration | 224 / 224 |
| Flutter | 815 / 815 |
| Pint, PHPStan level 0, `composer audit`, `flutter analyze`, `dart format` | clean |

See `ONE_MORE_REP_FINAL_TECHNICAL_READINESS.md`.
