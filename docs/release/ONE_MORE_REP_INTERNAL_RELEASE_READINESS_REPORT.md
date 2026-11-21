# One More Rep — internal release readiness report

**Date:** 2026-11-16.

**Scope:** the owner-approved execution plan (Phases 0–6).
- Release target: Internal Android Testing.
- Full dashboard redesign.
- Ollama kept.

## Final verdict: **NOT READY**
The engineering work for internal testing is done and verified: core fixes, AI optimization, dashboard redesign and full regression. However, the plan's own gate for INTERNAL TESTING READY is "a signed, installable release build has been verified and all critical internal testing prerequisites are satisfied". That is **not met**, for two owner-only reasons:
1. **No production signing key.** `D:\SecureKeys\OneMoreRep` is empty and `android/key.properties` does not exist. The release build stops at the fail-fast guard; no key was generated or substituted, per instructions.
2. **No https backend reachable by testers' phones.** Release builds refuse http by design, and no host or tunnel exists.

Once both exist, the remaining internal-testing steps are mechanical:
1. run `build-release.ps1`;
2. run `verify-release.ps1`;
3. install the APK;
4. work through `docs/release/INTERNAL_TESTING_DEVICE_CHECKLIST.md`.

## 1. Executive summary
| Area | Status | Evidence |
|---|---|---|
| Repository preserved | **Verified.** 875 entries at start; nothing committed, pushed, reset, stashed or cleaned | §2 |
| Core functionality | **Verified (Auto) / partially verified (Emu).** D31 and D32 fixed; no P0/P1 defects open | §3 |
| Spartan AI | **Optimized and verified:**<br>• nutrition plans went from failing (872 s) to 3/3 successes (79–103 s);<br>• workout plans 297 s → 171 s;<br>• keep_alive 30 min | §4 |
| Dashboard redesign | **Completed and verified (Auto plus visual):**<br>• 62 pages, independent SaaS identity;<br>• 0 page overflow across 186 checks;<br>• security review PASS | §5 |
| Regression | **All suites green** | §6–8 |
| Signed internal APK | **Blocked by owner action** | §11 |
| Real-device testing | **Blocked by owner action** (no phone, no signed build) | §12 |

## 2. Repository baseline and preserved changes
- **Start:** branch `main` at `7360a85`, **875** working-tree entries (330 modified, 81 staged-added, 454 untracked, 10 deleted), and 22 local commits not on origin. Recorded in `ONE_MORE_REP_EXECUTION_BASELINE.md`.
- **End:** the count is in §6. The increase is the new files of this execution: docs, tests, partials and snapshots.
- No owner change was reverted.
- The dashboard specialist normalised CRLF to LF in 15 view and test files to match `.gitattributes`. This is not a content change and shows no diff.

## 3. Core functionality status
| Workflow | Automated (2026-11-16) | Emulator | Real device |
|---|---|---|---|
| Auth: register, login, logout, token persistence and expiry, password reset, account deletion | ✔ (backend and Flutter suites) | ✔ session restore 2026-11-16; reset and deletion 2026-11-14 | ✘ |
| Trainee: profile, programs, library, tracking, progress, nutrition, food logging, subscription, activation codes, expiry restrictions | ✔ | ✔ (2026-11-11 to 2026-11-16) | ✘ |
| Coach: provisioning, password setup, auth, subscription, roster, programs, assignment, nutrition plans, progress access | ✔ (tenant isolation, J13 matrix, CoachWeb suites) | ✘: no coach account (Super Admin token absent; no accounts created without approval) | ✘ |
| Super Admin: users, coach creation, plans, codes, discounts, subscriptions, relationships, termination, audit | ✔ | ✘ (no admin session) | n/a |

Authoritative business rules: untouched. The tests enforcing them all pass, including:
- only the Super Admin creates coaches and ends relationships;
- codes and vouchers are separate;
- receipt lines;
- expiry read-only access;
- coach-plan priority;
- database-only nutrition values;
- preview and confirm before saving.

