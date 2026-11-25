# Commit plan for the hosting migration (approved by the owner; committed on `staging` 2026-11-25)

> **State 2026-11-25:** commits 1–5 are on `staging` and were pushed to `origin/staging` with the owner's approval (fast-forward, no force; `main` untouched): `bc3e49b`, `b9ad0cf`, `bd90f3d`, `06bd7c7` (commit 4) and the docs commit (commit 5). Commits 4 and 5 are listed at the end, under "After the three commits".

Render builds `backend/` from GitHub branch `staging`, so the hosted API can only run the current code after it is committed and pushed.
The owner approved these three commits and the push to `origin/staging` (never `main`, no force push) once the independent security review was clean: **PASS** 2026-11-25 (see `FREE_HOSTING_MIGRATION_REPORT.md` §9).
Secret scan of all candidate text files: **no secrets found** (patterns: Paymob/Stripe-style keys, APP_KEY base64, private keys, DB URLs with passwords, GitHub, AWS, Slack and Google tokens).
Already git-ignored: `.env*`, `backend/storage/**`, including the QA credential files and the token cache, plus `/releases/`, `/mobile/android/build/`, `/.claude/launch.json` and `*.dump`.

## Commit 1, backend + deploy (required for Render) (223 entries)

- `.gitignore`
- `backend/.dockerignore`
- `backend/.env.example`
- `backend/Dockerfile`
- `backend/app/Console/Commands/ExportFoodNamesCommand.php` (new)
- `backend/app/Console/Commands/ImportFoodArabicNamesCommand.php` (new)
- `backend/app/Enums/Enums/AuditAction.php`
- `backend/app/Exceptions/ApiErrorRenderer.php`
- `backend/app/Http/Controllers/Api/V1/Admin/PaymentController.php`
- `backend/app/Http/Controllers/Api/V1/Admin/UserController.php`
- `backend/app/Http/Controllers/Api/V1/Ai/PlanRequestController.php`
- `backend/app/Http/Controllers/Api/V1/Auth/AccountDeletionController.php`
- `backend/app/Http/Controllers/Api/V1/Auth/EmailVerificationController.php`
- `backend/app/Http/Controllers/Api/V1/Auth/ForgotPasswordController.php`
- `backend/app/Http/Controllers/Api/V1/Auth/LoginController.php`
- `backend/app/Http/Controllers/Api/V1/Auth/LogoutAllController.php`
- `backend/app/Http/Controllers/Api/V1/Auth/LogoutController.php`
- `backend/app/Http/Controllers/Api/V1/Auth/ResetPasswordController.php`
- `backend/app/Http/Controllers/Api/V1/Subscriptions/SubscriptionController.php`
- `backend/app/Http/Controllers/Api/V1/Trainee/CardioSessionController.php`
- `backend/app/Http/Controllers/Api/V1/Trainee/FoodLogController.php`
- `backend/app/Http/Controllers/Api/V1/Trainee/FoodParseController.php`
- `backend/app/Http/Controllers/Api/V1/Trainee/ProgressController.php`
- `backend/app/Http/Controllers/Web/AccountDeletionController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminActivationBatchController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminActivationCodeController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminActivationRequestController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminAuditLogController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminCoachPriceController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminDashboardController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminDiscountController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminDiscountVoucherController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminExerciseController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminExerciseRequestController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminFoodAliasController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminFoodController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminKnowledgeController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminPaymentController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminReceiptController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminRelationshipController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminSubscriptionPlanController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminUserActivationController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminUserController.php`
- `backend/app/Http/Controllers/Web/Admin/AdminUserSubscriptionController.php`
- `backend/app/Http/Controllers/Web/AuthController.php`
- `backend/app/Http/Controllers/Web/Coach/CoachExerciseRequestController.php`
- `backend/app/Http/Controllers/Web/Coach/CoachNutritionController.php`
- `backend/app/Http/Controllers/Web/Coach/CoachProgramController.php`
- `backend/app/Http/Controllers/Web/Coach/CoachSubscriptionController.php`
- `backend/app/Http/Controllers/Web/Coach/CoachTraineeScheduleController.php`
- `backend/app/Http/Controllers/Web/LocaleController.php` (new)
- `backend/app/Http/Controllers/Web/PasswordResetController.php`
- `backend/app/Http/Middleware/EnsureApiEmailIsVerified.php`
- `backend/app/Http/Middleware/EnsureLegacyFlowEnabled.php`
- `backend/app/Http/Middleware/EnsureSubscriptionActive.php`
- `backend/app/Http/Middleware/EnsureSubscriptionFeature.php`
- `backend/app/Http/Middleware/EnsureTraineeActivated.php`
- `backend/app/Http/Middleware/EnsureUserHasRole.php`
- `backend/app/Http/Middleware/EnsureUserIsActive.php`
- `backend/app/Http/Middleware/EnsureWebEmailIsVerified.php`
- `backend/app/Http/Middleware/SetApiLocale.php` (new)
- `backend/app/Http/Middleware/SetWebLocale.php` (new)
- `backend/app/Http/Middleware/TrustProxiesFromConfig.php`
- `backend/app/Http/Requests/Admin/StoreDiscountRequest.php`
- `backend/app/Http/Requests/Admin/StoreSubscriptionPlanRequest.php`
- `backend/app/Http/Requests/Admin/UpdateFoodRequest.php`
- `backend/app/Http/Requests/Admin/UpdateSubscriptionPlanRequest.php`
- `backend/app/Http/Requests/Admin/UploadKnowledgeDocumentRequest.php`
- `backend/app/Http/Requests/Ai/StoreMessageRequest.php`
- `backend/app/Http/Requests/AnalyticsOverviewRequest.php`
- `backend/app/Http/Requests/Auth/DeleteAccountRequest.php`
- `backend/app/Http/Requests/Coach/StoreWorkoutProgramRequest.php`
- `backend/app/Http/Requests/Coach/UpdateWorkoutProgramRequest.php`
- `backend/app/Http/Requests/Nutrition/StoreNutritionPlanRequest.php`
- `backend/app/Http/Requests/Nutrition/UpdateNutritionPlanRequest.php`
- `backend/app/Http/Requests/Trainee/GenerateScheduleRequest.php`
- `backend/app/Http/Requests/Trainee/OwnProgramExerciseRules.php`
- `backend/app/Http/Requests/Trainee/ScheduleRangeRequest.php`
- `backend/app/Http/Requests/Trainee/StoreBodyMeasurementRequest.php`
- `backend/app/Http/Requests/Trainee/StoreWorkoutSessionRequest.php`
- `backend/app/Http/Requests/Trainee/UpdateBodyMeasurementRequest.php`
- `backend/app/Http/Requests/Trainee/UpdateCardioSessionRequest.php`
- `backend/app/Http/Requests/Trainee/UpdateCustomExerciseRequest.php`
- `backend/app/Http/Requests/Trainee/UpdateWorkoutSessionRequest.php`
- `backend/app/Http/Resources/FoodLogEntryResource.php`
- `backend/app/Http/Resources/FoodResource.php`
- `backend/app/Models/Food.php`
- `backend/app/Models/FoodLogEntry.php`
- `backend/app/Models/FoodPortion.php`
- `backend/app/Providers/AppServiceProvider.php`
- `backend/app/Services/AI/ConversationService.php`
- `backend/app/Services/AI/FoodParse/FoodParseConfirmService.php`
- `backend/app/Services/AI/PlanAdoptionService.php`
- `backend/app/Services/AI/SpartanAssistant.php`
- `backend/app/Services/Account/AccountDeletionService.php`
- `backend/app/Services/Accounts/AccountProvisioningService.php`
- `backend/app/Services/Activation/ActivationService.php`
- `backend/app/Services/Knowledge/KnowledgeDocumentService.php`
- `backend/app/Services/Knowledge/KnowledgeSourceService.php`
- `backend/app/Services/Nutrition/Food/FoodArabicNameImporter.php` (new)
- `backend/app/Services/Nutrition/Food/FoodCatalogSnapshot.php` (new)
- `backend/app/Services/Nutrition/Food/FoodLogService.php`
- `backend/app/Services/Nutrition/Food/FoodService.php`
- `backend/app/Services/Nutrition/NutritionPlanService.php`
- `backend/app/Services/Payments/ActivationCodeBatchService.php`
- `backend/app/Services/Payments/ActivationCodeService.php`
- `backend/app/Services/Payments/CheckoutService.php`
- `backend/app/Services/Payments/DiscountService.php`
- `backend/app/Services/Payments/DiscountVoucherService.php`
- `backend/app/Services/Payments/PaymentService.php`
- `backend/app/Services/Payments/ReceiptService.php`
- `backend/app/Services/Payments/RefundService.php`
- `backend/app/Services/Performance/PerformanceProgressService.php`
- `backend/app/Services/Relationships/RelationshipService.php`
- `backend/app/Services/Subscriptions/CoachPlanPriceService.php`
- `backend/app/Services/Subscriptions/SubscriptionPlanService.php`
- `backend/app/Services/Subscriptions/SubscriptionService.php`
- `backend/app/Services/Training/CustomExerciseService.php`
- `backend/app/Services/Training/ExerciseRequestService.php`
- `backend/app/Services/Training/ExerciseService.php`
- `backend/app/Services/Training/PlannedCardioLinkService.php`
- `backend/app/Services/Training/ScheduleService.php`
- `backend/app/Services/Training/SetMetricValidator.php`
- `backend/app/Services/Training/WorkoutProgramService.php`
- `backend/app/Services/Training/WorkoutSessionService.php`
- `backend/app/Support/Catalog/FoodCategoryNames.php` (new)
- `backend/app/Support/Localization/` (new)
- `backend/bootstrap/app.php`
- `backend/config/app.php`
- `backend/config/filesystems.php`
- `backend/database/data/food_names_ar.csv` (new)
- `backend/database/data/food_portion_names_ar.csv` (new)
- `backend/docker/render-start.sh`
- `backend/lang/` (new)
- `backend/phpunit.integration.xml`
- `backend/phpunit.xml`
- `backend/resources/views/account/delete.blade.php`
- `backend/resources/views/account/deleted.blade.php`
- `backend/resources/views/account/layout.blade.php`
- `backend/resources/views/admin/activation-batches/index.blade.php`
- `backend/resources/views/admin/activation-batches/show.blade.php`
- `backend/resources/views/admin/activation-codes/index.blade.php`
- `backend/resources/views/admin/activation-codes/reveal.blade.php`
- `backend/resources/views/admin/activation-requests/index.blade.php`
- `backend/resources/views/admin/audit/index.blade.php`
- `backend/resources/views/admin/coach-prices/index.blade.php`
- `backend/resources/views/admin/dashboard.blade.php`
- `backend/resources/views/admin/discounts/index.blade.php`
- `backend/resources/views/admin/exercise-requests/index.blade.php`
- `backend/resources/views/admin/exercises/form.blade.php`
- `backend/resources/views/admin/exercises/index.blade.php`
- `backend/resources/views/admin/food-aliases/index.blade.php`
- `backend/resources/views/admin/foods/form.blade.php`
- `backend/resources/views/admin/foods/index.blade.php`
- `backend/resources/views/admin/foods/show.blade.php`
- `backend/resources/views/admin/knowledge/document.blade.php`
- `backend/resources/views/admin/knowledge/form.blade.php`
- `backend/resources/views/admin/knowledge/index.blade.php`
- `backend/resources/views/admin/knowledge/show.blade.php`
- `backend/resources/views/admin/nutrition/index.blade.php`
- `backend/resources/views/admin/nutrition/show.blade.php`
- `backend/resources/views/admin/partials/one-time-code.blade.php`
- `backend/resources/views/admin/payments/index.blade.php`
- `backend/resources/views/admin/payments/show.blade.php`
- `backend/resources/views/admin/receipts/index.blade.php`
- `backend/resources/views/admin/receipts/show.blade.php`
- `backend/resources/views/admin/relationships/index.blade.php`
- `backend/resources/views/admin/subscription-plans/form.blade.php`
- `backend/resources/views/admin/subscription-plans/index.blade.php`
- `backend/resources/views/admin/subscription-plans/show.blade.php`
- `backend/resources/views/admin/users/activation.blade.php`
- `backend/resources/views/admin/users/create.blade.php`
- `backend/resources/views/admin/users/index.blade.php`
- `backend/resources/views/admin/users/show.blade.php`
- `backend/resources/views/admin/vouchers/_fields.blade.php`
- `backend/resources/views/admin/vouchers/_state.blade.php`
- `backend/resources/views/admin/vouchers/create.blade.php`
- `backend/resources/views/admin/vouchers/index.blade.php`
- `backend/resources/views/admin/vouchers/show.blade.php`
- `backend/resources/views/auth/forgot-password.blade.php`
- `backend/resources/views/auth/login.blade.php`
- `backend/resources/views/auth/reset-password.blade.php`
- `backend/resources/views/coach/dashboard.blade.php`
- `backend/resources/views/coach/exercises/index.blade.php`
- `backend/resources/views/coach/nutrition/form.blade.php`
- `backend/resources/views/coach/nutrition/panel.blade.php`
- `backend/resources/views/coach/programs/form.blade.php`
- `backend/resources/views/coach/programs/index.blade.php`
- `backend/resources/views/coach/programs/show.blade.php`
- `backend/resources/views/coach/subscription/index.blade.php`
- `backend/resources/views/coach/trainees/index.blade.php`
- `backend/resources/views/coach/trainees/management.blade.php`
- `backend/resources/views/coach/trainees/show.blade.php`
- `backend/resources/views/errors/403.blade.php`
- `backend/resources/views/errors/404.blade.php`
- `backend/resources/views/errors/419.blade.php`
- `backend/resources/views/errors/429.blade.php`
- `backend/resources/views/errors/500.blade.php`
- `backend/resources/views/errors/layout.blade.php`
- `backend/resources/views/layouts/dashboard.blade.php`
- `backend/resources/views/layouts/standalone.blade.php`
- `backend/resources/views/pagination/dashboard.blade.php`
- `backend/resources/views/partials/locale-switcher.blade.php` (new)
- `backend/resources/views/partials/ui-shared.blade.php`
- `backend/resources/views/payments/paymob-return.blade.php`
- `backend/routes/web.php`
- `backend/tests/Feature/ActivationCodeRedeemTest.php`
- `backend/tests/Feature/DiscountVoucherTest.php`
- `backend/tests/Feature/ExerciseDetailContentTest.php`
- `backend/tests/Feature/FoodArabicNamesImportTest.php` (new)
- `backend/tests/Feature/FoodLogTest.php`
- `backend/tests/Feature/FoodReimportKeepsArabicNamesTest.php` (new)
- `backend/tests/Feature/KnowledgeAdminTest.php`
- `backend/tests/Feature/LocalizationApiTest.php` (new)
- `backend/tests/Feature/LocalizationCompletenessTest.php` (new)
- `backend/tests/Feature/LocalizationWebTest.php` (new)
- `backend/tests/Feature/P0DashboardSecurityTest.php`
- `backend/tests/Feature/ProductionHardeningTest.php`
- `backend/tests/Feature/ScheduleHardeningTest.php`
- `backend/tests/Integration/FoodArabicSearchPgTest.php` (new)
- `backend/tests/Visual/DashboardSnapshotTest.php`
- `deploy/local-staging/` (new)
- `render.yaml`

