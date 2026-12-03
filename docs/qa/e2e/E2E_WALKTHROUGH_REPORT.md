# One More Rep: local visible E2E walkthrough report

- **Date:** 2026-12-03, branch `staging`. Nothing is committed.
- **Environment:** local PostgreSQL 18.6, database `one_more_rep_e2e` (a separate E2E database; development data was not touched). Laravel served on `http://localhost:8010` (launch config `laravel-e2e`) and driven in the Claude desktop browser pane at 1280x800. `PAYMENTS_GATEWAY=mock`; no card data was entered anywhere.
- **Accounts:** QA accounts tagged `e2e1203` (super admin, coach, trainee) plus accounts created during the run. The owner signed in to the pane for each role. The credentials file stayed out of the chat and out of Git.
- **Evidence:** `docs/qa/e2e/evidence/20261203-local/`.
  - `screens/`: 114 screenshots. Email addresses were masked in the page before capture.
  - `api_checks.json`: API script, 58/58.
  - `journey_checks.json`: trainee journey, 27/27.
- **Method:** each step was typed and clicked in the UI. Each module covered the list before, create, the new row in the list, details, edit with the changed values, delete or deactivate, and an invalid submit. When a step failed, the run stopped, the bug was fixed with a regression test, and the step was redone visibly. Fixes touching payments, vouchers, auth, roles or tenant isolation each got an independent `security-reviewer` pass.
- **Pane limitation:** the browser pane answers `confirm()` dialogs with Cancel. Before each destructive click, the walkthrough replaced `window.confirm` on that page so it returns true, and logged the confirmation text to the console. The server-side behaviour is unchanged.

## Result per role and screen

Legend: PASS = works as specified. FIXED = failed, fixed with a regression test, redone visibly and now passes. OBS = works, but there is a note for the owner (see "Observations").

### Super admin (Arabic RTL first)

