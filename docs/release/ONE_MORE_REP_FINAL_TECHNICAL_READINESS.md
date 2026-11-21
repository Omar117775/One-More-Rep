# One More Rep: final technical readiness (stabilization phase)

**Date:** 2026-11-15. **Branch:** `main` at `7360a85`, uncommitted (nothing committed or pushed).
**Scope:** the stabilization phase that started on 2026-11-14. **Payment and Google Play billing are DEFERRED — PAYMENT PHASE** and are not assessed as work items here.
**Verdict:** the technical stabilization that can be done locally is largely complete, and the app is still **not release-ready**. Section 9 gives the reasons.

## Verification levels
| Level | Meaning |
|---|---|
| **Auto** | Automated tests in the final run (section 3) |
| **Emu** | Android emulator (API 35) against the dev backend with the real Ollama `qwen2.5:3b` model. Evidence in `docs/qa/evidence/emulator-2026-11-14/` |
| **Real** | Physical phone. **No item has reached this level** |

Related documents:
- [`UPDATED_DEFECT_REGISTER.md`](UPDATED_DEFECT_REGISTER.md)
- [`OWNER_ACTIONS_REQUIRED.md`](OWNER_ACTIONS_REQUIRED.md)
- [`ONE_MORE_REP_IMPLEMENTATION_PROGRESS.md`](ONE_MORE_REP_IMPLEMENTATION_PROGRESS.md)
- [`ONE_MORE_REP_PAUSE_CHECKPOINT.md`](ONE_MORE_REP_PAUSE_CHECKPOINT.md)

