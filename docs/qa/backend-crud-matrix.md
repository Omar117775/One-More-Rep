# Backend CRUD and Authorization Matrix

Status: 2026-12-03, branch `staging`. This matrix covers 373 routes (`php artisan route:list --except-vendor`): 214 `api/v1` routes and 127 Blade dashboard routes (98 admin, 29 coach). The remaining routes are auth, legal, locale and the mock pay page.

## How the matrix is enforced

| Layer | What it proves | Test |
|---|---|---|
| Role gate, API | Every `api/v1` route × {guest, trainee, coach, coach without a service, super_admin}. The route list is generated from `Route::getRoutes()`, and an unclassified new route fails the test. | `Journeys/J13AuthorizationMatrixTest` |
| Role gate, web | Every `/admin/*` and `/coach/*` Blade route carries `auth` and `role:<prefix role>`. Every parameterless GET page returns guest→`/login`, the wrong role→403, the right role→200/302. | `WebDashboardRoleMatrixTest` **(new)** |
| Role gate before binding | A wrong role gets 403 before route-model binding, so an id's existence can't be probed through the error. | `Journeys/RoleGateBeforeBindingTest` |
| Object ownership, API | Trainee A's records can't be read, changed or deleted by trainee B, an unassigned coach, a coach whose link ended, or another coach. A keeps full CRUD on them. Foreign ids from trainee B and from another coach must return exactly 404 (no existence oracle), and control writes show the intruder passes every subscription gate. | `CrudOwnershipMatrixTest` **(new)** plus the per-resource tests below |
| Numeric id oracle | A foreign id and a missing id return the same answer. | `P2BSecurityTest`, `AiHardeningTest::test_foreign_ids_are_indistinguishable_from_missing_ones_and_win_over_validation` |

Legend: **C/R/U/D** = create / read / update / delete. ✅ = allowed. ⛔ = denied (403 from the role gate; 404 for a foreign object). **own** = only the caller's own records. **assigned** = only trainees with an active link *and* a live service entitlement (workout or nutrition).

## API: trainee-owned resources

| Resource (route prefix) | Trainee (owner) | Other trainee | Coach | Super admin | Tests |
|---|---|---|---|---|---|
| Workout sessions `trainee/sessions` | CRUD own | ⛔ R/U/D, not listed | R only, **assigned**, only sessions of the coach's own programs (`coach/trainees/{t}/workouts`) | ⛔ (no private-record API) | `CrudOwnershipMatrixTest`, `WorkoutSessionTest`, `MultiCoachEntitlementsTest` |
| Cardio `trainee/cardio` | CRUD own | ⛔ | R, **assigned**, only cardio of the coach's programs | ⛔ | `CrudOwnershipMatrixTest`, `CardioSessionTest` |
| Body measurements `trainee/progress` (dated history) | CRUD own | ⛔ | R, **assigned** | ⛔ | `CrudOwnershipMatrixTest`, `ProgressRecordTest` |
| Own programs `trainee/programs` | CRUD own | ⛔ | ⛔ (trainee-own programs stay private) | ⛔ | `CrudOwnershipMatrixTest`, `TraineeOwnedProgramTest`, `WorkoutProgramOwnAuthorizationTest` |
| Assignments `trainee/assignments` | R own | ⛔ | Created and ended by the program's author coach | admin relationships only | `CrudOwnershipMatrixTest`, `CoachWebManagementTest` |
| Food log `trainee/food-log` | CRUD own (+ parse/confirm) | ⛔ | ⛔ (only the summary, through nutrition plans) | ⛔ | `CrudOwnershipMatrixTest`, `FoodLogTest`, `FoodAiParseTest` |
| Nutrition plans (own) `trainee/nutrition-plans` | CRUD own | ⛔ | ⛔ | ⛔ | `CrudOwnershipMatrixTest`, `NutritionPlanTest` |
| Nutrition plans (coach) `coach/trainees/{t}/nutrition-plans` | R through the trainee view | ⛔ | CRUD + activate/deactivate, **assigned** with nutrition entitlement | ⛔ | `CrudOwnershipMatrixTest`, `NutritionPlanTest`, `NutritionWebTest` |
| Custom exercises `trainee/exercises/custom` | CRUD own (D = archive) | ⛔ 404 | ⛔ 403, no oracle | ⛔ | `CrudOwnershipMatrixTest`, `CustomExerciseTest`, `CustomExerciseHardeningTest` |
| AI conversations, messages, plan requests `ai/*` | CRUD own | ⛔ identical 404 | ⛔ (role gate) | ⛔ | `CrudOwnershipMatrixTest`, `AiAssistantTest`, `AiPlanRequestTest`, `AiMessageReportTest` |
| Schedule `trainee/schedule` | R + generate/cancel own | ⛔ | R + generate/cancel, **assigned** | ⛔ | `ScheduleTest`, `CoachWebManagementTest::test_coach_cannot_view_or_cancel_schedule_of_others_trainees` |
| Profile `profile` | R/U own; a client-sent `role` is ignored | n/a | R/U own | R/U own | `ProfileTest`, `CrudOwnershipMatrixTest::test_trainee_cannot_read_coach_or_admin_resources_by_id` |
| Analytics / PRs / achievements | R own | ⛔ | R, **assigned** | ⛔ | `AnalyticsOverviewTest`, `PerformanceProgressTest`, `CrudOwnershipMatrixTest` |