**Defects in this execution** (`UPDATED_DEFECT_REGISTER.md`):
- **D31** (AI meal total read as an unresolved line's values): **FIXED AND VERIFIED (Emu)**, plus 2 regression tests.
- **D32** (bare "cm / kg" on the coach trainee page): **FIXED AND VERIFIED (Auto)**, plus a test.

No P0/P1 defect is open.

## 4. AI performance before and after
Full details: `docs/performance/SPARTAN_AI_PERFORMANCE_AUDIT.md`, `SPARTAN_AI_OPTIMIZATION_REPORT.md`, data in `docs/performance/data/`.

| Scenario | Before | After |
|---|---|---|
| Nutrition plan | **Failed** after 871.9 s (truncated at 2,500 tokens, twice) | **Succeeded 3/3**, 78.6–102.6 s end to end; 372–537 output tokens; 0 unmatched foods |
| Workout plan | 297.0 s (1,773 tokens) | **171.2 s** (1,069 tokens), −42 % |
| Chat, warm | 13.7 s | 15.1 s (unchanged: two short model calls at about 6 tok/s) |
| Model keep-alive | 5 min default | **30 min**, verified via `/api/ps` |
| Food description | — | 23.1 s |

**Changes:**
- grammar-enforced schema size bounds;
- prompts aligned with those bounds;
- `keep_alive` on every Ollama call;
- a food list verified against the catalog, plus portion guidance;
- content-free telemetry.

**Not changed:**
- the safety classifier;
- history caps;
- the transport.

**Streaming:** evaluated and **declined**. The output safety guard must see the full answer before the user does.

**Hardware limit:** about 6 tok/s on this CPU, one request at a time. That is adequate for a few internal testers, not a public launch (owner decision G23).

## 5. Dashboard redesign status
Details: `docs/ui/BACKEND_DASHBOARD_UI_AUDIT.md`, `docs/ui/BACKEND_DASHBOARD_REDESIGN_REPORT.md`.

**Design:** independent light SaaS identity:
- a navy grouped sidebar with SVG icons;
- an indigo primary colour;
- Inter and Noto Sans Arabic;
- a tokenised design system (a single hex block) with reusable components.

**Coverage:** all 36 admin, 12 coach, 3 auth and the error and account layouts.

**Preserved:**
- routes, forms, field names, CSRF, confirmations and authorization;
- 72/72 POST forms with `@csrf`, confirmed by the security review.

**Evidence:**
- before/after PNGs for 60–62 pages at 1920 / 1366 / 768 / 390 px in `docs/ui/snapshots/{before,after}-png/`;
- composites in `docs/ui/compare/`.

**Limits:**
- labels stay English in Arabic mode (layout mirrors), as before;
- no charts, because no time-series data exists;
- no live test with real admin or coach accounts.

## 6. Backend test results (executed 2026-11-16)
| Suite | Result |
|---|---|
| `php artisan test --compact` | **1823 / 1823 passed**, 16,982 assertions (final tree) |
| Earlier full run (after redesign and D32, before the security-note fixes) | 1821 / 1821, 16,980 assertions |
| Pint | pass |
| PHPStan level 0 | pass, 0 findings |
| `composer audit` | no advisories |
| Working-tree entries at end | **901** (875 at start + new files from this execution; nothing reverted) |

## 7. Flutter test results
| Suite | Result |
|---|---|
| `flutter analyze` | No issues found |
| `dart format --set-exit-if-changed lib test` | 0 changed (283 files) |
| `flutter test` | **817 / 817 passed** (baseline 815, +2 D31 tests) |

## 8. Database test results
| Suite | Result |
|---|---|
| PostgreSQL integration (`phpunit -c phpunit.integration.xml`, guarded test DB) | **224 / 224 passed**, 1,486 assertions |
| Dev DB | Read-only; no migrations or data changes in this execution |

## 9. Security review
`security-reviewer` on the redesign and AI changes: **PASS WITH NOTES (Low only)**.

**Confirmed:**
- CSRF on every POST form;
- auth forms unchanged in fields, reset token and no-referrer;
- logout is POST with CSRF;
- no inline handlers or styles; every script and style is nonce'd;
- no new origins;
- no unescaped user data;
- error pages without details;
- AI telemetry is content-free;
- prompt structure unchanged.

**Notes fixed:**
- schema-keyword stripping now runs only at schema level (tested);
- the snapshot directory mode is 0755;
- a telemetry test asserts no text is logged.

**Open for the owner:** whether `docs/ui/snapshots/` (synthetic HTML) should be committed or git-ignored.

**Also checked:**
- no secrets in Flutter assets (images and fonts only);
- debug logging is gated by `kDebugMode`;
- release builds require an https API.

**Cross-user isolation and unauthorized coach/admin access:** covered by the passing isolation and authorization suites.

## 10. Responsive UI results
| Width | Result |
|---|---|
| 1920 / 1366 / 768 | **0** page-level overflow on 62 pages (headless Chrome probe; the old dashboard overflowed on 1 page at 768) |
| 390 | Visual review: drawer navigation (JS probe: opens, `aria-expanded`, Escape closes), stacked cards, full-width forms, tables scroll inside their cards |
| RTL | The layout mirrors correctly (sidebar, alignment, tables) |

## 11. Internal APK build information
| Item | Status |
|---|---|
| Release build | **Blocked:** `Release signing is not configured: android/key.properties is missing` (fail-fast; captured 2026-11-16) |
| Application ID / version | `com.onemorerep.mobile` / 1.0.0+1 |
| targetSdk / minSdk | 36 / 24 |
| Permissions | INTERNET only; `allowBackup=false` |
| Debug-only behaviour | Gated by `kDebugMode`; release requires an https `API_BASE_URL` |
| Debug APK (not a release) | Built and installed on the emulator 2026-11-16. Smoke test: session restore, real AI chat answer, D31 meal-total behaviour |
| Signed APK location | **None** (not produced) |

## 12. Real-device testing status
- **None.** No physical phone and no signed build.
- Checklist for the owner: `docs/release/INTERNAL_TESTING_DEVICE_CHECKLIST.md` (prerequisites, install, auth, trainee core, AI expectations with timings, coach, reporting).

## 13. Remaining defects and limitations
| Item | Status |
|---|---|
| D30 (meal-parse matcher "olive oil" → anchovies) | Partially fixed (plans guarded; the user confirms in meal parse) |
| D22 / D24 | Fixed; device re-check pending |
| O14 (plans under-shoot large energy requests) | Open; honest database totals are shown |
| O12 (one-off flaky design-token test) | Not reproduced in any run today |
| AI throughput | About 6 tok/s CPU, single queue |
| Dashboards | English labels only; no live account test |

## 14. Public release blockers (beyond internal testing)
- production hosting, database, mail, monitoring and backups;
- published Privacy Policy, Terms and account-deletion page;
- data-retention decisions D-R1–D-R11;
- the Play Console account and declarations, plus the 12-tester / 14-day closed test;
- the payment model and Play billing (deferred);
- the AI hosting and hardware decision;
- the content imports (exercise guidance, FNDDS, Arabic food names);
- 875+ uncommitted changes to commit and push.

## 15. Owner actions (in order)
1. Commit and push the work (review first).
2. **Create the upload keystore:** `mobile\scripts\release\new-upload-keystore.ps1 -KeystoreDir "D:\SecureKeys\OneMoreRep"`, then back it up.
3. **Provide an https backend** reachable by testers (VPS/PaaS with TLS, or a TLS tunnel for a short internal test). Keep Ollama private.
4. Build and verify: `build-release.ps1 -ApiBaseUrl "https://<api>/api/v1" -TermsUrl … -PrivacyUrl …`. It must end with "ALL CHECKS PASSED".
5. Create a Super Admin token (`docs\qa\fixtures\admin-token.ps1`) or approve synthetic coach and admin accounts, so coach and admin flows can be tested live.
6. Connect or distribute to two phones (Android 13+ and 10–12) and run `INTERNAL_TESTING_DEVICE_CHECKLIST.md`.
7. Decide whether to commit or ignore `docs/ui/snapshots/`.
