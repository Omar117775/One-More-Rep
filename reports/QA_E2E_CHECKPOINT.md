# Checkpoint — staging QA end-to-end session (approved QA data) — **COMPLETE** (updated 2026-11-23 ~22:35 PST)

All next actions below were completed: tests 908/908, dashboards 55/55, the queue-worker script fix, build 8 installed and verified, both reports updated, and the temporary dashboard server stopped. Results: `reports/REMAINING_QA_COMPLETION_REPORT.md` §15.

_Original interim checkpoint (22:10):_

Branch `staging`; nothing committed. Credentials: only in the git-ignored `backend/storage/app/private/staging-qa-accounts.json`
(trainee A: `staging-qa-trainee.json`). IDs and purposes: git-ignored `backend/storage/app/private/staging-qa-inventory.json`.

## Created QA records (IDs only)
- Users:
  - super admin **3** (`qa.superadmin.1123@example.com`);
  - QA trainee B **4** (`qa.trainee.b1123@example.com`);
  - QA coach **5** (`qa.coach.1123@example.com`);
  - existing QA trainee A **2** (`qa.trainee.ar1122@example.com`).
  - Untouched: the owner's account (user 1).
- Plans:
  - **1**: QA Trainee Monthly, 30000 minor EGP;
  - **2**: QA Coach Monthly, 50000 minor EGP.
- Subscriptions:
  - **1**: coach, admin grant;
  - **2**: trainee B, admin grant, later **canceled** by admin for access tests;
  - **3**: trainee A, `zero_value_voucher` checkout on the device; receipt **OMR-2026-000001**.
- Relationship **1**: coach 5 to trainee A, workout and nutrition services.
- Vouchers:
  - **1** `QA-FULL100-A1123`: 100%, trainee A, plan 1, limit 1; **redeemed 1/1**;
  - **2** `QA-PCT25-1123`: 25%, plan 1, limit 5;
  - **3** `QA-EXPIRED-1123`;
  - **4** `QA-NOTYET-1123`;
  - **5** `QA-BONLY-1123`: trainee B only;
  - **6** `QA-INACTIVE-1123`: deactivated.
- Coach flows: workout program **1**, assignment **1** (to A), nutrition plan **1** (for A).
- Food log:
  - A: entry **1** (Fuji apple, 140 g, 91 kcal) kept; entry 2 (oats) deleted in the edit/delete test;
  - B: entry **3** (100 g apple).

## Done and verified (logs in `releases/android-staging/20261122-arabic-l10n/logs/`)
- `Q01`–`Q04`: QA account and data setup (all OK; 5 invalid voucher creations correctly rejected with 422).
- `Q05`: vouchers and checkout before redemption, **15/15**. `Q06`: voucher reuse rejected, **2/2**.
- `Q07`: meal backend checks, isolation, coach scope, admin-only endpoints, cancellation access, **32/32**.
- `Q08`: coach workflows, **12/12**.
- Device (build 7, Arabic): `screenshots/qa-e2e/ar-01…ar-18`.
  - 100% voucher checkout: apply, remove, re-apply, activate; subscription active.
  - Meal logging: save 181, add 153 (total 334); edit to 91 (total 244); delete (total 91); zero-amount validation; persistence after restart.
  - Coach program and nutrition plan visible to A (after pull-to-refresh or restart).

## Findings
- Staging email delivery fails (`Symfony Mailer UnexpectedResponseException`). Invitation, verification and reset emails aren't delivered; needs the owner's Mailtrap account.
- The staging queue worker stopped after its 1-hour `--max-time`, and the start script doesn't restart it (script fix pending).
- App defect: empty Nutrition coach/own tabs and the coach-workspace nutrition section can't be pulled to refresh. Library fix in place (`OmrRefreshableEmpty` in `states.dart`, used in `nutrition_screen.dart` and `coach_workspace_screen.dart`); **tests and full suite pending**.

## Running now
- Staging on 8081 plus tunnel `https://ordering-aims-cet-establishment.trycloudflare.com`.
- Loopback dashboard server on 127.0.0.1:8082 (APP_ENV=staging, not tunneled).
- Emulator with build 7.

## Next actions (in order)
1. Tests for `OmrRefreshableEmpty`; focused tests; full `flutter test`.
2. Run `qa_dashboards.py` (coach and super admin web dashboards, AR/EN, cross-role access, web voucher form). Inspect the saved HTML in the browser.
3. Fix the queue-worker restart in `deploy/local-staging/start-local-staging.ps1` (takes effect at the next staging start).
4. Build 8, install, verify pull-to-refresh on the device.
5. Update both QA reports; stop the 8082 server.