## 1. Gap register status (G01–G62, from `ONE_MORE_REP_COMPLETE_RELEASE_GAP_ANALYSIS.md`)
| ID | Item | Status | Evidence / what remains |
|---|---|---|---|
| G01 | Commit and push | BLOCKED BY OWNER ACTION | About 870 uncommitted entries |
| G02 | In-app account deletion | FIXED AND VERIFIED | Auto (deletion suites, PostgreSQL FK flow). Emu: 2 disposable accounts deleted, from the activation screen and after sign-in. Real: not done |
| G03 | Deletion web page | PARTIALLY FIXED | `GET/POST /account/delete` built and locally verified (200, CSRF, generic failures; Auto). Publication on a domain is owner-only |
| G04 | Payments-policy compliance | DEFERRED — PAYMENT PHASE | — |
| G05 | Privacy Policy and Terms | PARTIALLY FIXED | Drafts in `docs/legal/` with owner placeholders; not approved, not published |
| G06 | In-app privacy and terms links | FIXED AND VERIFIED | Emu, EN and AR: Settings → Legal (shows "Not available in this build" until URLs are configured). Opening real URLs: FIXED — DEVICE VERIFICATION REQUIRED with a configured build |
| G07 | Upload keystore | BLOCKED BY OWNER ACTION | `D:\SecureKeys\OneMoreRep` is empty |
| G08 | Signed AAB/APK | BLOCKED BY OWNER ACTION | Needs G07 and production URLs |
| G09–G11 | Hosting, production database, mail | BLOCKED BY OWNER ACTION | Template `docs/operations/env.production.template` |
| G12 | Dependency advisories | FIXED AND VERIFIED | `composer audit`: 0 advisories |
| G13 | Real-phone acceptance | BLOCKED BY OWNER ACTION | 0 / 27 |
| G14 | Coach, payment, receipt and expiry journeys on a device | BLOCKED BY OWNER ACTION | `docs/qa/fixtures/admin-token.txt` was never created |
| G15 | Play account, 12-tester closed test | BLOCKED BY OWNER ACTION | — |
| G16 | Play declarations and listing | BLOCKED BY OWNER ACTION | Claude can draft the texts on request |
| G17 | Browser QA of the dashboards | BLOCKED BY OWNER ACTION | Needs admin and coach credentials |
| G18 | Workers and cron | PARTIALLY FIXED | Documented (`PRODUCTION_READINESS.md`, `DEPLOYMENT.md`); provisioning is owner-only |
| G19 | Persistent private storage | BLOCKED BY OWNER ACTION | Documented |
| G20 | Monitoring and error tracking | PARTIALLY FIXED | Preparation documented; provider choice is owner-only |
| G21, G22 | Restore drill, deploy rehearsal | BLOCKED BY OWNER ACTION | Need a staging host |
| G23 | AI hosting decision | BLOCKED BY OWNER ACTION | Measured: workout plan 246 s idle and 8 m 32 s under load; chat about 1 minute |
| G24 | Cold-model first turn (L6) | PARTIALLY FIXED | `ai:warm-model` plus opt-in schedule (Auto); not enabled or measured live |
| G25 | Dev-DB `ai_plan_requests` and in-app plan flow | FIXED AND VERIFIED | Migrated (approved). Emu: workout plan drafted, previewed, nothing saved before "Choose This Workout" |
| G26, G27 | Content imports (guidance, Arabic names, FNDDS) | BLOCKED BY OWNER ACTION | — |
| G28 | Data-retention policy | PARTIALLY FIXED | `docs/legal/DATA_RETENTION_DECISIONS.md`; decisions D-R1–D-R11 are owner-only |
| G29 | Penetration test or DAST | NOT STARTED | No scanner is installed locally |
| G30 | Release-build performance | BLOCKED BY OWNER ACTION | Needs a signed build and phones |
| G31 | Password-reset completion | FIXED AND VERIFIED | Emu plus web: forgot password in the app → dev mail → web form → app sign-in with the new password; old password 422, new 200 |
| G32 | Arabic keyboard digits on a phone | BLOCKED BY OWNER ACTION | Hardware |
| G33 | Live nutrition-plan generation | FIXED AND VERIFIED | Live API against the dev catalog: succeeded in 92 s with catalog-only values. Emu: succeeded on the automatic second generation. The live test file cannot succeed on the empty test catalog (O13) |
| G34 | Admin deletion | FIXED AND VERIFIED | Auto (API and web; super_admin only; self and other super admins refused) |
| G35 | Payment-evidence retention | PARTIALLY FIXED | Documented (D-R3, D-R11); owner decision |
| G36, G37 | Launcher artwork; application ID | BLOCKED BY OWNER ACTION | — |
| G38 | CI | PARTIALLY FIXED | `.github/workflows/ci.yml` prepared; it runs only after a push |
| G39 | PHP static analysis | FIXED AND VERIFIED | PHPStan/Larastan level 0, 0 findings, no baseline. Higher levels measured (L1 620 … L5 1142) |
| G40 | Load test | NOT STARTED | Needs a staging host |
| G41 | `EXPLAIN` and integrity scans on the dev DB | BLOCKED BY OWNER ACTION | Read-only DB queries need explicit approval |
| G42 | OpenAPI | PARTIALLY FIXED | `docs/api/openapi.route-inventory.json`: 167 paths and 215 operations, with auth and middleware; no schemas |
| G43 | Tests for 2 web routes | FIXED AND VERIFIED | Auto |
| G44 | Legacy synchronous plan endpoint | FIXED AND VERIFIED | Kept for older clients and marked deprecated: `Deprecation: true` plus `Link: </api/v1/ai/plan-requests>; rel="successor-version"` on plan intents; chat unaffected (`AiAssistantTest`) |
| G45 | Failed-turn token budget (L5) | FIXED AND VERIFIED | Auto |
| G46 | Approved knowledge documents | BLOCKED BY OWNER ACTION | — |
| G47 | Accessibility | PARTIALLY FIXED | New screens checked at 320 dp × 1.3 text, EN and AR (Auto). No TalkBack or contrast pass |
| G48 | Small screens, landscape | PARTIALLY FIXED | 320 dp checks for the new screens (Auto); landscape and tablets not done |
| G49 | Meal preview calories (O2) | PARTIALLY FIXED | Emu: preview shown for parse-resolved lines; not for lines the user resolves |
| G50 | Registration timezone (O4) | FIXED AND VERIFIED | Emu: the device zone is preselected |
| G51, G52, G53 | Admin reports, in-app email/password change, push notifications | NOT STARTED | Product decisions needed |
| G54–G57 | Rest-timer alert, previous-session hints, streaming plans, prompt tuning | NOT STARTED | P3 |
| G58 | `admin_grant` semantics | BLOCKED BY OWNER ACTION | — |
| G59 | Refund bookkeeping | DEFERRED — PAYMENT PHASE | — |
| G60 | EN/AR key parity | FIXED AND VERIFIED | By design: the `AppStrings` constructor requires every key in both languages, so a missing key fails compilation |
| G61, G62 | Token refresh, app links | NOT STARTED | P3 |

