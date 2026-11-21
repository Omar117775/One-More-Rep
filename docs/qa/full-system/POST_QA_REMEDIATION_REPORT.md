# Post-QA remediation report (after QA-20261118-0215)

Date 2026-11-18. Scope: investigate, fix and verify every defect and blocker from `runs/QA-20261118-0215/FINAL_RELEASE_AUDIT_REPORT.md`. Tracking: `DEFECT_REMEDIATION_PLAN.md`. Evidence: `remediation-20261118/evidence/R1..R7`, `runs/QA-20261118-0215/evidence/15`.

## 1. Executive summary

**Verdict: READY AFTER OWNER ACTIONS.** All safely actionable technical defects are fixed with regression tests that fail without the fix, and verified live: P2-01 (id existence oracle on role-gated routes), P3-05 (error-code order on coach service routes, found during review), P3-01 (CORS wildcard). The scheduler, `expose_php` and secure-cookie items are configuration of the host and are documented with exact steps. The two P1 release blockers need owner input: the upload signing key (P1-01) and a staging https backend (P1-02). The application is **not** production-ready until a signed release APK has been installed and verified on the Redmi Note 9 Pro against staging.

## 2. Defects investigated

| ID | Sev | Re-verified in current code | Outcome |
|---|---|---|---|
| P2-01 role gate after model binding | P2 | Yes: `role:` absent from the priority list in `bootstrap/app.php`; reproduced live (evidence 14) | Fixed |
| P3-05 coach.service ran before active/verified/role | P3 | Found by security review of the P2-01 fix; proven by a test that fails on the old order | Fixed |
| P3-01 CORS `*` | P3 | Yes: `config/cors.php` had `allowed_origins => ['*']` | Fixed |
| P3-04 scheduler not running | P3 | Yes for this PC; schedule correct (`withoutOverlapping`, UTC); commands idempotent | Documented (host configuration) |
| P3-02 `X-Powered-By` | P3 | Yes (`expose_php=On` locally) | Documented (host configuration) |
| P3-03 secure cookie | P3 | Covered: `app:production-check` already fails unless `session.secure` is true | Verified covered; confirm on staging |
| P1-01 signing key | P1 | Yes: no `key.properties`, keystore or pin | Prepared; blocked on owner approval |
| P1-02 staging https | P1 | Yes: only local http backend | Checklist prepared; blocked on owner |
| T-01 flaky design-token test | P3 | Fixed in the earlier r1118 run; still passing | Fixed |

## 3. Root causes (confirmed)

- **P2-01:** Laravel sorts middleware by its priority list; `EnsureUserHasRole` was not in it, so `SubstituteBindings` resolved `{session}`, `{cardio}`, `{user}` etc. (404 when missing) before the role gate (403).
- **P3-05:** `prependToPriorityList(before: X)` inserts directly before X; the coach-service gate was registered first, so later insertions (active, verified, role) were placed between it and binding, leaving it ahead of them.
- **P3-01:** framework default CORS config left in place.

## 4. Files changed in this phase

| File | Change |
|---|---|
| `backend/bootstrap/app.php` | Role gate added to the priority list before binding; coach-service registration moved so it runs after active/verified/role |
| `backend/config/cors.php` | Explicit origin allow-list from `CORS_ALLOWED_ORIGINS`, explicit methods/headers, localhost only in local/testing |
| `backend/app/Console/Commands/ProductionCheckCommand.php` | New check: CORS must not allow every origin |
| `backend/.env.example` | `CORS_ALLOWED_ORIGINS` documented |
| `backend/tests/Feature/Journeys/RoleGateBeforeBindingTest.php` (new) | 4 regression tests (P2-01, P3-05) |
| `backend/tests/Feature/CorsConfigurationTest.php` (new) | 6 regression tests (P3-01) |
| `backend/tests/Feature/ProductionHardeningTest.php` | Wildcard CORS check test; safe-config test sets production CORS values |
| `docs/operations/SCHEDULER_AND_WORKERS.md` (new) | Scheduler, queue worker, Linux cron, Windows options |
| `docs/operations/PRODUCTION_READINESS.md` | Deploy checklist steps 7-8 (CORS, scheduler) |
| `docs/release/SIGNING_AND_STAGING_READINESS.md` (new) | Owner signing workflow and staging checklist |
| `docs/qa/full-system/DEFECT_REMEDIATION_PLAN.md` (new), this report | Tracking and results |

