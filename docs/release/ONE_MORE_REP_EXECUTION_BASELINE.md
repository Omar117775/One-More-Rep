# One More Rep — execution baseline (Phase 0)

**Date:** 2026-11-16, recorded before any change in this execution.

**Approved decisions** (owner, authoritative for this execution):
1. Release target: **Internal Android Testing**.
2. Full redesign of all Admin and Coach dashboard pages.
3. Keep **Ollama**; optimize, never replace.

## 1. Repository safety
| Item | Value |
|---|---|
| Branch / HEAD | `main` / `7360a85` |
| Working-tree entries | **875** (recounted): 330 modified, 81 staged-added, 454 untracked, 10 deleted |
| Local commits not on `origin/main` | 22 |
| Rules in force | No commit, push, reset, clean, stash or branch switch; `.env*` never read; no destructive DB work; no new models, paid services, deployment, signing-key generation or account creation without approval |

## 2. Test baseline (executed 2026-11-16, before changes)
| Suite | Result |
|---|---|
| Backend `php artisan test --compact` | **1816 / 1816 passed**, 16,936 assertions |
| PostgreSQL `phpunit -c phpunit.integration.xml` | **224 / 224 passed**, 1,486 assertions |
| Pint | pass |
| PHPStan level 0 | pass, 0 findings |
| `composer audit` | no advisories |
| `flutter analyze` | no issues |
| `dart format --set-exit-if-changed` | 0 changed |
| `flutter test` | **815 / 815 passed** |

## 3. Open defects at baseline (from `UPDATED_DEFECT_REGISTER.md`)
| ID | Status at baseline |
|---|---|
| **D31** (Low, AI meal-parse meal total read as the unresolved line's values) | **Present.** Confirmed in code: `food_ai_screen.dart` showed `totalsPreview` unlabelled while lines were unresolved |
| D30 (Low, matcher "olive oil" → anchovies, meal parse) | Partially fixed (plans guarded; meal parse relies on user confirmation) |
| D22 / D24 | Fixed; device re-check pending |
| O12 | Intermittent `DashboardDesignTokenTest` failure seen once; not reproduced |
| O13 | The live nutrition test has no catalog |
| O14 | The model under-shoots energy |

No P0 or P1 defect was open.

## 4. AI baseline (summary; full data in `docs/performance/SPARTAN_AI_PERFORMANCE_AUDIT.md`)
| Scenario | Wall time |
|---|---|
| Chat, cold | 27.6 s |
| Chat, warm | 13.7 s |
| Contextual chat | 13–17 s |
| Workout plan | 297 s |
| Nutrition plan | **failed after 871.9 s** (truncated at 2,500 tokens, twice) |

## 5. Dashboard baseline
- One Blade layout (`resources/views/layouts/dashboard.blade.php`, 757 lines, inline CSS in nonce'd style blocks), 10 components, 36 admin views, 12 coach views, 3 auth views, 6 error views.
- The design tokens deliberately mirrored the mobile app's dark-gold theme. `DashboardDesignTokenTest` pins those values; that is superseded by the approved redesign decision.
- Before-redesign screenshots and the defect audit: `docs/ui/BACKEND_DASHBOARD_UI_AUDIT.md`.

## 6. Android build configuration (inspected; no secret files read)
| Item | Value |
|---|---|
| Application ID | `com.onemorerep.mobile` |
| Version | `1.0.0+1` (versionName 1.0.0, versionCode 1) |
| SDK levels | minSdk 24, targetSdk / compileSdk 36 (Flutter 3.47.8 defaults) |
| Release signing | `build.gradle.kts` reads `android/key.properties` and **fails fast if it is missing**. **`key.properties` does not exist; `D:\SecureKeys\OneMoreRep` is empty.** No owner-approved production key exists, so a signed release build is **blocked** (not generated, per instructions) |
| API base URL | Compile-time `API_BASE_URL`; release builds **require https**. **No https backend exists** (no hosting) |
| Permissions | INTERNET only; `allowBackup=false` |
| Release scripts | `mobile/scripts/release/build-release.ps1`, `verify-release.ps1` (throwaway-key end-to-end test passed on 2026-11-05) |

## 7. Access prerequisites
| Item | State | Effect |
|---|---|---|
| Super Admin token (`docs/qa/fixtures/admin-token.txt`) | **absent** | Live coach and admin workflow tests remain blocked; no accounts are created without approval |
| Physical Android phone | none connected | Real-device testing blocked |
| Ollama models | `qwen2.5:3b`, `bge-m3` present; no downloads | — |