## 2. What was fixed in this phase
The defect register has root causes, files and tests. Summary:
- **Account deletion end to end:** app, API, public web page and super-admin actions. It de-identifies the account and erases personal data, while keeping financial and audit records. Hardened after two security reviews.
- **Privacy and terms access** inside the app (Settings → Legal), plus legal drafts and retention decisions for the owner.
- **Security:** 8 dependency advisories patched. Deletion review findings SR-1–SR-10 fixed: timing parity, lockout, PII documentation, in-flight payment and code guards, audit of cancelled requests, production checks.
- **Defects D22–D27:** duplicate AI day label; no deletion path before activation (Play policy); stale register screen after deletion; missing import causing a 500 instead of a 403; duplicate Sanctum prefix; `env()` outside config.
- **AI:**
  - in-app asynchronous plan flow device-verified;
  - failed turns now count toward the budget;
  - warm-up command added;
  - **D29: nutrition values for AI nutrition plans are now computed by the backend from the food catalog** (section 5).
- **Engineering:** PHPStan at level 0 with no findings, a CI workflow, an OpenAPI route inventory, small-screen tests, deployment, monitoring and backup docs, and a production env template.

## 3. Tests (actual results)
| Suite | Baseline 2026-11-14 | Final |
|---|---|---|
| Backend `php artisan test` | 1753 / 1753 | see section 10 |
| PostgreSQL integration | 220 / 220 | see section 10 |
| Flutter `flutter test` | 783 / 783 | see section 10 |
| `flutter analyze`, `dart format` | clean | see section 10 |
| Pint, PHPStan level 0, `composer audit` | n/a for PHPStan | see section 10 |

Mocked tests are not treated as proof of real-device or real-provider behaviour. Real-model behaviour is only claimed where an Emu or live run is cited.

## 4. Screens
**Tested on the emulator in this phase (2026-11-14):**
- Spartan AI: workout plan drafting, preview and adoption gate; EN chat; AR chat; conversation restore.
- Food log and AI meal description: parse, clarification, preview calories, nothing saved without confirmation.
- Settings / Profile tab: Legal section, EN and AR.
- Profile: Delete account entry.
- Delete account: wrong password, success.
- Activation: delete entry.
- Registration: device timezone.
- Forgot password.
- Sign-in: deleted notice.
- Home.

**Earlier emulator status:** 39 / 46 PASS (2026-11-11/12).

**Still requiring a physical device:** every screen (0 / 46 Real). The real-phone checklist (R1–R19, P1–P8) is still at 0 / 27.

**Still blocked on the emulator:** coach_workspace, coach_service_plans, assignment_detail, receipts, payment submission, and the coach view with an assigned coach (Super Admin token).