## API: coach resources

| Resource | Coach (author) | Other coach | Trainee | Super admin | Tests |
|---|---|---|---|---|---|
| Programs `coach/programs` | CRUD own + assign to **assigned** trainees | ⛔ R/U/D/assign, not listed | ⛔ (role gate) | ⛔ API | `CrudOwnershipMatrixTest::test_coach_programs_are_private_to_their_author`, `CoachScopingHardeningTest`, `MultiCoachEntitlementsTest` |
| Trainee list/detail `coach/trainees` | R **assigned** only; ended/inactive links ⛔ | ⛔ | ⛔ | ⛔ | `AuthorizationTenantIsolationTest`, `CrudOwnershipMatrixTest`, `P0DashboardSecurityTest` |
| Exercise requests `coach/exercise-requests` | C/R own | ⛔ 404, scoped list | ⛔ | approve/reject | `ExerciseRequestWorkflowTest` |
| Relationships `coach/relationships` | R own | ⛔ | own view: `trainee/relationships` | CRUD (`admin/relationships`) | `RelationshipRequestTest`, `AdminRelationshipTest` |

## API: super-admin resources (role gate: only super_admin, J13)

| Resource | C | R | U | D / state change | Tests |
|---|---|---|---|---|---|
| Users `admin/users` | ✅ provision | ✅ | activate | delete account (audited) | `AccountProvisioningTest`, `AccountDeletionTest` |
| Exercises `admin/exercises` | ✅ | ✅ | ✅ | ✅ (FK-safe) | `AdminExerciseLibraryTest` |
| Foods, aliases, portions, ingredients `admin/foods` | ✅ | ✅ | ✅ | ✅ | `FoodAdminTest`, `FoodAliasReviewTest` |
| Subscription plans `admin/subscription-plans` | ✅ | ✅ | ✅ | activate/deactivate (no hard delete) | `SubscriptionPlanApiTest`, `SubscriptionAdminWebTest` |
| User subscriptions | grant | ✅ | n/a | cancel | `SubscriptionLifecycleTest`, `SubscriptionStackingCancellationTest` |
| Discount vouchers `admin/discount-vouchers` | ✅ (15–100%) | ✅ + redemptions | ✅ | activate/deactivate (audited) | `DiscountVoucherTest` |
| Legacy discounts / activation codes | retired 410 or history | ✅ | n/a | revoke | `LegacyRetirementTest`, `AdminActivationCodeTest` |
| Payments, refunds, receipts | n/a | ✅ | n/a | refund/resolve, receipt void | `PaymentRefundTest`, `AdminReceiptWebTest` |
| Coach plan prices | ✅ | ✅ | n/a | deactivate | `CoachPlanPricingTest` |
| Relationships, service entitlements | ✅ | ✅ | extend | end/reject/revoke | `AdminRelationshipTest`, `RelationshipApprovalTest` |
| Knowledge sources/documents | ✅ | ✅ | ✅ | ✅ / approve / retire | `KnowledgeAdminTest`, `KnowledgeHardeningTest` |
| Audit logs | n/a | ✅ | ⛔ (immutable) | ⛔ | `AdminOperationsWebTest` |

## API: payments (coach and trainee)

| Resource | Owner | Other user | Tests |
|---|---|---|---|
| Checkout / quote | C own; the server computes price, voucher and final amount; 100% voucher → `fully_discounted` | Idempotency key isolated per user | `CheckoutTest`, `ServicePlanPurchaseTest` |
| Payments `payments/{id}` (+ mock complete) | R own, cancel own | ⛔ 404 | `CheckoutTest::test_the_owner_polls_the_payment_even_before_activation_and_others_get_404`, `MockPaymentTest` |
| Receipts `receipts/{id}` | R own (immutable) | ⛔ | `CheckoutTest::test_receipts_of_other_users_are_not_visible` |
| Vouchers (trainee only) | apply at checkout | assigned-to-other looks unknown; rate limited | `DiscountVoucherTest` |

## Web dashboards

| Area | Gate | Object-level coverage |
|---|---|---|
| `/admin/*` (98 routes) | `auth` + `role:super_admin`, every route (`WebDashboardRoleMatrixTest`) | `AdminOperationsWebTest`, `AdminWebDeactivateRetireTest`, `SubscriptionAdminWebTest`, `AdminReceiptWebTest` |
| `/coach/*` (29 routes) | `auth` + `role:coach`, every route | `CoachWebIsolationTest`, `CoachWebManagementTest` (view/edit/delete/toggle another coach's program, end their assignment, schedule of others' trainees), `NutritionWebTest` |

## Gaps and notes

- **Super admin and private records:** by design, the super admin has no API to read a trainee's private training or nutrition records. Support access would need a new, audited endpoint, which is a product decision.
- **Programs with history:** `CrudOwnershipMatrixTest` doesn't assert deletion of a trainee-own program that already has logged sessions. That rule is covered by `TraineeOwnedProgramTest`.
- **Hosted smoke test** against `https://one-more-rep-psi.vercel.app` **passed on 2026-12-03** (read-only: health, validation-only calls, 401 without a token, guest redirects, security headers). See `docs/qa/e2e/HOSTED_SMOKE_20261203.md`.
