# One More Rep: release roadmap

**Date:** 2026-11-14
**Source:** [`ONE_MORE_REP_COMPLETE_RELEASE_GAP_ANALYSIS.md`](ONE_MORE_REP_COMPLETE_RELEASE_GAP_ANALYSIS.md). G-numbers refer to its gap register.

> **Estimates vs facts.** Every hour figure below is an **estimate** of engineering effort. The state descriptions ("current state") are **measured facts** from the audit of 2026-11-14 and the test runs of 2026-11-12. Calendar waits imposed by Google Play are stated separately from engineering hours.

## Phase 1: Critical defects and security
| | |
|---|---|
| **Tasks** | G01 commit and push; G12 patch the dependency advisories and re-run all suites; G06 in-app privacy and terms links; G02 account-deletion **design** (retention rules, anonymization map, audit trail) plus security review of the design; G28 data-retention policy draft |
| **Dependencies** | Owner approval for commits and the dependency update; owner retention decision for G02 |
| **Estimate** | 26–40 h |
| **Owner actions** | Approve commits; decide which financial and audit records are kept and for how long |
| **Acceptance** | Clean `git status` with work pushed; `composer audit` shows 0 advisories; backend, PG and Flutter suites green; links visible in settings; deletion design approved |
| **Blocks release** | Yes |

## Phase 2: Complete application functionality
| | |
|---|---|
| **Tasks** | G02/G34 implement account deletion (API, Flutter confirmation flow, admin view, token revocation, anonymization, tests, security review); G03 deletion web page; G31 reset completion test; G33 live nutrition-plan test; G24 model warm-up; G49 and G50 small fixes |
| **Dependencies** | Phase 1 design |
| **Estimate** | 20–34 h |
| **Owner actions** | None beyond approvals |
| **Acceptance** | Deletion removes or anonymizes personal data and keeps the legally required records; tested on the emulator; security review PASS |
| **Blocks release** | Yes (deletion) |

## Phase 3: Coach, admin, subscription and payment verification
| | |
|---|---|
| **Tasks** | G04 implement the chosen payments model. Option A: Play Billing for the platform subscription (server-side purchase verification, RTDN, entitlement mapping). Option B: remove in-app purchase and steering, keeping code redemption, within policy limits. G14 fixtures and device journeys (coach workspace, plans, assignment, payment submit → admin approve → receipt with discount → expiry read-only); G17 browser QA of both dashboards; G35 evidence policy; G43 tests for the untested routes |
| **Dependencies** | Owner's G04 decision; Super Admin token; expiry decision |
| **Estimate** | 24–40 h, **plus 60–120 h if Play Billing is chosen** |
| **Owner actions** | Payments decision (legal advice recommended); Super Admin token; Play Console products if billing is used |
| **Acceptance** | All 46 screens PASS on the emulator; every admin action used in operations done in a browser; the payment path is policy-compliant |
| **Blocks release** | Yes |

## Phase 4: AI production readiness
| | |
|---|---|
| **Tasks** | G23 hosting (private Ollama, Linux worker, `OLLAMA_KEEP_ALIVE`, shared cache) or feature-off launch; G25 dev-DB migration and R19; G44 retire the legacy synchronous plan path; G45 budget fix; optional G56 progress UX |
| **Dependencies** | Phase 5 host (for production); DB command approval (dev) |
| **Estimate** | 12–24 h (excluding hardware procurement) |
| **Owner actions** | Hardware or budget decision; approve `php artisan migrate` on the dev DB |
| **Acceptance** | Chat answers on the first turn; a plan completes and is adopted in the app on the device; acceptable latency target agreed by the owner |
| **Blocks release** | Yes, if AI ships at launch |

## Phase 5: Infrastructure and deployment
| | |
|---|---|
| **Tasks** | G09 host, domain and TLS; G10 database and nightly off-site backups; G11 mail; G18 workers and cron; G19 storage; G20 monitoring; G21 restore drill; G22 deploy and rollback rehearsal; G38 CI; G40 load test; G29 DAST baseline |
| **Dependencies** | Owner accounts and payment for services |
| **Estimate** | 30–50 h |
| **Owner actions** | Choose and pay providers; DNS access; provide secrets directly to the host (never to Claude in chat) |
| **Acceptance** | `app:production-check` passes; https API reachable; emails delivered; a restore drill succeeded; rollback rehearsed; alerts fire on a test error |
| **Blocks release** | Yes |

## Phase 6: Physical-device acceptance
| | |
|---|---|
| **Tasks** | G13 checklist R1–R19 and P1–P8 on an Android 13+ phone and an Android 10–12 phone; G30 release-build performance; G32 Arabic keyboard; G47 TalkBack and font scaling |
| **Dependencies** | Phases 2–5 (release build against production or staging) |
| **Estimate** | 16–28 h |
| **Owner actions** | Provide phones with USB debugging |
| **Acceptance** | 27 / 27 PASS or documented accepted deviations; no crash in `device-preflight.ps1` |
| **Blocks release** | Yes |

## Phase 7: Android signing and Google Play preparation
| | |
|---|---|
| **Tasks** | G07 keystore and backup; G08 signed build verified; G37 confirm the application ID; G16 listing texts (EN/AR), screenshots, feature graphic, data-safety answers, content rating, health declaration, medical disclaimer; G15 internal track, then the closed test |
| **Dependencies** | Phases 5–6; G05 legal URLs |
| **Estimate** | 12–20 h engineering. **Calendar:** at least 14 consecutive days of closed testing with 12+ opted-in testers (new personal account), plus a production-access review (usually 7 days or less) |
| **Owner actions** | Developer account; keystore password; testers; submit the declarations |
| **Acceptance** | `verify-release.ps1` "ALL CHECKS PASSED"; all App content sections complete in the Console; closed-test requirement met |
| **Blocks release** | Yes |

## Phase 8: Final production acceptance
| | |
|---|---|
| **Tasks** | Re-run all suites on the release commit; smoke test production with synthetic accounts (register → verify → activate → train → log food → AI → pay → approve → receipt); confirm monitoring; go/no-go review |
| **Dependencies** | Phases 1–7 |
| **Estimate** | 8–16 h |
| **Owner actions** | Go/no-go decision; production rollout percentage |
| **Acceptance** | All P0 and P1 items closed or formally accepted by the owner |
| **Blocks release** | Yes |

## Totals (estimates)
| Scenario | Engineering hours | Minimum calendar time after the owner prerequisites exist |
|---|---|---|
| Without Play Billing (Option B, or an exemption) | **About 150–250 h** | About 4–6 weeks, including the 14-day closed test |
| With Play Billing (Option A) | **About 210–370 h** | About 6–9 weeks |

Phases 4–5 and parts of 2–3 can run in parallel; phases 6 → 7 → 8 are sequential. The calendar figures assume the owner decisions arrive promptly.