| Screen | Result | Evidence |
|---|---|---|
| Dashboard / analytics | PASS | ar-01, ar-64 |
| Discount vouchers (create, invalid %, invalid code, duplicate, edit, deactivate/activate, 50% and 100% assigned) | PASS | ar-02..12 |
| Subscription plans (browser-side required/pattern, create, edit, coach plan) | PASS | ar-13..19 |
| Coach prices | FIXED (bug 5) | ar-20..25 |
| Users (invalid email, create coach, disable/enable) | PASS | ar-26..31 |
| Coach assignments / relationships | FIXED (bugs 6, 7), OBS | ar-32..37 |
| Exercise library (create AR, AR search, edit, Arabic review, unpublish) | FIXED (bugs 8, 9), OBS | ar-38..44 |
| Foods, aliases, alias review | FIXED (bugs 10, 11, 12), OBS | ar-45..52 |
| Payments, refunds, voids, receipts | FIXED (bugs 13-17) | ar-53..57 |
| Knowledge base (draft, approve, retire) | PASS (no edit/delete by design; upload disabled on this server) | ar-58..63 |
| Audit log | PASS | ar-65, ar-100 |
| Exercise requests (reject with invalid and real reason) | FIXED (bug 24) | ar-91..95 |
| Trainee journey results (payments #11/#12, user #9, audit) | FIXED (bugs 25, 26) | ar-96..100 |
| Account deletion, enable/disable, grant, activation on deleted accounts | FIXED (bugs 28-31) | cleanup-04..07 |

### Coach (Arabic)

| Screen | Result | Evidence |
|---|---|---|
| Dashboard, own trainees only, other trainee -> 404 | PASS | ar-66, ar-71, ar-72 |
| Coach subscription, mock checkout clearly labelled TEST, paid -> scheduled | FIXED (bug 18), OBS | ar-67..70 |
| Programs: days, exercises, cardio; create/edit | FIXED (bugs 19, 20) | ar-73..76 |
| Assignments and schedule (inline date errors, generate, cancel entry) | FIXED (bug 21) | ar-77..81 |
| Nutrition plans: days, meals, items; create/edit/deactivate/delete | FIXED (bugs 22, 23) | ar-82..87 |
| Exercise catalog and exercise request | PASS, OBS | ar-88..90 |

Not coach features in this build: custom exercises (a trainee feature), service prices (admin), accepting or rejecting coach requests (admin), and the coach profile (API only).

### Trainee (API journey, `scripts/qa/e2e_trainee_journey.py`, 27/27)

| Check | Result |
|---|---|
| Registration, duplicate email refused, new account is a trainee | PASS |
| Two dated measurements kept; client `user_id` and future date refused | PASS |
| Workout session on the coach's assignment; idempotent `client_session_id`; client `trainee_id` refused | PASS |
| Food search by Arabic alias, food log with server-computed kcal, client kcal refused | PASS |
| Plan purchase: quote, 50% voucher halves the price, mock pending -> paid, reuse refused | PASS |
| 100% voucher activates without the gateway, recorded as `fully_discounted`, reuse refused | PASS |
| 100% voucher assigned to another trainee -> refused (403) | PASS |

### English (LTR) subset

| Screen | Result | Evidence |
|---|---|---|
| Language switch: `lang="en"`, `dir="ltr"` | PASS | en-01 |
| Voucher CRUD in English (invalid 10% inline, create QA-E2E-EN30, edit 35%, deactivate) | FIXED (bug 27) | en-01..07 |
| Plans, users and food pages during cleanup | PASS | cleanup-01..07 |

## Bugs found and fixed (all with regression tests)

| # | Area | Problem | Fix | Test | Security review |
|---|---|---|---|---|---|
| 1 | Recipes import | Portion source `recipe` violated the PostgreSQL CHECK | Source `admin` | RecipeDishImportTest | covered in A-part review |
| 2 | Payments | PG CHECKs allowed only `paymob`, so every mock checkout returned 500 on PostgreSQL (also on Neon) | Additive migration `2026_12_04_100002` (owner approved) | PaymentGatewayCheckConstraintTest | PASS |
| 3 | Checkout | A pending checkout was handed out with a different voucher | 409 `pending_checkout_differs` | CheckoutTest | PASS WITH ISSUES, applied |
| 4 | Checkout | Retrying the same single-use voucher with a new key returned "invalid voucher" | Pending check runs before the voucher | CheckoutTest | as 3 |
| 5 | Coach prices | Form errors only in the banner | x-form components | AdminCoachPriceFormTest | n/a (UI) |
| 6 | Relationships | Assign form errors only in the banner | x-form components | AdminRelationshipFormTest | n/a |
| 7 | Relationships | "Ended" status shown as "End date" in Arabic (shared key) | Separate keys | AdminRelationshipFormTest | n/a |
| 8 | Exercises | Muscle group "back" rendered as the navigation word "رجوع" | `Label::muscle()` | MuscleGroupLabelTest | n/a |
| 9 | Exercises | Arabic validation said "الحقل video url" | 13 Arabic attribute names | ExerciseFormArabicAttributesTest | n/a |
| 10 | Foods | Hardcoded English "unknown" | `__('Unknown')` | AdminFoodShowLocalizationTest | n/a |
| 11 | Foods | Alias and portion errors only in the banner | x-form components | AdminFoodInlineFormErrorsTest | n/a |
| 12 | Alias review | Rejecting a curated alias flashed "Alias removed" | "Alias rejected..." | FoodAliasReviewTest | n/a |
| 13 | Payments | "submitted" status and duration unit in English in the Arabic UI | Labels | PaymentStatusLabelTest, AdminPaymentListStatusesTest | PASS |
| 14 | Refunds | Over-refund error only in the banner | Field error `amount` + x-form | PaymentRefundTest | PASS (nit applied) |
| 15 | Refunds | Refund status and units in raw English | `Label::lower` | PaymentRefundTest, AdminPaymentListStatusesTest | PASS |
| 16 | Receipts | Plan unit "months" in English | `Label::lower` | AdminReceiptShowLocalizationTest | PASS |
| 17 | Receipts | Paid gateway receipts showed method "غير مطلوب" (read legacy column) | `payment_method ?? method` | AdminReceiptShowLocalizationTest | PASS |
| 18 | Coach subscription | "التمرين included" / "and" in English | Keys | AdminPaymentListStatusesTest | PASS |
| 19 | Coach programs | Raw path "days.0.exercises" in the message, banner only | Message + inline per day | CoachProgramDayErrorsTest | PASS |
| 20 | Coach programs | Cardio note rendered under the Rest column | Note under the activity | CoachProgramDayErrorsTest | PASS |
| 21 | Assignments/schedule | Date errors only in the banner | x-form components | CoachAssignmentFormErrorsTest | PASS |
| 22 | Nutrition plans | Raw paths "days.0.meals(.0.items)", banner only | Messages + inline in builder | CoachNutritionPlanPathErrorsTest | PASS |
| 23 | Nutrition plans | Unit dropdown showed English codes | Arabic unit labels, codes kept | CoachNutritionPlanPathErrorsTest | PASS |
| 24 | Exercise requests | Empty state "لا توجد طلبات pending." | `Label::lower` | AdminExerciseRequestEmptyStateTest | PASS |
| 25 | Payment detail | "Discount: none" shown above the voucher's discount line | Legacy discount row only without a voucher | AdminPaymentVoucherDiscountRowTest | PASS |
| 26 | User detail | Audit action shown as the raw code "user.registered" | `Label::action` | AdminUserAuditActionLabelTest | PASS |
| 27 | Vouchers | Deactivation reason error only in the banner | x-form input | AdminVoucherDeactivateReasonErrorTest | PASS |
| 28 | Account deletion | Blank reason closed the panel; error shown in the subscription card (shared `reason` key with the grant form) | Own error bag `deleteAccount`; panel reopens; inline errors; `x-form.error` gained a `bag` prop | AdminUserDeleteFormErrorsTest; AccountDeletionTest updated | PASS |
| 29 | Account status | A deleted (de-identified) account offered and accepted "Enable Account" | Toggle refused under lock and hidden | AdminDeletedAccountToggleTest | PASS WITH ISSUES -> 31 |
| 30 | Subscriptions | A deleted account could be granted a subscription (web and API) | Refused in `SubscriptionService::grant` under lock; form hidden | AdminDeletedAccountGrantTest | PASS |
| 31 | Activation | A deleted, never-activated trainee could be activated by an admin or grandfathered | Refused in `adminActivate`; `grandfather` skips; form hidden | AdminDeletedAccountActivationTest | PASS |

Deleted accounts (bugs 29-31) cannot sign in: the email is replaced, the password is random and tokens are revoked. These were data-integrity and audit problems, not a way back into an account.

## Observations for the owner (not changed)

- **Security-review follow-ups (low; no access is granted because deleted accounts cannot sign in):**
  - The legacy id-based discount issuance (`DiscountService`, about lines 103-107) does not check `account_deleted_at`.
  - The voucher's optional trainee assignment may still list or accept a deleted trainee.
  - Suggested extra tests: an admin assigning a coach to a deleted trainee gets 422; activation-code issuance to a deleted user gets 422.

- **Wording and plurals:** Arabic plurals are wrong ("1 أشهر", "6 يوم"). The schedule error "الحقل إلى ... من" reads awkwardly. The locale `ar-eg` has no label. The mock success page says "subscription active" when the subscription is scheduled. A plan without dates shows "— إلى —".
- **Arabic catalog:** the Arabic admin and coach catalogs and the program picker show English exercise and category names, and the picker searches English only.
- **Layout:** tables overflow their card at 1280 px (relationships, programs list, nutrition plans). The delete button is cut off.
- **Accessibility:** the program and nutrition builder fields have no accessible labels.
- **Data checks:** there is no Atwater check on admin food entry or on coach nutrition kcal. A formula-like alias "=1+1" is accepted (exports already neutralise it).
- **Receipts:** receipt line descriptions are stored in English at issue time. They are an immutable snapshot.
- **Vouchers:** deactivating a voucher does not cancel checkouts that already reserved it.
- **Relationships:** unverified coaches are excluded from the assign picker (by design). An ended relationship still shows its services as "open" (display only; access needs an active relationship).
- **Audit:** audit detail keys (role, channel...) are shown as technical English keys on the audit and user pages.
- **QA data:** the QA trainee's subscriptions stack to 2028 because of repeated test purchases.

## Cleanup (via the UI)

| Record | Action |
|---|---|
| Vouchers QA-E2E-15MIN (#9), QA-E2E-50OFF (#10), QA-E2E-FREE100 (#11), QA-E2E-EN30 (#12) | Deactivated with reason "QA-E2E cleanup" |
| Plans QA-E2E Trainee Monthly (#7), QA-E2E Coach Monthly (#8), QA-E2E Workout Coaching (#9) | Deactivated |
| Food #7861 QA-E2E Test Bread (and its alias) | Deleted; existing log entries keep their snapshot |
| Coach #8 QA-E2E Coach Two | Account deleted (de-identified) |
| Exercise #476 QA-E2E Bench Variation | Unpublished (no hard delete by design) |
| Nutrition plan #1 | Deleted during the coach module |
| Coach price, relationship, exercise request | Removed, ended or rejected during their modules |
| Assignment #2 and program #2 (coach) | **Pending:** coach-only actions; need a coach sign-in |

**Immutable or kept by design:**

- **Payments:** #5-#12, with their receipts OMR-2026-000002..000008, the partial refund on #8 and the void on #6.
- **Subscriptions** created by those payments and grants.
- **Audit log entries.**
- **Records kept as history:**
  - knowledge source #1 (retired);
  - user #9 `qa-e2e-reg-124955` (a registered trainee; nothing in the UI removes trainees);
  - coach #8 (a de-identified row);
  - workout session #1, measurements #1-#2 and food log #5;
  - schedule entries, including cancelled entry #2;
  - voucher redemptions.
- **Earlier scripted runs:** plans "E2E Monthly 1002xx-1013xx", vouchers `E2E*` and "E2E Second Trainee" users come from runs before this walkthrough. They were left as they are.

## Checks (run once at the end, `backend/`)

| Command | Result |
|---|---|
| `php artisan test` | **PASS**: 2249 tests, 24,765 assertions, 0 failures (276 s, SQLite in-memory) |
| `vendor/bin/pint --test` | First run: FAIL on `tests/Feature/LocalizationCompletenessTest.php` (import order and spacing only). After `pint` on that file: **PASS**. That test was rerun: 9/9. |
| `vendor/bin/phpstan analyse` | **PASS**: 0 errors |

The PostgreSQL CHECK constraints are only exercised on the E2E database (bug 2), because SQLite tests cannot see them.