## Commit 2, mobile app (Flutter) (90 entries)

- `mobile/lib/components/common.dart`
- `mobile/lib/components/language_toggle_button.dart` (new)
- `mobile/lib/components/states.dart`
- `mobile/lib/core/api_client.dart`
- `mobile/lib/core/api_exception.dart`
- `mobile/lib/core/app_controller.dart`
- `mobile/lib/core/app_scope.dart`
- `mobile/lib/core/connectivity_service.dart`
- `mobile/lib/core/locale_store.dart`
- `mobile/lib/data/repositories/analytics_repository.dart`
- `mobile/lib/features/achievements/achievements_screen.dart`
- `mobile/lib/features/auth/auth_frame.dart`
- `mobile/lib/features/auth/forgot_password_screen.dart`
- `mobile/lib/features/auth/onboarding_screen.dart`
- `mobile/lib/features/auth/register_screen.dart`
- `mobile/lib/features/auth/sign_in_screen.dart`
- `mobile/lib/features/cardio/cardio_view_model.dart`
- `mobile/lib/features/coach/coach_workspace_screen.dart`
- `mobile/lib/features/food_log/food_amount_sheet.dart`
- `mobile/lib/features/food_log/food_log_models.dart`
- `mobile/lib/features/food_log/food_log_screen.dart`
- `mobile/lib/features/food_log/food_search_screen.dart`
- `mobile/lib/features/home/home_screen.dart`
- `mobile/lib/features/home/home_view_model.dart`
- `mobile/lib/features/nutrition/nutrition.dart`
- `mobile/lib/features/nutrition/nutrition_detail_screen.dart`
- `mobile/lib/features/nutrition/nutrition_screen.dart`
- `mobile/lib/features/nutrition/nutrition_ui.dart`
- `mobile/lib/features/profile/profile_screen.dart`
- `mobile/lib/features/progress/progress_view_model.dart`
- `mobile/lib/features/settings/settings_screen.dart`
- `mobile/lib/features/shell/spartan_ai_screen.dart`
- `mobile/lib/features/spartan_ai/ai_chat_widgets.dart`
- `mobile/lib/features/splash/splash_screen.dart`
- `mobile/lib/features/subscriptions/receipts_screen.dart`
- `mobile/lib/features/train/session_log_screen.dart`
- `mobile/lib/features/train/train_view_model.dart`
- `mobile/lib/localization/app_strings.dart`
- `mobile/lib/localization/builder_strings.dart`
- `mobile/lib/localization/connection_strings.dart`
- `mobile/lib/localization/count_strings.dart`
- `mobile/lib/localization/food_log_strings.dart`
- `mobile/lib/localization/onboarding_strings.dart`
- `mobile/lib/localization/performance_strings.dart`
- `mobile/lib/main.dart`
- `mobile/scripts/release/build-release.ps1`
- `mobile/test/account_features_test.dart`
- `mobile/test/achievements_test.dart`
- `mobile/test/activation_gate_test.dart`
- `mobile/test/analytics_window_timezone_test.dart` (new)
- `mobile/test/api_accept_language_test.dart` (new)
- `mobile/test/auth_flow_test.dart`
- `mobile/test/auth_gate_routes_test.dart`
- `mobile/test/coach_profile_home_test.dart`
- `mobile/test/connection_gate_test.dart`
- `mobile/test/connectivity_service_test.dart`
- `mobile/test/error_classification_test.dart`
- `mobile/test/exercise_detail_test.dart`
- `mobile/test/fakes.dart`
- `mobile/test/feature_screens_test.dart`
- `mobile/test/food_arabic_names_test.dart` (new)
- `mobile/test/food_log_repository_test.dart`
- `mobile/test/food_log_screens_test.dart`
- `mobile/test/form_validation_test.dart`
- `mobile/test/home_screen_test.dart`
- `mobile/test/independent_builder_test.dart`
- `mobile/test/language_toggle_test.dart` (new)
- `mobile/test/library_programs_test.dart`
- `mobile/test/locale_persistence_test.dart`
- `mobile/test/localization_completeness_test.dart` (new)
- `mobile/test/multi_coach_test.dart`
- `mobile/test/network_resilience_test.dart`
- `mobile/test/nutrition_test.dart`
- `mobile/test/onboarding_test.dart`
- `mobile/test/performance_test.dart`
- `mobile/test/plan_codes_test.dart`
- `mobile/test/progress_trends_test.dart`
- `mobile/test/qa_2026_11_23_fixes_test.dart` (new)
- `mobile/test/redesign_layout_test.dart`
- `mobile/test/release_foundation_test.dart`
- `mobile/test/rest_timer_session_test.dart`
- `mobile/test/rtl_localization_test.dart`
- `mobile/test/session_editing_test.dart`
- `mobile/test/shell_test.dart`
- `mobile/test/sign_in_screen_test.dart`
- `mobile/test/spartan_ai_plan_request_test.dart`
- `mobile/test/spartan_ai_test.dart`
- `mobile/test/subscriptions_test.dart`
- `mobile/test/training_test.dart`
- `mobile/test/workout_fixtures.dart`