## 5. Spartan AI integration status
| Feature | Real model | Status |
|---|---|---|
| Chat EN | Emu 2026-11-14 | Works (about a minute per answer on CPU) |
| Chat AR | Emu 2026-11-14 | Works |
| Meal parsing with confirmation | Emu 2026-11-14 | Works; numbers come from the food database; nothing is saved without confirmation |
| Workout plan (async job, preview, explicit adoption) | Emu 2026-11-14 | Works; 8 m 32 s under CPU load |
| Nutrition plan | Live API and Emu 2026-11-15 | **Works, with catalog-computed values only** (D29). Not every attempt succeeds: 1 regeneration is built in. Measured: 92 s (API, idle CPU); 2 m 9 s + 1 m 46 s (Emu, attempt 1 invalid, attempt 2 OK) |
| Coach-plan priority | Auto only | Unchanged; no device run (no coach) |
| Failures, timeouts, retries, offline | Auto; Emu (localized failure, Retry) | — |
| Knowledge base (RAG) | — | Implemented; no approved documents |

## 6. Coach and Super Admin testing status
- **Automated:**
  - tenant isolation;
  - coach service gating;
  - the J13 authorization matrix;
  - the rule that only the Super Admin creates coaches and ends relationships;
  - admin deletion, including refusal for self and other super admins;
  - activation-code and subscription suites.

  All pass in the final run.
- **Live:** not possible. The Super Admin token was not created, and no admin or coach browser session was available.

## 7. Infrastructure readiness
Nothing is provisioned. Preparation is complete in docs and templates:
- `DEPLOYMENT.md`
- `PRODUCTION_READINESS.md`: workers, cron, monitoring, backup and restore, rollback
- `env.production.template`
- `.github/workflows/ci.yml`
- the new `app:production-check` items (session driver, bcrypt cost)

## 8. Remaining Google Play tasks (billing excluded)
- keystore;
- signed AAB;
- published privacy policy and account-deletion URL;
- data safety form;
- content rating;
- health apps declaration;
- target audience;
- "not a medical device" disclaimer;
- listing EN/AR, screenshots and feature graphic;
- developer account and the 12-tester, 14-day closed test.

Steps for each are in `OWNER_ACTIONS_REQUIRED.md` E1–E4.

## 9. Why the app is not release-ready
1. No real-phone verification (0 / 27).
2. No signed build; no production infrastructure; legal pages not published.
3. Coach, payment-view, receipt and expiry journeys never run live (token not created).
4. AI capacity on CPU (G23).
5. Payment model and Play billing: deferred by decision.
6. About 870 uncommitted changes.

## 10. Final results of 2026-11-15 (all suites on the final tree)
| Suite | Result |
|---|---|
| Backend `php artisan test --compact` | **1816 / 1816 passed**, 16,936 assertions (after G44). An earlier full run had 1 intermittent failure (O12, `DashboardDesignTokenTest`); it passed in isolation and in every re-run |
| PostgreSQL `phpunit -c phpunit.integration.xml` | **224 / 224 passed**, 1,486 assertions (run before the header-only G44 change) |
| Pint `--test` | pass |
| PHPStan level 0 | pass, 0 findings |
| `composer audit` | No security vulnerability advisories found |
| `flutter analyze` | No issues found |
| `dart format --set-exit-if-changed lib test` | 0 changed (283 files) |
| `flutter test` | **815 / 815 passed** |
| Live AI, nutrition plan (API, dev catalog, real `qwen2.5:3b`) | **succeeded**, 92 s; every item `nutrition_source=food_database` with a catalog `food_id` |
| Emu, nutrition plan from the app | succeeded on the automatic regeneration; the card shows the catalog names and source label (evidence 322) |
| Emu, workout plan from the app | succeeded, 6 m 52 s; meaningful day names kept (evidence 323) |

**Defects in this phase:** D22–D30 found. D22–D29 fixed (D28 and D29 verified on the emulator and against the live API); D30 partially fixed (plans guarded; meal parse relies on user confirmation). Security findings SR-1–SR-10 fixed.

**Changed since 2026-11-14:**
- AI nutrition values come only from the food catalog;
- guarded closest-match resolution;
- raw-weight prompt;
- one regeneration on invalid answers;
- content-free failure reason codes;
- Flutter source label, unmatched list, legacy-plan flag and `planOutdated` message;
- small-screen tests;
- OpenAPI route inventory;
- O11 checkmark.