No business rule, UI or mobile code was changed in this phase.

## 5. Fixes and regression evidence

| Fix | Fails without fix | Passes with fix | Live verification |
|---|---|---|---|
| P2-01 | `RoleGateBeforeBindingTest` failed: coach `trainee/sessions/1` 403 vs missing 404 | 4/4; 390 neighbouring authorization/journey tests pass | R7: coach and trainee on 5 routes existing==missing==403; owner 200 |
| P3-05 | Old registration order: test fails (generic code instead of `account_disabled`) | Pass | covered by test |
| P3-01 | Old wildcard config: 4 of 6 CORS tests fail | 30/30 (CORS + production hardening) | R7: foreign origin gets no allow-origin header; localhost allowed locally; mobile-style request 200 |
| Scheduler | n/a | 5 commands x2 on `one_more_rep_test`, exit 0, idempotent | evidence 15 |

Security review (`security-reviewer`): P2-01 PASS; F-1 progress route PASS (earlier); P3-05 raised by the reviewer and fixed.

## 6. Tests executed (actual exit codes)

| Suite | Baseline (QA-20261118-0215) | After remediation | Exit | Evidence |
|---|---|---|---|---|
| Backend full | 1837 passed | **1848 passed** (11 new), 0 failed, 0 skipped | 0 | R1 |
| PostgreSQL integration | 224 | **224** | 0 | R2 |
| Flutter analyze | clean | **clean** | 0 | R3 |
| Flutter test | 823 | **823** | 0 | R4 |
| Live API audit (fresh accounts `q0215b`) | 78/78 | **78/78** | n/a | R6 |
| Authorization neighbours (Journeys, Authorization, Policy, Middleware, Activation, Verified, Role) | n/a | 390/390 | 0 | run log |

No test was skipped or failed to execute.

## 7. Before / after

| Check | Before | After |
|---|---|---|
| Coach `GET trainee/sessions/{existing}` vs missing | 403 vs 404 | 403 vs 403 |
| Trainee `GET coach/programs/{existing}` vs missing | 403 vs 404 (by the same mechanism) | 403 vs 403 |
| Disabled coach without service on `coach/trainees/{id}/workouts/{s}` | 403 `forbidden` | 403 `account_disabled` |
| Preflight from `https://evil.example` | `Access-Control-Allow-Origin: *` | no allow-origin header |
| `app:production-check` with CORS `*` | not detected | FAIL |

## 8. Remaining blockers

| ID | Sev | Blocker | Needs |
|---|---|---|---|
| P1-01 | P1 | No upload signing key: release APK cannot be signed or installed | Owner approval + secure folder + password (commands in `docs/release/SIGNING_AND_STAGING_READINESS.md`) |
| P1-02 | P1 | No staging https backend | Domain + TLS, Linux host, staging PostgreSQL, SMTP, secrets store, shell access (same document) |
| Device | n/a | Release-APK device phases not executed | P1-01 and P1-02 first |

## 9. Required owner actions

1. Approve and create the upload key with `mobile\scripts\release\new-upload-keystore.ps1` (keystore outside the repo, back it up).
2. Provide the staging environment listed in `docs/release/SIGNING_AND_STAGING_READINESS.md`; deploy with `app:production-check` exiting 0; set `expose_php = Off`, `SESSION_SECURE_COOKIE=true`, empty or exact `CORS_ALLOWED_ORIGINS`, cron and queue worker.
3. Run `build-release.ps1` against staging until "ALL CHECKS PASSED", then request the device test cycle on the signed APK.

## 10. Final readiness verdict

**READY AFTER OWNER ACTIONS.** No known technical defect remains open in the executed scope (no P0, no open P2; remaining P3 items are host configuration). The release still requires the owner signing step and a staging https backend, followed by a successful install and verification of the signed release APK on the connected Android device. Until then the application is not production-ready.

## Post-remediation environment

- Git: 916 changed entries (911 before this phase plus the new tests, docs and `config/cors.php`); HEAD `7360a85`; no commits, pushes, resets, stashes or branch changes; no key, keystore, `.env` or credential file in the working tree changes (only the existing placeholder `key.properties.example`).
- Databases: no destructive operation; scheduled commands ran only against the disposable `one_more_rep_test`; QA accounts `q0215b` added to the local dev database for the live audit (credentials in `backend/storage/app/private/qa-credentials-q0215b*.json`, git-ignored, owner-only ACL).
- Backend dev server still running on 127.0.0.1:8000.
