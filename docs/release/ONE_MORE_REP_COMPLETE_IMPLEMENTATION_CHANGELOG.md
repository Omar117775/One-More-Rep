# One More Rep — complete implementation changelog (approved execution of 2026-11-16)

**Type:** read-only audit of work actually performed. No application code was changed while writing this report.

**Execution scope:** the owner-approved plan of 2026-11-16:
- release target Internal Android Testing;
- full Admin and Coach dashboard redesign;
- Ollama kept and optimized.

**Evidence conventions:**
| Label | Meaning |
|---|---|
| **V** | Verified by command output or artifact in this execution |
| **P** | Partially verified |
| **U** | Unverified or evidence missing |

**Attribution method:** a file counts as changed in this execution only if its modification time is later than the Phase 0 baseline marker. That marker was the baseline Flutter test output, written before the first edit (`find -newer <marker>`). Pre-existing owner modifications (875 entries at the start) are not counted.

---

## 1. Executive summary
| Item | Status |
|---|---|
| Overall | All planned engineering phases executed: baseline, core fixes, AI optimization, dashboard redesign, regression and security, release preparation. The signed release build is **blocked by owner prerequisites** |
| Main improvements | **AI:** nutrition plans fixed (failed after 871.9 s → 3/3 successes in 78.6–102.6 s); workout plans −42 % (297.0 s → 171.2 s); model keep-alive 5 → 30 min. **Dashboard:** complete redesign of all Admin, Coach, auth and error pages with an independent design system; 0 page-level overflow in 186 automated checks |
| Defects fixed | **D31** (AI meal total read as an unresolved line's values): V, emulator-verified. **D32** (coach trainee page "cm / kg"): V, automated |
| Internal testing readiness | **Not met:** no production signing key, and no https backend reachable by testers |
| Remaining blockers | Signing key; https backend; real-device testing; live coach and admin testing (no Super Admin token); public-release items (hosting, legal, Play, payment phase) |
| **Final verdict** | **NOT READY** (§11) |

---

## 2. Complete change inventory (files changed in this execution)
**Totals:**
- 108 files have modification times after the baseline marker. 16 of them are build or tool artifacts, not authored (§2.9), which leaves **92 authored or evidence files**.
- In addition, **670 generated snapshot files** (122 HTML and 548 PNG) live under `docs/ui/snapshots/` (§2.8).
- **Deleted or renamed: none.** Git shows the same 10 deletions as at the start.

### 2.1 Flutter mobile (3 files)
| Path | Type | What / why | Related | Verification |
|---|---|---|---|---|
| `mobile/lib/features/food_log/food_ai_screen.dart` | Modified | The server meal total (`totalsPreview`) is shown only when every parsed line is resolved and unedited, under a "Meal total" heading | D31 | V (Auto plus emulator) |
| `mobile/lib/localization/food_log_strings.dart` | Modified | New string `foodAiMealTotal` ("Meal total" / "إجمالي الوجبة") | D31 | V |
| `mobile/test/food_log_screens_test.dart` | Modified | 2 regression tests: total hidden while a line is unresolved; total shown with a heading when all lines are resolved | D31 | V (22/22 file, 817/817 suite) |

### 2.2 Laravel backend — AI integration (6 files)
| Path | Type | What / why | Related | Verification |
|---|---|---|---|---|
| `backend/app/Services/AI/Parsers/Schemas.php` | Modified | Size bounds in the plan JSON schemas (`maxItems`/`maxLength`). Nutrition: 1 every-day template, ≤ 4 meals × 4 items, short strings. Workout: ≤ 7 days × 6 exercises, instructions ≤ 140, notes ≤ 90. New helpers `str()` and `nullableString(max)` | AI F1–F3, F8 | V (tests; live runs) |
| `backend/app/Services/AI/Providers/OpenAiCompatibleProvider.php` | Modified | (1) `ai.call` telemetry: duration, tokens, schema, max_tokens; no text. (2) `prepareSchema()` strips size keywords for non-Ollama providers, at schema level only (security-review note) | AI O1, O5 | V |
| `backend/app/Services/AI/Providers/OllamaProvider.php` | Modified | Keeps the size bounds (grammar-enforced). Adds `keep_alive` to every payload | AI O1, O3 | V (tests; `/api/ps` expiry check) |
| `backend/app/Services/AI/Prompts/PromptManager.php` | Modified | Workout prompt: 1–6 exercises/day, brief text. Nutrition prompt: exactly one every-day template, a list of foods verified present in the catalog, portion guidance. No nutrient numbers are requested from the model | AI O2, O4 | V (prompt suites; 3/3 live) |
| `backend/app/Services/AI/Plans/NutritionPlanResolver.php` | Modified | `ai.plan.resolve` telemetry (counts, failure causes, kcal/day; no food text). Failure-kind tracking (`lastFailure`). The empty-day check moved after telemetry, with the same outcome and reason code | AI O5 | V |
| `backend/config/ai.php` | Modified | `telemetry` flag (`AI_TELEMETRY`, default on). `ollama.keep_alive` default `5m` → `30m` | AI O3, O5 | V |

### 2.3 Laravel backend — configuration template (1 file)
| Path | Type | What / why | Verification |
|---|---|---|---|
| `backend/.env.example` | Modified | `OLLAMA_KEEP_ALIVE=30m` (template only; the real `.env` was never read or changed). If the owner's `.env` sets 5m, that value still applies | V (file content) |

### 2.4 Admin and Coach dashboards (Blade, 52 files)
The redesign was implemented by the `laravel-specialist` subagent and verified by the main session (§4).

**New shared building blocks (6):**

| Path | Type | Purpose |
|---|---|---|
| `backend/resources/views/partials/design-tokens.blade.php` | Created | The **only** block with hex colours. Palette, typography, spacing, radius, shadow and motion tokens |
| `backend/resources/views/partials/ui-shared.blade.php` | Created | Reset, buttons, fields, alerts, badges, loading, focus, reduced motion |
| `backend/resources/views/partials/ui-standalone.blade.php` | Created | Styles for auth and error pages |
| `backend/resources/views/layouts/standalone.blade.php` | Created | Shared layout for auth, error and account pages |
| `backend/resources/views/components/icon.blade.php` | Created | 22 inline SVG icons (hard-coded map) replacing the emoji nav icons |
| `backend/resources/views/layouts/dashboard.blade.php` | Rewritten | New shell: grouped navy sidebar, top bar (user, role, POST logout), nonce'd drawer script, dashboard CSS |

**Component (1):** `backend/resources/views/components/button.blade.php`, modified (primary, secondary and ghost variants, lg size).

**Auth, error and account (6):** `auth/login.blade.php`, `auth/forgot-password.blade.php`, `auth/reset-password.blade.php`, `errors/layout.blade.php`, `account/layout.blade.php`, `account/delete.blade.php`. Restyled onto the standalone layout; fields, names, CSRF, reset token and no-referrer kept (security review V).

**Admin views (32, modified):**
- activation-batches/index, show;
- activation-codes/index;
- activation-requests/index;
- audit/index;
- coach-prices/index;
- dashboard;
- discounts/index;
- exercise-requests/index;
- exercises/form, index;
- food-aliases/index;
- foods/form, index, show;
- knowledge/document, form, index;
- nutrition/index;
- partials/audit-metadata, one-time-code;
- payments/index, show;
- receipts/index, show;
- relationships/index;
- subscription-plans/form, index;
- users/activation, create, index, show.

**Coach views (7, modified):** dashboard, exercises/index, programs/index, subscription/index, trainees/index, trainees/management, trainees/show.

**Nature of the per-view edits (V via rendered HTML):**
- `aria-label` added to placeholder-only controls: rendered `aria-label` count went from **72 to 359** across **53 of 60** snapshot pages;
- one CSP-blocked inline style replaced by a class (`admin/knowledge/document`);
- a wider bulk-revoke reason field (`admin/activation-codes/index`);
- D32 null-safe display (`coach/trainees/show`).

All other styling comes from the shared CSS with the existing class names kept.

**Evidence limit (P):** the specialist also normalised CRLF to LF in some view and test files. No pre-execution copy of the views was kept, so the per-file content diff is evidenced through the rendered before/after HTML rather than a file diff.

**Views not listed** were restyled through the shared layout CSS without file edits, for example the admin create/edit views that reuse a `form` partial. `welcome.blade.php` (stock Laravel) was unchanged.

### 2.5 Database and migrations
**None.** No migration was created or run, and the dev DB was used read-only by the API. PostgreSQL tests ran on the guarded test DB.

### 2.6 Tests (4 files)
| Path | Type | What / why | Verification |
|---|---|---|---|
| `backend/tests/Feature/AiProviderTest.php` | Modified | +4 tests:<br>• Ollama keeps bounds and sends `keep_alive`;<br>• Groq gets bounds stripped and no `keep_alive`;<br>• stripping keeps a property named like a keyword;<br>• `ai.call` telemetry contains no text | V (passing) |
| `backend/tests/Feature/CoachWebManagementTest.php` | Modified | +1 test: D32 dashes for missing stats | V |
| `backend/tests/Feature/DashboardDesignTokenTest.php` | Modified (by the specialist) | Replaced the assertions pinning the **mobile** gold/bronze/red values (superseded by the owner's independent-identity decision) with assertions for the new token names and no `--color-gold`. Kept: hex only in the token block; accessibility foundations; RTL. Added: nav drawer, `aria-current`, CSRF logout form, and auth/error/account pages free of stray hex and inline styles | V (passing). **Deliberate change of assertions**, reviewed; not a weakening of security or accessibility guarantees |
| `backend/tests/Visual/DashboardSnapshotTest.php` | Created | Renders every admin, coach and auth page with synthetic SQLite data and writes HTML when `SNAPSHOT_DIR` is set. Skipped otherwise; not in the phpunit suites; directory mode 0755 | V (1 test, 87 assertions, run twice) |

### 2.7 Documentation, tools and evidence (32 files)
| Path | Type | Purpose |
|---|---|---|
| `docs/release/ONE_MORE_REP_EXECUTION_BASELINE.md` | Created | Phase 0 baseline |
| `docs/release/ONE_MORE_REP_INTERNAL_RELEASE_READINESS_REPORT.md` | Created | Phase 6 report |
| `docs/release/INTERNAL_TESTING_DEVICE_CHECKLIST.md` | Created | Owner real-device checklist |
| `docs/release/UPDATED_DEFECT_REGISTER.md` | Modified | D31 (fixed, verified), D32 (added) |
| `docs/performance/SPARTAN_AI_PERFORMANCE_AUDIT.md`, `SPARTAN_AI_OPTIMIZATION_REPORT.md` | Created | AI audit and optimization |
| `docs/performance/tools/ai_latency_bench.py` | Created | Repeatable AI benchmark |
| `docs/performance/data/ai_latency_{before,after,np-run1..3,np2-run1..3}.json` (8) | Created | Raw benchmark data |
| `docs/ui/BACKEND_DASHBOARD_UI_AUDIT.md` | Created (specialist) | Pre-redesign audit |
| `docs/ui/BACKEND_DASHBOARD_REDESIGN_REPORT.md` | Created (specialist), appended (main session) | Redesign report plus independent verification |
| `docs/ui/tools/screenshots.ps1` | Created (specialist) | Headless Chrome screenshots |
| `docs/ui/tools/overflow_check.py` | Created | Page-overflow probe |
| `docs/ui/compare/{admin-dashboard-1366,admin-users-1366,login-coach-rtl,mobile-390}.png` (4) | Created | Before/after composites |
| `docs/qa/evidence/emulator-2026-11-14/{340,341,342}-*.png` (3) | Created | Emulator smoke evidence (AI chat; D31 both cases) |
| This changelog and `ONE_MORE_REP_EXECUTIVE_SUMMARY.md` | Created | This report |

### 2.8 Generated evidence (not source)
`docs/ui/snapshots/`: **670 files**:
- `before/` (60 HTML) and `after/` (62 HTML);
- `before-png/` and `after-png/` at 1920, 1366, 768 and 390.

These are synthetic data only. **Owner decision:** commit them or add them to `.gitignore`.

### 2.9 Build and tool artifacts touched (not authored; listed for completeness)
- `backend/.phpunit.result.cache`;
- 12 files under `mobile/android/.gradle/`;
- `mobile/android/local.properties` (rewritten by the Flutter tool on build);
- `mobile/ios/Flutter/ephemeral/.swift_pm.lock` and `mobile/macos/Flutter/ephemeral/.swift_pm.lock`.

Also outside the repository tracking scope: the debug APK `mobile/build/app/outputs/flutter-apk/app-debug.apk` (§7).

### 2.10 Android build and release configuration
**No change.** `build.gradle.kts`, the manifest, `pubspec.yaml`, the signing configuration and the release scripts are untouched.

---

## 3. Spartan AI changes
**Test hardware and conditions:**
- Windows laptop, 16 GB RAM, Intel integrated graphics (CPU inference; Ollama reports `size_vram: 0`).
- Ollama 0.40.16; `qwen2.5:3b` Q4_K_M (2.17 GB resident, context 4096); `bge-m3` for embeddings.
- Laravel `php artisan serve` plus one `database-ai` worker; dev DB with the 374-food USDA catalog.
- Requests made through the Laravel API as the synthetic QA trainee (`docs/performance/tools/ai_latency_bench.py`).
- "Before" and "after" latency rows were measured on an otherwise idle CPU (emulator off, no test suites). The success-rate batches ran while another agent was running tests.

**Baseline bottlenecks and root causes** (`SPARTAN_AI_PERFORMANCE_AUDIT.md`):
| # | Finding | Root cause |
|---|---|---|
| F1 | Output length dominates | About 6.0–6.2 tokens/s generation on CPU |
| F2 | Nutrition plans failed | The model wrote to the 2,500-token cap; JSON truncated (`reason: truncated`) |
| F3 | Workout plans slow | 1,773 output tokens: verbose instructions and notes, up to 12 exercises/day allowed |
| F4 | Cold first turn | Model unloaded after the default 5-minute keep-alive; no `keep_alive` sent on `/v1` calls |
| F5 | Two calls per chat turn | The safety classifier plus the answer; **kept by design** |
| F6 | History is not a bottleneck | Prompts of 362–531 tokens |
| F7 | DB and context build negligible | Under 0.5 s per turn |

**Optimizations implemented (O1–O5):**
- O1: grammar-enforced schema bounds;
- O2: prompts aligned with the bounds;
- O3: `keep_alive` 30 min;
- O4: a catalog-backed food list and portion guidance (no model-supplied numbers);
- O5: content-free telemetry.

**Other areas:**
| Area | Status |
|---|---|
| Streaming | **Not implemented, by decision.** The OutputGuard must inspect the complete answer before display; plans are validated JSON; the gain would be small (answers 31–54 tokens) |
| Prompt and context changes | O2 and O4 only. The system prompt structure, quoting and history caps are unchanged |
| Database query changes | None (F7) |
| Flutter UI changes for AI | None for speed. D31 is a nutrition-preview display fix, not an AI-speed change |
| Ollama configuration | `keep_alive` per request (app side). No server configuration changed |
| Model changes | **None.** No downloads |
| Error handling and retry | Unchanged in this execution. The single regeneration on invalid output and the reason codes date from 2026-11-15 |

**Before / after measurements:**
| Metric | Before | After | Source |
|---|---|---|---|
| Time to first token | **Not measured.** No streaming exists, so it is not observable through the API | — | — |
| Simple chat, cold (model unloaded) | 27.6 s | 24.9 s | bench JSON |
| Simple chat, warm | 13.7 s | 15.1 s | bench JSON (within variance; unchanged path) |
| Contextual chat, turns 1–3 | 13.0 / 17.3 / 14.5 s | 14.0 / 17.3 / 13.6 s | bench JSON |
| Food description (2 items) | Not measured (benchmark URL error) | 23.1 s (model call 22.8 s) | bench JSON, `food_parse` log |
| Nutrition plan, end to end | **Failed** after 871.9 s | 182.3 s, failed (`incomplete_below_floor`) after O1–O3. After O4, three runs: **78.6 / 85.7 / 102.6 s, all succeeded** | bench JSON, `np2-run*.json` |
| Nutrition plan, generation call | 407.3 s and 422.1 s (2,500 tokens each) | 60.4–94.0 s (372–537 tokens) | `ai.call` log |
| Workout plan, end to end | 297.0 s | **171.2 s** | bench JSON |
| Workout plan, generation call | 288.0 s (1,773 tokens) | 163.1 s (1,069 tokens) | `ai.call` log |
| Model keep-alive | 5 min default | `expires_at` = last call + 30 min | `/api/ps` |
| CPU | Generation saturates the CPU; concurrent load slows it (an emulator chat turn took 19.4 + 21.6 s versus about 6–9 s per call when quiet) | — | `ai.call` log |
| RAM | `qwen2.5:3b` 2.17 GB resident; Ollama service about 25 MB | — | `/api/ps`, Get-Process |

**AI correctness evidence:**
- Every stored nutrition-plan item has a catalog `food_id` and `nutrition_source=food_database`.
- Unmatched foods are listed, never guessed: the resolver telemetry shows 0 unmatched foods in the final batch.
- Explicit adoption is still required.

---

## 4. Backend dashboard redesign
**Design system** (`partials/design-tokens.blade.php`, the single hex block):
- light content surfaces;
- deep navy sidebar;
- indigo primary colour;
- slate neutrals;
- semantic success, warning, danger and info colours;
- typography Inter plus Noto Sans Arabic (Google Fonts, already allowed by the CSP) with a system fallback;
- spacing, radius, shadow and motion tokens, respecting `prefers-reduced-motion`.

The redesign is **independent of the mobile dark-gold theme**: `--color-gold` is absent after the redesign (V).

**Components:**
- buttons (variants and sizes); fields and inline errors;
- tables with responsive horizontal scroll and an edge affordance;
- cards and stat tiles;
- page header; filter bar; pagination;
- badges; alerts; empty, error and loading states;
- grouped sidebar with SVG icons and `aria-current`;
- mobile drawer (nonce'd JS, Escape to close);
- top bar with role and a POST logout.

**Pages:**
| Group | Status |
|---|---|
| All 36 admin and 12 coach views | Redesigned (via the shell, shared CSS and per-view accessibility edits) |
| Login, forgot-password, reset-password | Redesigned |
| Error and account pages | Redesigned |
| Partially redesigned | None |
| Not redesigned | `welcome.blade.php` (not a dashboard page) |

**Not added, because the features don't exist:** Reports and Settings pages; charts (no time-series data is provided).

**Navigation:** emoji icons replaced with SVG icons; grouped sections (Overview, People, Training, Nutrition, Billing, Activation for admin; Coaching and Account for coach); RTL-mirrored drawer on small screens.

**Tables and forms:**
- consistent density, badges and numeric alignment;
- long names and emails wrap;
- 147 placeholder-only controls received `aria-label` (specialist count; HTML evidence in §2.4).

**Results by width:**
| Width | Result | Method |
|---|---|---|
| 1920 | 0 page-level overflow (62 pages) | Headless Chrome probe (V) |
| 1366 | 0 page-level overflow; wide tables scroll inside their card | Probe plus visual (V) |
| 768 | 0 page-level overflow (the **old** dashboard overflowed on 1 page: a long trainee name) | Probe (V) |
| 390 | Drawer, stacked cards, full-width forms; tables scroll in their card | Visual from PNGs (P: headless Chrome will not size below about 500 px, so the PNGs use a 390 px iframe) |
| RTL | Sidebar, alignment and tables mirrored | Visual (V). Labels remain English (P; pre-existing limitation) |

**Screenshots:**
- `docs/ui/snapshots/before-png/` and `after-png/` (all pages, four widths);
- composites in `docs/ui/compare/`.

**Functionality and authorization preserved (V):**
- no routes, controllers, policies or migrations changed (specialist report; consistent with the file inventory in §2, where no controller or route file appears);
- 72/72 POST forms carry `@csrf`; auth fields, reset token and no-referrer kept; logout is POST;
- confirmations kept (`data-confirm`, `<details>`);
- the full backend suite, including authorization, isolation and CoachWeb tests, passes;
- security review PASS WITH NOTES (Low).

**Not tested:** a live browser session with real admin or coach accounts. No Super Admin token exists, and no accounts were created.

---

## 5. Defect register (this execution)
| ID | Description | Severity | Root cause | Fix | Files | Regression test | Result | Status |
|---|---|---|---|---|---|---|---|---|
| **D31** | In AI meal parsing, the meal-total chips appeared under the last (unresolved) line, reading as its values | Low (UX, nutrition clarity) | `totalsPreview` (the total of resolved lines only) was rendered unlabelled after the line list, even while lines were unresolved | Shown only when every line is resolved and unedited, under a "Meal total" heading | `food_ai_screen.dart`, `food_log_strings.dart` | `food_log_screens_test.dart` (2 D31 tests) | 22/22 file; 817/817 suite. **Emulator:** total shown for a fully resolved meal (evidence 341), hidden with an unresolved yogurt (342) | **FIXED AND VERIFIED** |
| **D32** | Coach trainee profile showed a bare "cm / kg" when height and weight are missing (pre-existing; found in the redesign screenshots) | Low | The Blade view printed null values | "— cm / — kg" | `coach/trainees/show.blade.php` | `CoachWebManagementTest::test_trainee_page_shows_dashes_for_missing_physical_stats` | Pass | **FIXED AND VERIFIED (Auto)** |
| SR-n1 | `prepareSchema` could strip a *property* named like a size keyword | Low (security review) | Recursion did not distinguish schema keywords from property names | Strip only at schema level | `OpenAiCompatibleProvider.php`, `OllamaProvider.php` | `AiProviderTest::test_stripping_keeps_a_property_…` | Pass | **FIXED AND VERIFIED** |
| SR-n2 | Snapshot directory created with mode 0777 | Low (review) | — | Mode 0755 | `tests/Visual/DashboardSnapshotTest.php` | n/a (harness only) | — | **FIXED** |

**Unresolved (carried over, not addressed in this execution):**
| Item | Status |
|---|---|
| D30 (matcher "olive oil" → anchovies in meal parsing) | Partially fixed (plans guarded; the user confirms in meal parsing) |
| D22 / D24 | Fixed; device re-check pending |
| O12 | One-off flaky design-token test; not reproduced in any 2026-11-16 run |
| O13 | The live nutrition test has no catalog |
| O14 | Plans under-shoot large energy requests (1,560–1,889 kcal for "about 2,400") |

**D31 is no longer open.**

---

## 6. Testing and quality assurance (all executed 2026-11-16 on this laptop)
| # | Type | Command | Total | Passed | Failed | Skipped | Notes |
|---|---|---|---|---|---|---|---|
| 1 | Auto: backend (SQLite in-memory) | `php artisan test --compact` | 1823 | 1823 | 0 | none reported | 16,982 assertions; final tree. Baseline 1816 |
| 2 | Auto: PostgreSQL integration (guarded test DB) | `vendor/bin/phpunit -c phpunit.integration.xml` | 224 | 224 | 0 | none reported | 1,486 assertions. Ran after the redesign; the later security-note fixes did not touch DB code |
| 3 | Auto: Flutter | `flutter test` | 817 | 817 | 0 | 0 | Baseline 815, +2 D31 tests |
| 4 | Static analysis (PHP) | `vendor/bin/phpstan analyse --no-progress --memory-limit=1G` | — | pass | 0 findings | — | Level 0, no baseline |
| 5 | Static analysis (Dart) | `flutter analyze` | — | No issues | — | — | — |
| 6 | Formatting | `vendor/bin/pint --test`; `dart format --output=none --set-exit-if-changed lib test` | — | pass; 0 changed (283 files) | — | — | — |
| 7 | Dependency audit | `composer audit` | — | No advisories | — | — | Dart has no equivalent audit tool |
| 8 | Visual harness | `SNAPSHOT_DIR=… vendor/bin/phpunit tests/Visual/DashboardSnapshotTest.php` | 1 | 1 | 0 | — | 87 assertions (specialist run, before and after) |
| 9 | Responsive (automated) | `python -I docs/ui/tools/overflow_check.py docs/ui/snapshots/after 1920 1366 768` | 186 checks | 186 | 0 | — | Before: 1 overflow at 768 |
| 10 | Responsive (manual) | Visual PNG review at four widths plus a drawer JS probe | — | — | — | — | 390 px via an iframe (headless limit) |
| 11 | Security (manual review) | `security-reviewer` agent | — | PASS WITH NOTES | 0 Critical / High / Medium | — | Low notes fixed or left to the owner |
| 12 | AI correctness (automated) | AI suites within #1 (`--filter "Ai|NutritionPlan|…"`: 677 at one point; 89 and 100 in targeted runs) | — | all pass | 0 | — | Includes the new telemetry and stripping tests |
| 13 | AI live (manual and benchmark) | `python -I docs/performance/tools/ai_latency_bench.py …` | 14 scenario runs | — | — | — | Data in `docs/performance/data/`. Nutrition success 3/3 after O4 |
| 14 | Emulator smoke (manual, debug build) | adb UI driver on AVD `OneMoreRep` (API 35) | 4 checks | 4 | 0 | — | Session restore; real AI chat answer; D31 resolved and unresolved |
| 15 | Real device | — | 0 | — | — | — | **Never executed** (no phone, no signed build) |
| 16 | Live coach / admin browser test | — | 0 | — | — | — | **Not executed** (no Super Admin token; no accounts created) |

---

## 7. Android internal release
| Item | Value |
|---|---|
| Application ID | `com.onemorerep.mobile` |
| Version name / code | 1.0.0 / 1 |
| Release build | **Not generated.** `flutter build apk --release --dart-define=API_BASE_URL=https://api.example.invalid/api/v1` failed at the fail-fast guard: "Release signing is not configured: android/key.properties is missing". The `.invalid` URL only passed the https check; no artifact was produced |
| Signing status | **No production key.** `D:\SecureKeys\OneMoreRep` is empty and `key.properties` does not exist. No key was generated or substituted |
| Debug build (not a release) | `flutter build apk --debug` → `mobile/build/app/outputs/flutter-apk/app-debug.apk`, **232,870,643 bytes**, SHA-256 `e9bb54f50e6881b0cbed3fbd40cd2f2e3149873a3ba56b54dceb88ea201a634a`, built 2026-11-16 |
| Installation / launch | Debug APK installed on the emulator (`adb install -r`: Success) and launched; session restored |
| Real-device verification | **None** |
| `mobile/build/app/outputs/bundle/release/` | Empty directory dated 2026-11-10; no AAB exists |

---

## 8. Security and business rules
| Rule | Status this execution | Evidence |
|---|---|---|
| Authentication | Unchanged logic; auth views restyled with fields and CSRF preserved | Security review; auth tests pass |
| Authorization; Super Admin restrictions; coach permissions | Unchanged (no route, policy or middleware edits) | Full suite incl. J13 matrix, CoachWebIsolation |
| User data isolation | Unchanged | Isolation suites pass |
| Activation codes and discount vouchers (separate) | Unchanged | Suites pass |
| Expired subscription behaviour | Unchanged | Suites pass |
| AI nutrition calculation rule (database values only) | **Strengthened in practice** (catalog food list); rule unchanged. No model-supplied numbers | Resolver tests; live telemetry |
| Coach-managed plan priority; no silent overwrite | Unchanged | Suites pass |
| Preview and confirm before saving AI entries | Unchanged | Suites; emulator |
| Account deletion | Unchanged | Suites pass |
| Sensitive data | New telemetry is content-free (tested); no secrets in Flutter assets; `.env` never read | Telemetry test; asset scan; review |

**Rules changed or weakened:** none.

**Remains unverified live:** coach and admin flows in a browser, and everything on a real device.

---

## 9. Git and repository preservation
| Item | Value |
|---|---|
| Branch | `main` (unchanged) |
| HEAD | `7360a85` (unchanged) |
| Initial status (recorded) | 875 entries: 330 M, 81 A, 454 ??, 10 D |
| Current status | 901 entries: 347 M, 81 A, 463 ??, 10 D. The increase is this execution's files (untracked directories count as one entry each) |
| Files changed this execution | 108 by modification time (92 authored or evidence, 16 artifacts), plus 670 generated snapshot files |
| Commits / pushes | **None** (22 local commits not on origin, the same as at the start) |
| Discarded, reset, stashed or cleaned | **None.** The 10 deletions predate the execution |
| Overwritten | Edited in place only, as listed in §2. Line endings normalised in some views by the specialist (no content change) |

---

## 10. Remaining work
| Item | Priority | Reason | Dependencies | Effort (estimate) |
|---|---|---|---|---|
| **A. Before internal testing** | | | | |
| Create the upload keystore and back it up | P0 | Signed APK required | Owner password | 15 min (owner) |
| Provide an https backend reachable by testers | P0 | Release builds refuse http | Host or TLS tunnel (owner account) | 1–4 h |
| Build and verify the signed APK (`build-release.ps1`) | P0 | Gate for INTERNAL TESTING READY | The two items above | 30 min |
| Live coach and admin browser pass | P1 | Never executed | Super Admin token or approved test accounts | 2–4 h |
| Install on 2 phones and run the checklist | P0 | 0 real-device evidence | Signed APK, phones | 4–8 h |
| **B. After internal testing** | | | | |
| Fix tester-reported defects | P1 | — | Feedback | Unknown |
| Device re-check of D22 / D24 | P2 | Pending | Phones | < 1 h |
| AI capacity check with several testers | P1 | Single CPU queue | Testers | 2 h |
| **C. Before public release** | | | | |
| Production hosting, DB, mail, monitoring, backups | P0 | None exist | Owner accounts and money | 30–50 h |
| Publish Privacy, Terms and the deletion page; retention decisions D-R1–D-R11 | P0 | Play and legal | Owner and legal | — |
| Play Console declarations; 12 testers × 14 days | P0 | Policy | Owner account | 2+ weeks calendar |
| Payment model and Play billing | P0 | Deferred phase | Owner decision | 24–120 h |
| AI hosting decision (GPU or CPU) | P1 | About 6 tok/s, single queue | Owner budget | — |
| Content imports (exercise guidance, FNDDS, Arabic food names) | P1 | Catalog gaps | Owner approval | — |
| **D. Owner decisions and actions** | | | | |
| Commit and push (901 entries) | P0 | Loss risk | Owner review | — |
| Commit or ignore `docs/ui/snapshots/` | P3 | Synthetic evidence | — | — |
| **E. Deferred improvements** | | | | |
| Arabic labels for the dashboards | P2 | Layout mirrors but labels stay English | — | 8–16 h |
| Charts with real time series | P3 | No series data exists | Backend endpoints | — |
| Stacked-card tables at 390 px | P3 | Tables currently scroll | — | 4–8 h |
| D30 head guard for meal parsing | P3 | Confirmation already protects | — | 2 h |
| O14 energy targeting | P2 | Plans under-shoot | — | 4–8 h |

---

## 11. Final assessment: **NOT READY**
The plan defines INTERNAL TESTING READY as a **signed, installable release build verified with all critical prerequisites satisfied**.

**Unmet:**
1. no production signing key, so the release build fails by design;
2. no https backend, so a release build could not reach the API anyway;
3. no real-device verification.

**What is verified:**
- all automated suites pass (backend 1823, PostgreSQL 224, Flutter 817, plus static analysis, formatting and audit);
- the AI improvements are measured;
- the dashboard redesign is complete, with 0 page-level overflow and a security review PASS;
- D31 is verified on the emulator.

**Limitations of this evidence:**
- emulator and debug build only;
- coach and admin dashboards not exercised with real accounts;
- AI measured on a single CPU laptop.
