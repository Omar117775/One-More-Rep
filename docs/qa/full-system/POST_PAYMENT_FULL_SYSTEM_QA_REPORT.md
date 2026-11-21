# Post-payment full-system QA report

Date 2026-11-19/20. Full-system verification after the Paymob + voucher replacement (details: `PAYMOB_INTEGRATION_REPORT.md`). Evidence: `paymob-20261119/evidence/P01..P13`.

## 1. Executive summary

All local automated suites pass after the payment change, the database migrations are applied to the local dev and test databases with a verified backup, and the live end-to-end payment run passes 45/45. Real Paymob sandbox payments are not verified, no signed release APK exists, and nothing was installed on the device. **Verdict: READY AFTER OWNER ACTIONS** (not production-ready, not approved for Live payments).

## 2. What is verified vs not

| Category | Status | Evidence |
|---|---|---|
| Local automated tests | **PASS** | P04-P07 |
| Fake-gateway payment tests (HTTP fake, HMAC-signed fixtures) | **PASS** (inside the backend suite) | P04 |
| Live E2E on local dev server, gateway not configured | **PASS 45/45** | P09 |
| Database migrations applied (dev + test) | **DONE**, backup taken | P01-P03, P05 |
| Real Paymob sandbox | **NOT VERIFIED** | no credentials / callback URL |
| Release APK build | **Official script BLOCKED**; unsigned measurement build OK | P10-P12 |
| Release APK installation on device | **NOT DONE** (no signed artifact) | P13 |
| Production readiness | **NOT READY** | §8 |

## 3. Test results (actual exit codes)

| Suite | Before payment change | After | Exit | Evidence |
|---|---|---|---|---|
| Backend `php artisan test --compact` | 1848 | **1960 passed**, 0 failed, 18520 assertions | 0 | P04 |
| PostgreSQL integration `vendor/bin/phpunit -c phpunit.integration.xml` | 224 | **236 passed** (incl. `PaymobConstraintsTest`), 1538 assertions | 0 | P05 |
| `flutter analyze` | clean | **No issues** | 0 | P06 |
| `flutter test` | 823 | **846 passed** | 0 | P07 |
| Live payment/voucher E2E | n/a | **45/45** | n/a | P09 |

The first PostgreSQL run after the change failed 14/236 (P03): legacy-flow integration tests got 410 because the integration base class did not enable the legacy flags; fixed in `tests/Integration/IntegrationTestCase.php` (no assertion weakened) and the rerun passed 236/236 (P05). No test was skipped.

## 4. Regression of unrelated functionality

Covered by the full backend suite (1960 tests, including the M14 journeys J01-J14: super admin, coach, independent trainee, one/multiple coaches, entitlements, expiry, payments, codes, history, authorization matrix, service purchase; workouts, programs, sessions, exercise catalog, progress, cardio, achievements, analytics, nutrition, AI, dashboards, multi-coach isolation, D-1/P2-01 role-before-binding, CORS) and the full Flutter suite (846 tests, including navigation, auth, RTL, network resilience, idempotent sessions, draft restore, accessibility regressions). Not re-run live in this cycle: the 78-check general API script (it exercised the retired manual/code flows) and web dashboard crawls; the dashboard pages are covered by the feature suite (`WebDashboardTest`, coach/admin web tests).

## 5. Security

Three `security-reviewer` rounds and one `database-specialist` review; all P2 and earlier P3 findings fixed with regression tests; final verdict PASS. Live checks (P09): other users get 404 on payments/receipts, coach cannot approve, forged webhook 403, legacy endpoints 410. Release binary (P12): no `PAYMOB_`, `hmac_secret`, `secret_key`, `egy_sk_`, `egy_pk_`, `sk_test`, `sk_live` or `Token ` strings in `libapp.so`, dex or resources; `.env.example` has empty Paymob secrets. Open P3 items: `PAYMOB_INTEGRATION_REPORT.md` §11.

## 6. Release APK and device (P10-P13)