## Commit 3, docs and reports (12 entries)

- `docs/architecture/FOOD_DATABASE.md`
- `docs/qa/deployment-release/CHECKPOINT.md` (new)
- `docs/qa/deployment-release/cloudflare-tunnel-setup.md` (new)
- `docs/qa/deployment-release/deployment-architecture.md` (new)
- `docs/qa/deployment-release/flutter-staging-build.md` (new)
- `docs/qa/deployment-release/free-hosting-alternatives.md` (new)
- `docs/qa/deployment-release/free-tier-limitations.md` (new)
- `docs/qa/deployment-release/ios-cloud-build-and-device-qa.md` (new)
- `docs/qa/deployment-release/ios-staging-release-report.md` (new)
- `docs/qa/deployment-release/local-staging-setup.md` (new)
- `docs/qa/deployment-release/testflight-checklist.md` (new)
- `reports/` (new)

## Optional, older QA evidence folders from earlier sessions (your call) (7 entries)

- `docs/qa/deployment-release/evidence/` (new)
- `docs/qa/evidence/` (new)
- `docs/qa/full-system/final-release-device-qa/` (new)
- `docs/qa/full-system/paymob-20261119/` (new)
- `docs/qa/full-system/remediation-20261118/` (new)
- `docs/qa/full-system/runs/PR-20261119-1826/evidence/` (new)
- `docs/qa/full-system/runs/QA-20261118-0215/evidence/` (new)

