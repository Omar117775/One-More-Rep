# QA fixtures: coach, paid service, discount, payment (prepared, NOT executed)

**Status: prepared only.** No account, plan, discount or payment has been created. Running this needs explicit owner approval and a fresh Super Admin token.

## What it unlocks
These device tests are currently BLOCKED or NOT TESTED (see `docs/qa/full-system/SCREEN_COVERAGE_MATRIX.md`):

| Screen / journey | Needs |
|---|---|
| Coach workspace, coach service plans, assignment detail | a coach account linked to the QA trainee |
| Payments screen (submit, then status) | a paid plan to pay for |
| Receipts with the discount line (original charge, negative discount, final) | an approved payment with a discount |
| Trainee "My coaches" with a real coach | the relationship |

## Files
- `create-qa-fixtures.ps1`: dry run by default; prints the six API calls. With `-Apply` it executes them through the real API (business rules, validation and audit apply; no direct database writes). It refuses any non-local backend.
- `admin-token.ps1`: owner-run helper. Hidden password prompt; saves only a Super Admin **token** to a file (never the password).

## Synthetic data used
| Item | Value |
|---|---|
| Coach | `QA Coach (synthetic)`, `qa.coach.<timestamp>@example.com` (reserved `example.com` domain). Admin-created accounts get a password-reset link; with `MAIL_MAILER=log` on dev it appears in `backend/storage/logs/laravel.log`, so you set the coach password yourself |
| Plan | `QA Fixture - Coach Workout (synthetic)`, account type trainee, **service = workout**, 1 month, 500.00 EGP. Service plans are refused by the general activation catalog, so new trainees never see it |
| Discount | fixed 100.00 EGP for the QA trainee (user 8), on that plan |
| Payment | method vodafone_cash, payer `QA-SYNTHETIC`, reference `QA-FIXTURE-<timestamp>`, amount 400.00, a generated plain PNG as evidence. **No real money; nothing leaves the machine** |
| Expected receipt | 500.00, then −100.00 discount, then 400.00 final |

## Exact commands (after approval), from `D:\FitnessApp`
```powershell
# 0. Dev backend running on loopback
cd backend; php artisan serve --host=127.0.0.1 --port=8000   # separate terminal
# 1. Owner creates a short-lived Super Admin token (hidden prompt)
powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\admin-token.ps1
# 2. Review the plan, then apply
powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\create-qa-fixtures.ps1
powershell -ExecutionPolicy Bypass -File docs\qa\fixtures\create-qa-fixtures.ps1 -Apply -AdminTokenFile docs\qa\fixtures\admin-token.txt -TraineeTokenFile <QA trainee token file>
# 3. Revoke the admin token
#    Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8000/api/v1/auth/logout -Headers @{Authorization="Bearer <token from file>"}
#    then delete docs\qa\fixtures\admin-token.txt (it is not meant to be committed)
```

## Not automated (separate owner decision)
**Expired-subscription read-only test.** It needs the QA trainee's active subscription cancelled (`POST /admin/subscriptions/{id}/cancel`). Restoring access afterwards needs a new admin grant (`POST /admin/users/8/subscriptions`) or another code. Because this permanently changes subscription history, it is left out of the script. The alternative is a second synthetic trainee, which also needs approval.

## Cleanup after QA (optional, owner)
- End the relationship (`POST /admin/relationships/{id}/end`, Super Admin only).
- Deactivate the fixture plan (`PATCH /admin/subscription-plans/{id}` with `is_active=false`).
- Revoke the discount if unused (`POST /admin/discounts/{id}/revoke`).
- Receipts and payments are immutable by design. They stay as audited QA records, clearly labelled.