| Check | Result |
|---|---|
| Official `build-release.ps1` | **Stopped**: "android\key.properties is missing. Run scripts\release\new-upload-keystore.ps1 first." |
| Unsigned measurement build | Built (61.5 MB, 64,522,810 bytes, SHA-256 `37658FD7…0E4932`); `com.onemorerep.mobile` 1.0.0 (1), minSdk 24, targetSdk 36, arm64-v8a/armeabi-v7a/x86_64, **not debuggable**, https API URL compiled in, no dev URLs |
| Signature | `apksigner`: DOES NOT VERIFY (all release APKs on disk); AAB: `jarsigner` "jar is unsigned" |
| Signing material | `key.properties` absent, `upload-cert.sha256` absent; no key generated or replaced |
| Device | Redmi Note 9 Pro `9d39c553`, Android 11 / API 30, arm64-v8a, 7.6 GB free, authorized |
| Installation | **Not performed**: no signed APK; unsigned and debug installs excluded by instruction. The phone still carries an older debug build (flagged DEBUGGABLE) which was not used |
| Device UI, sandbox checkout, lifecycle, network, logcat | **Not executed** (blocked) |

## 7. Defects

| ID | Sev | Status |
|---|---|---|
| All review findings (2 x P2, 13 x P3 across three rounds and the DB review) | P2/P3 | Fixed with regression tests |
| Integration test base missing legacy flags | P3 (test infra) | Fixed (P03 → P05) |
| PM-01 sandbox not verified, PM-02 signing, PM-03 staging | P1 | Open, owner |
| PM-04 … PM-12 | P3 | Open (see integration report §11) |

No P0 found.

## 8. Remaining blockers and owner actions

1. Paymob sandbox credentials and a public https callback URL; then the sandbox matrix (cards, wallet, success, failure, cancel, pending, expiry, retry, duplicate and forged callbacks).
2. Upload signing key (owner approval) and a staging https backend (`docs/release/SIGNING_AND_STAGING_READINESS.md`).
3. Signed release APK installed and tested on the Redmi against staging: logins (super admin, coach, trainee), checkout with 15/50/100 % vouchers, 100 % without Paymob, sandbox outcomes, receipts, duplicate webhooks, navigation, workouts, progress, background/resume, network interruption, logcat and backend logs.

## 9. Final verdict

**READY AFTER OWNER ACTIONS.** Technically complete and locally verified; not production-ready and not ready for Live payment approval until the sandbox, staging and signed release evidence exists.

## Post-QA environment

- Git: 968 changed entries (HEAD `7360a85`, branch main, 0 stashes); no commits, pushes, resets or stashes; no key, keystore, `.env` or credential file in the changes.
- Databases: dev `one_more_rep` migrated (batch 21) after backup; `one_more_rep_test` migrated by the integration suite; no destructive statements.
- QA accounts added this cycle (local dev only): `qa-*-p1119@onemorerep.fit`, `qa-new-p1119@onemorerep.fit`; credentials in `backend/storage/app/private/qa-credentials-p1119*.json` (git-ignored, owner-only ACL).
- Backend dev server running on 127.0.0.1:8000.

## Addendum: run PR-20261119-1826 (2026-11-19/20)

| Item | Status | Evidence |
|---|---|---|
| Backend full suite | PASS 2013/2013, exit 0 | E11 |
| PostgreSQL integration | PASS 240/240, exit 0 | E12 |
| Flutter analyze / tests | PASS (no issues) / 854/854 | E06, E07 |
| Migrations (refunds/retry) | Applied to local dev after backup, no destructive SQL | E01-E03 |
| Signed APK/AAB | PASS: ALL CHECKS PASSED, pinned upload certificate, not debuggable, secret scan clean | E09, E10 |
| Installed release on Redmi Note 9 Pro | PARTIAL: non-debuggable 1.0.0 (1) installed; signature/hash on device not verified | E13 |
| Device functional QA | NOT TESTED (ADB loss; owner stopped device work; no staging) | `INSTALLED_RELEASE_DEVICE_QA_REPORT.md` |
| Real Paymob Sandbox / staging | NOT VERIFIED / NOT DEPLOYED | `STAGING_RUNBOOK.md` |

Final verdict: **READY AFTER OWNER ACTIONS** (see `FINAL_PRODUCTION_READINESS_REPORT.md`).