## Your own pre-existing uncommitted work: NOT staged by me (your decision) (3 entries)

- `backend/all_seeders.txt` (new)
- `backend/app/Console/Commands/CreateSuperAdminCommand.php`
- `backend/tests/Feature/CreateSuperAdminCommandTest.php` (new)

## Excluded: generated or large artifacts (5 entries)

- `docs/performance/data/` (new)
- `docs/qa/marketing-presentation/` (new)
- `docs/ui/compare/` (new)
- `docs/ui/snapshots/` (new)
- `marketing/` (new)

## Commands (branch `staging` only, never `main`)

```
git add -- <Commit 1 paths>   && git commit -m "feat: Arabic localization, QA fixes and Render free-hosting readiness"
git add -- <Commit 2 paths>   && git commit -m "feat(mobile): Arabic default, connectivity and QA fixes"
git add -- <Commit 3 paths>   && git commit -m "docs: QA reports and free hosting guides"
git push origin staging
```

## After the three commits: commits 4 and 5 (2026-11-25, committed and pushed)
Made while the push was blocked, then committed on 2026-11-25 as `06bd7c7` (commit 4) and the docs commit (commit 5), and pushed with the owner's approval. The owner's own files and the evidence folders listed above stay excluded (still uncommitted).

### Commit 4 `06bd7c7`, deploy-blocker fix (5 files; required before the Blueprint is applied)
- `backend/app/Http/Middleware/TrustHostsFromConfig.php`: only `GET`/`HEAD /api/v1/health` skips the `TRUSTED_HOSTS` allow-list. Render's health checker uses an internal Host, and Laravel resolves the Host on every request, so the health check got 400 and the deploy could never go live.
- `backend/tests/Feature/ProductionHardeningTest.php`: 3 tests (the probe passes for internal Hosts; everything else, including method overrides and near-miss paths, stays strict; the health route's middleware is pinned), plus a reset of the static trusted-host list in `tearDown`.
- `backend/routes/api.php`: comment only (why the health route must stay minimal, and that `throttle:api` needs the database).
- `backend/Dockerfile`: Apache prefork capped at 6 PHP processes (512 MB free instance) and `KeepAliveTimeout 2`.
- `render.yaml`: comment only; the header now points to `reports/FREE_HOSTING_SETUP_GUIDE.md`.

Message:
```
fix(deploy): Render health check passes the strict host list; prefork memory limits

Render's health checker calls the container by an internal Host (localhost:10000). Laravel's TrustProxies resolves
the Host on every request, so with TRUSTED_HOSTS set every health check got 400 and the first deploy could never go
live. Only GET/HEAD /api/v1/health (fixed body) now skips the allow-list; any other request with an unknown host
still gets 400. Three tests; independent security review PASS (low findings handled).

Apache prefork capped at 6 PHP processes for the 512 MB free instance (the stock 150 could get it OOM-killed);
KeepAliveTimeout 2 so idle connections don't hold the few workers.

Tests: php artisan test 2068/2068; ProductionHardeningTest 32/32 after the review follow-ups; Pint and PHPStan clean.
```

### Commit 5, docs (9 files)
- `reports/FREE_HOSTING_SETUP_GUIDE.md`, `reports/FREE_HOSTING_MIGRATION_REPORT.md`, `reports/HOSTING_MIGRATION_CHECKPOINT.md`, `reports/HOSTING_COMMIT_PLAN.md`
- `docs/qa/deployment-release/deployment-setup.md`, `docs/qa/deployment-release/deployment-architecture.md` (stale pre-review steps corrected: reuse the existing Neon project, no local APP_KEY, no re-seeding, migrations opt-in)
- `docs/operations/PRODUCTION_READINESS.md` (health-route exemption documented)
- `reports/ONE_MORE_REP_FULL_QA_REPORT.md` §14 and `reports/REMAINING_QA_COMPLETION_REPORT.md` §16 (status: not pushed yet; deploy-blocker fix; 2068/2068)

Message: `docs: hosting checkpoint, push step, env matrix and Build 9 runbook; correct stale deploy docs`

### Commands (branch `staging` only; never `main`; no force)
```
git -C D:\FitnessApp add -- backend/app/Http/Middleware/TrustHostsFromConfig.php backend/tests/Feature/ProductionHardeningTest.php backend/routes/api.php backend/Dockerfile render.yaml
git -C D:\FitnessApp commit -m "fix(deploy): Render health check passes the strict host list; prefork memory limits"
git -C D:\FitnessApp add -- reports/FREE_HOSTING_SETUP_GUIDE.md reports/FREE_HOSTING_MIGRATION_REPORT.md reports/HOSTING_MIGRATION_CHECKPOINT.md reports/HOSTING_COMMIT_PLAN.md docs/qa/deployment-release/deployment-setup.md docs/qa/deployment-release/deployment-architecture.md docs/operations/PRODUCTION_READINESS.md reports/ONE_MORE_REP_FULL_QA_REPORT.md reports/REMAINING_QA_COMPLETION_REPORT.md
git -C D:\FitnessApp commit -m "docs: hosting checkpoint, push step, env matrix and Build 9 runbook; correct stale deploy docs"
git -C D:\FitnessApp push origin staging
git -C D:\FitnessApp ls-remote origin refs/heads/staging refs/heads/main
```
Expected after the push: `origin/staging` = the new local `HEAD`, and `origin/main` unchanged (`2467b19`). When the agent commits, each staged diff is secret-scanned first, and the full message (with the attribution line) is used.