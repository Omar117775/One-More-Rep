# Screen coverage matrix (Flutter, 46 screen files)

**Inventory:** `mobile/lib/features/**/*_screen.dart`.

**Updated 2026-11-12:** seven NOT TESTED screens and program_detail were run on the emulator (39 PASS, 3 PARTIAL, 4 BLOCKED, 0 NOT TESTED). No physical phone has been tested.

**Device:** emulator `OneMoreRep` (Android 15, 1080×2400), debug build 1.0.0 (1), QA trainee user 8 (activated; Workout and Nutrition entitlements).

**Status legend:**

| Status | Meaning |
|---|---|
| PASS | Exercised on the emulator with real backend data, and correct |
| PARTIAL | Exercised, but part of its function was not reachable or not verified |
| BLOCKED | Needs a role, credential or data this cycle did not have |
| NOT TESTED | Not exercised on the device |

The widget-test column refers to the Flutter suite (743/743 passing). Screenshot numbers refer to `docs/qa/evidence/emulator-2026-11-11/NN-*.png`.

| # | Screen | Device result | Evidence / notes |
|---|---|---|---|
| 1 | splash | PASS | `01`; cold start 8.8–11.6 s (debug JIT build on the emulator, not representative of release) |
| 2 | onboarding | PASS | `02`, `91`, `92`; D1 fixed and re-verified |
| 3 | sign_in | PASS | `13`, `19`, `20`; invalid-credential path covered by widget tests only |
| 4 | register | PASS | `14`–`18`; consent unticked by default; D2 and D5 fixed |
| 5 | forgot_password | PASS | 2026-11-12: `152`–`154`. Found and fixed **D21** (the screen closed when the keyboard opened); reset request returns the neutral "if the account exists" message; the password was not changed |
| 6 | activation | PASS | `20`–`27`; request with plan (D4), real code redemption, reuse refused (API) |
| 7 | plans | PASS | `21`, `22`, `24` |
| 8 | home | PASS | `28`, `40`, `71`, `80`, `108`; values match the API |
| 9 | train (Workout tab) | PASS | `30`, `81` |
| 10 | programs | PASS | Workout tab list, `34` |
| 11 | program_builder | PASS | `31`–`35`; program "Spartan Push Day" created via the API |
| 12 | exercise_picker | PASS | `32`, `33` |
| 13 | program_detail | PASS | 2026-11-12: `136`, `137`: day renamed and saved, change persisted, then reverted |
| 14 | my_exercises | PASS | 2026-11-12: `133`–`141`: empty state, create, edit, delete. Found and fixed **D20** (free-text equipment rejected by the API) |
| 15 | assignment_detail | BLOCKED | Needs a coach relationship (none for user 8); coach fixtures need a Super Admin token (owner) |
| 16 | session_log | PASS | `36`–`39`; 3×40 kg×10 saved, volume 1,200 kg, rest timer; D8 and D9 found here |
| 17 | session_history | PASS | Workout tab history; old session 6 shows a pre-D9 timestamp |
| 18 | library | PASS | `33`, `97` |
| 19 | exercise_detail | PARTIAL | `98`, `99`; detailed guidance pending the content import (owner approval) |
| 20 | exercise_performance | PASS | 2026-11-12: `143`: max weight 40 kg, volume 1,200 kg, e1RM 53.3 kg match the logged sets |
| 21 | performance_summary | PASS | 2026-11-12: `142`: 2 sessions, 6 sets, 60 reps, 2,400 kg; records match the API |
| 22 | progress | PASS | `45`, `48`; 82.5 kg and 18 % saved and returned by the API |
| 23 | progress_form | PASS | `46`, `47` |
| 24 | cardio | PASS | `41`, `44` |
| 25 | cardio_form | PASS | `42`, `43`; `performed_at` stored at the correct UTC instant after D9 |
| 26 | personal_records | PASS | `95`; estimated 1RM 53.33 kg labelled as an estimate |
| 27 | achievements | PASS | `93`; 2/7 earned, consistent with the data |
| 28 | schedule | PASS | `100`–`103`; 28 entries generated (4 scheduled, 24 rest); D17 |
| 29 | nutrition | PASS | `49`; empty "from my coaches" state |
| 30 | nutrition_builder | PASS | 2026-11-12: `144`–`146`: plan with one meal created |
| 31 | nutrition_detail | PASS | 2026-11-12: `147`–`149`: totals 300 kcal, macro split 13/72/15 % correct; deleted afterwards (test data removed) |
| 32 | food_log | PASS | `50`, `54`, `64`; totals 480 kcal = 332 + 148 |
| 33 | food_search | PASS | `51`–`53`; Arabic typing is BLOCKED on adb, so Arabic search was verified via the same API instead |
| 34 | food_ai | PASS | `55`–`64`; real Ollama parse, clarifying question, preview, explicit confirm (`source: ai_parsed`) |
| 35 | spartan_ai | PASS | `66`–`70`, `105`, `107`; real English and Arabic answers. 2026-11-12: plan generation moved to an async queue job; a live run produced a valid 3-day plan in 246 s (`AI_PLAN_ASYNC_PROPOSAL.md`). The new drafting/preview flow is widget-tested (18 tests) but **not yet run on the device** (dev-DB migration and worker pending, owner) |
| 36 | profile | PASS | `72`–`77`; edit saved; API confirms timezone, height and weight |
| 37 | profile_edit | PASS | `75`, `76` |
| 38 | settings | PASS | `72`, `79`; language switch EN ↔ AR |
| 39 | subscriptions | PASS | `78`; ACTIVE, 365 days, Workout and Nutrition, matching the API |
| 40 | payments | PARTIAL | 2026-11-12: `150`: history and empty state; invalid activation code rejected with the right message (`151`). Submitting a payment needs the fixture kit (owner Super Admin token); no real payments |
| 41 | receipts | BLOCKED | 0 receipts; discount-invoice display needs an approved payment (admin). Backend tests cover the receipt lines |
| 42 | notifications | PASS (after fix) | `94` showed fabricated data (D16); `104` shows the honest empty state |
| 43 | connection_lost | PASS | `84`, `85`; airplane mode, then recovered automatically in 7 s without logout |
| 44 | coach | PARTIAL | `101`; trainee view "No coach assigned" (Super Admin-only assignment rule) |
| 45 | coach_workspace | BLOCKED | Needs a coach account; Super Admin authorization was revoked and not requested again for this |
| 46 | coach_service_plans | BLOCKED | Same as above |

**Totals:**

| Status | Screens |
|---|---|
| PASS | 39 (notifications only after its fix) |
| PARTIAL | 3 |
| NOT TESTED | 0 |
| BLOCKED | 4 |
| **All** | **46** |

**Arabic RTL** was checked on settings, home, workout, nutrition, Spartan AI, the offline screen and the AI answer (screenshots `79`–`85`, `106`–`108`; recordings `omr-16`, `omr-21`, `mk-07`).
