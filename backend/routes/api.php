<?php

use App\Http\Controllers\Api\V1\Admin\ActivationBatchController as AdminActivationBatchController;
use App\Http\Controllers\Api\V1\Admin\ActivationCodeController as AdminActivationCodeController;
use App\Http\Controllers\Api\V1\Admin\ActivationRequestController as AdminActivationRequestController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\CoachPlanPriceController as AdminCoachPlanPriceController;
use App\Http\Controllers\Api\V1\Admin\DiscountController as AdminDiscountController;
use App\Http\Controllers\Api\V1\Admin\DiscountVoucherController as AdminDiscountVoucherController;
use App\Http\Controllers\Api\V1\Admin\ExerciseController as AdminExerciseController;
use App\Http\Controllers\Api\V1\Admin\ExerciseRequestController as AdminExerciseRequestController;
use App\Http\Controllers\Api\V1\Admin\FoodController as AdminFoodController;
use App\Http\Controllers\Api\V1\Admin\KnowledgeController as AdminKnowledgeController;
use App\Http\Controllers\Api\V1\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\V1\Admin\ReceiptController as AdminReceiptController;
use App\Http\Controllers\Api\V1\Admin\RelationshipController as AdminRelationshipController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionPlanController as AdminSubscriptionPlanController;
use App\Http\Controllers\Api\V1\Admin\UserActivationController as AdminUserActivationController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\UserSubscriptionController;
use App\Http\Controllers\Api\V1\Ai\AdoptionController as AiAdoptionController;
use App\Http\Controllers\Api\V1\Ai\ConversationController as AiConversationController;
use App\Http\Controllers\Api\V1\Ai\MessageController as AiMessageController;
use App\Http\Controllers\Api\V1\Ai\PlanRequestController as AiPlanRequestController;
use App\Http\Controllers\Api\V1\Ai\ReportController as AiReportController;
use App\Http\Controllers\Api\V1\Ai\SuggestionController as AiSuggestionController;
use App\Http\Controllers\Api\V1\Auth\AccountDeletionController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutAllController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\V1\Coach\ExerciseRequestController as CoachExerciseRequestController;
use App\Http\Controllers\Api\V1\Coach\RelationshipController as CoachRelationshipController;
use App\Http\Controllers\Api\V1\Coach\TraineeAchievementController as CoachTraineeAchievementController;
use App\Http\Controllers\Api\V1\Coach\TraineeAnalyticsController as CoachTraineeAnalyticsController;
use App\Http\Controllers\Api\V1\Coach\TraineeCardioController as CoachTraineeCardioController;
use App\Http\Controllers\Api\V1\Coach\TraineeController as CoachTraineeController;
use App\Http\Controllers\Api\V1\Coach\TraineeNutritionPlanController as CoachTraineeNutritionPlanController;
use App\Http\Controllers\Api\V1\Coach\TraineePersonalRecordController as CoachTraineePersonalRecordController;
use App\Http\Controllers\Api\V1\Coach\TraineeProgressController as CoachTraineeProgressController;
use App\Http\Controllers\Api\V1\Coach\TraineeScheduleController as CoachTraineeScheduleController;
use App\Http\Controllers\Api\V1\Coach\TraineeWorkoutController as CoachTraineeWorkoutController;
use App\Http\Controllers\Api\V1\Coach\WorkoutAssignmentController as CoachWorkoutAssignmentController;
use App\Http\Controllers\Api\V1\Coach\WorkoutProgramController as CoachWorkoutProgramController;
use App\Http\Controllers\Api\V1\Directory\CoachController as CoachDirectoryController;
use App\Http\Controllers\Api\V1\Directory\ExerciseCategoryController;
use App\Http\Controllers\Api\V1\Directory\ExerciseController as ExerciseDirectoryController;
use App\Http\Controllers\Api\V1\Directory\FoodController as FoodDirectoryController;
use App\Http\Controllers\Api\V1\Payments\ActivationCodeController;
use App\Http\Controllers\Api\V1\Payments\CheckoutController;
use App\Http\Controllers\Api\V1\Payments\DiscountController;
use App\Http\Controllers\Api\V1\Payments\MockPaymentController;
use App\Http\Controllers\Api\V1\Payments\PaymentController;
use App\Http\Controllers\Api\V1\Payments\ReceiptController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\Subscriptions\SubscriptionController;
use App\Http\Controllers\Api\V1\Trainee\AchievementController as TraineeAchievementController;
use App\Http\Controllers\Api\V1\Trainee\ActivationController as TraineeActivationController;
use App\Http\Controllers\Api\V1\Trainee\AnalyticsController as TraineeAnalyticsController;
use App\Http\Controllers\Api\V1\Trainee\CardioSessionController as TraineeCardioSessionController;
use App\Http\Controllers\Api\V1\Trainee\CoachServicePlanController as TraineeCoachServicePlanController;
use App\Http\Controllers\Api\V1\Trainee\CoachWorkspaceController as TraineeCoachWorkspaceController;
use App\Http\Controllers\Api\V1\Trainee\CustomExerciseController as TraineeCustomExerciseController;
use App\Http\Controllers\Api\V1\Trainee\FoodLogController as TraineeFoodLogController;
use App\Http\Controllers\Api\V1\Trainee\FoodParseController as TraineeFoodParseController;
use App\Http\Controllers\Api\V1\Trainee\NutritionDayController as TraineeNutritionDayController;
use App\Http\Controllers\Api\V1\Trainee\NutritionPlanController as TraineeNutritionPlanController;
use App\Http\Controllers\Api\V1\Trainee\PerformanceController as TraineePerformanceController;
use App\Http\Controllers\Api\V1\Trainee\PersonalRecordController as TraineePersonalRecordController;
use App\Http\Controllers\Api\V1\Trainee\ProgressController as TraineeProgressController;
use App\Http\Controllers\Api\V1\Trainee\RelationshipController as TraineeRelationshipController;
use App\Http\Controllers\Api\V1\Trainee\ScheduleController as TraineeScheduleController;
use App\Http\Controllers\Api\V1\Trainee\WaterController as TraineeWaterController;
use App\Http\Controllers\Api\V1\Trainee\WorkoutAssignmentController as TraineeWorkoutAssignmentController;
use App\Http\Controllers\Api\V1\Trainee\WorkoutProgramController as TraineeWorkoutProgramController;
use App\Http\Controllers\Api\V1\Trainee\WorkoutSessionController as TraineeWorkoutSessionController;
use App\Http\Middleware\AssignRequestId;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Public connectivity probe for the mobile app (before and after login) and platform health checks
    // No internals: a fixed body whose `service` marker lets the client tell this API apart
    // from a captive portal or another server that happens to answer with 200. The handler reads no data and runs
    // NO database query when CACHE_STORE is file/array/redis (`throttle:api` counts in the cache store only): it is
    // pinged every 10 minutes and a serverless database (Neon) must be able to sleep. With CACHE_STORE=database the
    // limiter would query the cache table, so keep the cache store off the database on such hosts (guard test:
    // HealthEndpointTest).
    // TrustHostsFromConfig exempts exactly GET/HEAD of this path from the host allow-list: keep the handler
    // free of URLs, input and extra middleware (guard test in ProductionHardeningTest).
    Route::middleware(['throttle:api'])->get('/health', function () {
        return response()
            ->json(['status' => 'ok', 'service' => 'one-more-rep', 'api' => 'v1'])
            ->header('Cache-Control', 'no-store');
    });

    // Public auth
    Route::middleware(['throttle:api', 'throttle:auth'])->post('/auth/login', [LoginController::class, 'store']);
    // Public trainee registration (owner decision G): per-IP, per-email and global limits live in the `register` limiter.
    Route::middleware(['throttle:api', 'throttle:register'])->post('/auth/register', [RegisterController::class, 'store']);
    Route::middleware(['throttle:api', 'throttle:password'])->post('/auth/forgot-password', [ForgotPasswordController::class, 'store']);
    Route::middleware(['throttle:api', 'throttle:password'])->post('/auth/reset-password', [ResetPasswordController::class, 'store']);
    // PUBLIC: opened from a mail client, so no bearer. The signature (valid/expired) and the constant-time hash check are done in the controller so an expired link renders a page.
    Route::middleware(['throttle:api'])->get('/auth/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->name('verification.verify');

    // Authenticated
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::get('/auth/me', [MeController::class, 'show']);
        Route::post('/auth/logout', [LogoutController::class, 'store']);
        Route::post('/auth/logout-all', [LogoutAllController::class, 'store']);
        // Account deletion stays open to every authenticated active role (no activation gate, no subscription middleware).
        Route::post('/auth/account/delete', [AccountDeletionController::class, 'store'])->middleware('throttle:account-deletion');
        Route::middleware(['throttle:verification'])->post('/auth/email/verification-notification', [EmailVerificationController::class, 'send']);
        Route::middleware(['throttle:code-verify'])->post('/auth/email/verify-code', [EmailVerificationController::class, 'verifyCode']);

        // Activation (owner decision H): open to an unactivated trainee (no `verified`, no `activated`).
        Route::middleware(['role:trainee'])->group(function () {
            Route::get('/activation', [TraineeActivationController::class, 'show']);
            Route::get('/activation/plans', [TraineeActivationController::class, 'plans']);
            Route::post('/activation/requests', [TraineeActivationController::class, 'store'])->middleware(['legacy:code_issuance', 'throttle:activation-requests']);
        });

        // Everything below is behind the strict activation gate (`activated`); coaches and admins are exempt.
        Route::middleware(['activated'])->group(function () {
            Route::get('/profile', [ProfileController::class, 'show']);
            Route::patch('/profile', [ProfileController::class, 'update']);

            // Non-sensitive coach directory (name, display name, bio only; no email).
            Route::get('/coaches', [CoachDirectoryController::class, 'index']);
            Route::get('/coaches/{coach}', [CoachDirectoryController::class, 'show']);

            // Catalog categories (read-only, every authenticated role).
            Route::get('/exercise-categories', [ExerciseCategoryController::class, 'index']);

            // Shared, authorization-scoped exercise library.
            Route::middleware(['role:coach,trainee'])->group(function () {
                Route::get('/exercises', [ExerciseDirectoryController::class, 'index']);
                Route::get('/exercises/{exercise}', [ExerciseDirectoryController::class, 'show']);
            });

            // Food database (read-only search): activated trainees, coaches and admins. No numbers are ever invented here.
            Route::middleware(['role:coach,trainee,super_admin', 'throttle:food-search'])->group(function () {
                Route::get('/foods', [FoodDirectoryController::class, 'index']);
                Route::get('/foods/picker', [FoodDirectoryController::class, 'picker']);
                Route::get('/foods/{food}', [FoodDirectoryController::class, 'show'])->whereNumber('food');
            });

            // Own subscription and the active plans of the caller's own account type only.
            Route::middleware(['role:coach,trainee'])->group(function () {
                Route::get('/subscription', [SubscriptionController::class, 'show']);
                Route::get('/subscription-plans', [SubscriptionController::class, 'plans']);
            });
        });

        // Redemption is open to an unactivated trainee (it is how they get activated) but needs a verified email.
        // Coaches pass the role gate but always get the generic 422 from the service.
        Route::middleware(['verified', 'role:coach,trainee'])->group(function () {
            Route::post('/activation-codes/redeem', [ActivationCodeController::class, 'redeem'])->middleware('throttle:activation-redeem');
        });

        // Online checkout. NOT behind `activated`: an unactivated trainee pays to activate, and polls the payment
        // until it is paid. NOT behind `subscription.active`: an expired user pays to renew. Own payments only (404 otherwise).
        Route::middleware(['verified', 'role:coach,trainee'])->group(function () {
            Route::post('/checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:checkout');
            Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout');
            Route::get('/payments/{payment}', [PaymentController::class, 'show'])->whereNumber('payment');
            Route::post('/payments/{payment}/cancel', [PaymentController::class, 'cancel'])->whereNumber('payment')->middleware('throttle:checkout');
            // Test mode only (404 unless PAYMENTS_GATEWAY=mock): completes the caller's own pending mock payment.
            Route::post('/payments/{payment}/mock/complete', [MockPaymentController::class, 'complete'])->whereNumber('payment')->middleware('throttle:mock-payments');
        });

        // Purchases (M5), email-verified like the other coach/trainee routes. Payment history before activation is blocked.
        Route::middleware(['verified', 'role:coach,trainee', 'activated'])->group(function () {
            // Purchases (M5). Deliberately NOT behind `subscription.active`: an expired user must be able
            // to pay or redeem a code to renew. Rows of other users are 404.
            Route::get('/payments', [PaymentController::class, 'index']);
            Route::post('/payments', [PaymentController::class, 'store'])->middleware(['legacy:manual_payments', 'throttle:payments']);
            Route::get('/payments/{payment}/evidence', [PaymentController::class, 'evidence'])->whereNumber('payment');
            Route::get('/receipts', [ReceiptController::class, 'index']);
            Route::get('/receipts/{receipt}', [ReceiptController::class, 'show'])->whereNumber('receipt');
        });

        Route::middleware(['verified', 'role:trainee', 'activated'])->get('/discounts', [DiscountController::class, 'index']);
    });

    // Subscription-protected writes carry `subscription.active:trainee|coach` (PRODUCT_DECISIONS_R1 #6, #7);
    // reads and trainee deletes stay open. docs/architecture/SUBSCRIPTIONS.md lists the matrix.

    // Trainee
    Route::middleware(['auth:sanctum', 'active', 'verified', 'throttle:api', 'role:trainee', 'activated'])->prefix('trainee')->group(function () {
        Route::get('/relationships', [TraineeRelationshipController::class, 'index']);
        Route::get('/relationships/{relationship}', [TraineeRelationshipController::class, 'show']);
        Route::get('/coaches/{coach}/workspace', [TraineeCoachWorkspaceController::class, 'show'])->whereNumber('coach');
        Route::get('/coaches/{coach}/service-plans', [TraineeCoachServicePlanController::class, 'index'])->whereNumber('coach');

        Route::get('/progress', [TraineeProgressController::class, 'index']);
        Route::post('/progress', [TraineeProgressController::class, 'store'])->middleware('subscription.active:trainee');
        Route::get('/progress/{measurement}', [TraineeProgressController::class, 'show']);
        Route::patch('/progress/{measurement}', [TraineeProgressController::class, 'update'])->middleware('subscription.active:trainee');
        Route::delete('/progress/{measurement}', [TraineeProgressController::class, 'destroy']);

        // Private manual exercises (independent workouts). Writes need the platform trainee subscription (#6).
        Route::get('/exercises/custom', [TraineeCustomExerciseController::class, 'index']);
        Route::post('/exercises/custom', [TraineeCustomExerciseController::class, 'store'])->middleware(['subscription.active:trainee', 'subscription.feature:workout', 'throttle:custom-exercises']);
        Route::patch('/exercises/custom/{id}', [TraineeCustomExerciseController::class, 'update'])->middleware(['subscription.active:trainee', 'subscription.feature:workout', 'throttle:custom-exercises'])->whereNumber('id');
        Route::delete('/exercises/custom/{id}', [TraineeCustomExerciseController::class, 'destroy'])->middleware('throttle:custom-exercises')->whereNumber('id');

        Route::get('/programs', [TraineeWorkoutProgramController::class, 'index']);
        Route::post('/programs', [TraineeWorkoutProgramController::class, 'store'])->middleware(['subscription.active:trainee', 'subscription.feature:workout', 'throttle:trainee-program-writes']);
        Route::get('/programs/{program}', [TraineeWorkoutProgramController::class, 'show']);
        Route::patch('/programs/{program}', [TraineeWorkoutProgramController::class, 'update'])->whereNumber('program')->middleware(['subscription.active:trainee', 'subscription.feature:workout', 'throttle:trainee-program-writes']);
        Route::delete('/programs/{program}', [TraineeWorkoutProgramController::class, 'destroy']);

        Route::get('/schedule', [TraineeScheduleController::class, 'index']);
        Route::post('/schedule/generate', [TraineeScheduleController::class, 'generate'])->middleware(['subscription.active:trainee', 'subscription.feature:workout', 'throttle:schedule-generate']);
        Route::post('/schedule/{entry}/cancel', [TraineeScheduleController::class, 'cancel'])->whereNumber('entry')->middleware(['subscription.active:trainee', 'subscription.feature:workout']);

        // Nutrition (M7). Create/update need the platform trainee subscription (#6); reads and deletes stay open.
        Route::get('/nutrition-plans', [TraineeNutritionPlanController::class, 'index']);
        Route::post('/nutrition-plans', [TraineeNutritionPlanController::class, 'store'])->middleware(['subscription.active:trainee', 'subscription.feature:nutrition', 'throttle:nutrition-writes']);
        Route::get('/nutrition-plans/{plan}', [TraineeNutritionPlanController::class, 'show'])->whereNumber('plan');
        Route::patch('/nutrition-plans/{plan}', [TraineeNutritionPlanController::class, 'update'])->whereNumber('plan')->middleware(['subscription.active:trainee', 'subscription.feature:nutrition', 'throttle:nutrition-writes']);
        Route::delete('/nutrition-plans/{plan}', [TraineeNutritionPlanController::class, 'destroy'])->whereNumber('plan')->middleware('throttle:nutrition-writes');

        // Food log (what the trainee ate). Writes need the platform trainee subscription with the nutrition feature; reads and deletes stay open.
        Route::get('/food-log', [TraineeFoodLogController::class, 'index']);
        Route::get('/food-log/summary', [TraineeFoodLogController::class, 'summary']);
        Route::post('/food-log', [TraineeFoodLogController::class, 'store'])->middleware(['subscription.active:trainee', 'subscription.feature:nutrition', 'throttle:food-log-writes']);
        Route::patch('/food-log/{entry}', [TraineeFoodLogController::class, 'update'])->whereNumber('entry')->middleware(['subscription.active:trainee', 'subscription.feature:nutrition', 'throttle:food-log-writes']);
        Route::delete('/food-log/{entry}', [TraineeFoodLogController::class, 'destroy'])->whereNumber('entry')->middleware('throttle:food-log-writes');

        // Nutrition day tracker: meal checklist (eaten/skipped) and water. Writes need the trainee subscription with the nutrition feature.
        $nutritionWrites = ['subscription.active:trainee', 'subscription.feature:nutrition'];
        Route::get('/nutrition/day', [TraineeNutritionDayController::class, 'show']);
        Route::put('/nutrition/meals/{meal}/status', [TraineeNutritionDayController::class, 'setStatus'])->whereNumber('meal')->middleware([...$nutritionWrites, 'throttle:nutrition-day-writes']);
        Route::delete('/nutrition/meals/{meal}/status', [TraineeNutritionDayController::class, 'undo'])->whereNumber('meal')->middleware('throttle:nutrition-day-writes');
        Route::get('/water', [TraineeWaterController::class, 'index']);
        Route::post('/water', [TraineeWaterController::class, 'store'])->middleware([...$nutritionWrites, 'throttle:water-writes']);
        Route::patch('/water/goal', [TraineeWaterController::class, 'goal'])->middleware([...$nutritionWrites, 'throttle:water-writes']);
        Route::delete('/water/{entry}', [TraineeWaterController::class, 'destroy'])->whereNumber('entry')->middleware('throttle:water-writes');

        // AI food description (Spartan AI): parse saves nothing; confirm is the only save and reuses the food-log write path.
        Route::post('/food-log/parse', [TraineeFoodParseController::class, 'parse'])->middleware([AssignRequestId::class, 'subscription.active:trainee', 'subscription.feature:nutrition', 'throttle:food-ai-parse']);
        Route::post('/food-log/confirm', [TraineeFoodParseController::class, 'confirm'])->middleware([AssignRequestId::class, 'subscription.active:trainee', 'subscription.feature:nutrition', 'throttle:food-log-writes']);

        Route::get('/assignments', [TraineeWorkoutAssignmentController::class, 'index']);
        Route::get('/assignments/{assignment}', [TraineeWorkoutAssignmentController::class, 'show']);

        Route::get('/sessions', [TraineeWorkoutSessionController::class, 'index']);
        Route::post('/sessions', [TraineeWorkoutSessionController::class, 'store'])->middleware(['subscription.active:trainee', 'throttle:trainee-session-writes']);
        Route::get('/sessions/{session}', [TraineeWorkoutSessionController::class, 'show']);
        Route::patch('/sessions/{session}', [TraineeWorkoutSessionController::class, 'update'])->middleware(['subscription.active:trainee', 'throttle:trainee-session-writes']);
        Route::delete('/sessions/{session}', [TraineeWorkoutSessionController::class, 'destroy'])->middleware('throttle:trainee-session-writes');

        Route::get('/cardio', [TraineeCardioSessionController::class, 'index']);
        Route::post('/cardio', [TraineeCardioSessionController::class, 'store'])->middleware('subscription.active:trainee');
        Route::get('/cardio/{cardio}', [TraineeCardioSessionController::class, 'show']);
        Route::patch('/cardio/{cardio}', [TraineeCardioSessionController::class, 'update'])->middleware('subscription.active:trainee');
        Route::delete('/cardio/{cardio}', [TraineeCardioSessionController::class, 'destroy']);

        Route::get('/personal-records', [TraineePersonalRecordController::class, 'index']);

        // Performance progress (owner decision J): read-only, owner-scoped, same-configuration comparisons.
        Route::get('/performance/summary', [TraineePerformanceController::class, 'summary']);
        Route::get('/performance/last', [TraineePerformanceController::class, 'last']);
        Route::get('/performance/exercises/{exercise}/history', [TraineePerformanceController::class, 'history'])->whereNumber('exercise');
        Route::get('/performance/exercises/{exercise}/progress', [TraineePerformanceController::class, 'progress'])->whereNumber('exercise');

        Route::get('/analytics', [TraineeAnalyticsController::class, 'show']);

        // Reads stay open after subscription expiry (PRODUCT_DECISIONS_R1 #6).
        Route::get('/achievements', [TraineeAchievementController::class, 'index']);
    });

    // Strict activation gate: `activated` is the last middleware of the group.
    // Spartan AI (P7-P9). Trainee only for Release 1.0 (coaches and admins get 403 from the role gate). Writes need the
    // platform trainee subscription (D-1); history reads and deletes stay open. Never trust client ids: every lookup is owner-scoped.
    Route::middleware(['auth:sanctum', 'active', 'verified', 'throttle:api', 'role:trainee', 'activated'])->prefix('ai')->group(function () {
        Route::get('/suggestions', [AiSuggestionController::class, 'index']);
        Route::get('/conversations', [AiConversationController::class, 'index']);
        Route::post('/conversations', [AiConversationController::class, 'store'])->middleware(['subscription.active:trainee', 'throttle:ai-conversations']);
        Route::get('/conversations/{conversation}', [AiConversationController::class, 'show'])->whereNumber('conversation');
        Route::delete('/conversations/{conversation}', [AiConversationController::class, 'destroy'])->whereNumber('conversation');
        Route::post('/conversations/{conversation}/messages', [AiMessageController::class, 'store'])->whereNumber('conversation')->middleware(['subscription.active:trainee', 'throttle:ai-messages']);
        // Asynchronous plan generation (queue worker). Reads and cancel stay open (no subscription gate), like history reads.
        Route::post('/plan-requests', [AiPlanRequestController::class, 'store'])->middleware(['subscription.active:trainee', 'throttle:ai-plan-requests']);
        Route::get('/plan-requests/{planRequest}', [AiPlanRequestController::class, 'show']);
        Route::post('/plan-requests/{planRequest}/cancel', [AiPlanRequestController::class, 'cancel']);
        Route::post('/messages/{message}/report', [AiReportController::class, 'store'])->whereNumber('message')->middleware('throttle:10,1');
        Route::post('/messages/{message}/adopt-workout', [AiAdoptionController::class, 'workout'])->whereNumber('message')->middleware(['subscription.active:trainee', 'subscription.feature:workout', 'throttle:trainee-program-writes']);
        Route::post('/messages/{message}/adopt-nutrition', [AiAdoptionController::class, 'nutrition'])->whereNumber('message')->middleware(['subscription.active:trainee', 'subscription.feature:nutrition', 'throttle:nutrition-writes']);
    });

    // Coach
    Route::middleware(['auth:sanctum', 'active', 'verified', 'throttle:api', 'role:coach'])->prefix('coach')->group(function () {
        Route::get('/trainees', [CoachTraineeController::class, 'index']);
        Route::get('/trainees/{trainee}', [CoachTraineeController::class, 'show']);
        Route::get('/trainees/{trainee}/progress', [CoachTraineeProgressController::class, 'index'])->middleware('coach.service:any');
        // coach.service runs before route model binding (bootstrap/app.php), so a coach without access
        // gets the same 403 for existing and missing measurement ids (D-1, QA run r1118 F-1).
        Route::get('/trainees/{trainee}/progress/{measurement}', [CoachTraineeProgressController::class, 'show'])->middleware('coach.service:any');
        Route::get('/trainees/{trainee}/workouts', [CoachTraineeWorkoutController::class, 'index'])->middleware('coach.service:workout');
        Route::get('/trainees/{trainee}/workouts/{session}', [CoachTraineeWorkoutController::class, 'show'])->middleware('coach.service:workout');
        Route::get('/trainees/{trainee}/cardio', [CoachTraineeCardioController::class, 'index'])->middleware('coach.service:workout');
        Route::get('/trainees/{trainee}/cardio/{cardio}', [CoachTraineeCardioController::class, 'show'])->middleware('coach.service:workout');
        Route::get('/trainees/{trainee}/analytics', [CoachTraineeAnalyticsController::class, 'show'])->middleware('coach.service:workout');
        Route::get('/trainees/{trainee}/achievements', [CoachTraineeAchievementController::class, 'show'])->middleware('coach.service:workout');
        Route::get('/trainees/{trainee}/personal-records', [CoachTraineePersonalRecordController::class, 'index'])->middleware('coach.service:workout');
        Route::get('/trainees/{trainee}/schedule', [CoachTraineeScheduleController::class, 'index'])->middleware('coach.service:workout');
        Route::post('/trainees/{trainee}/schedule/generate', [CoachTraineeScheduleController::class, 'generate'])->middleware(['coach.service:workout', 'subscription.active:coach', 'throttle:schedule-generate']);
        Route::post('/trainees/{trainee}/schedule/{entry}/cancel', [CoachTraineeScheduleController::class, 'cancel'])->whereNumber('entry')->middleware(['coach.service:workout', 'subscription.active:coach']);

        // Nutrition (M7): a live NUTRITION entitlement for reads; writes also need an active coach subscription.
        Route::get('/trainees/{trainee}/nutrition-plans', [CoachTraineeNutritionPlanController::class, 'index'])->middleware('coach.service:nutrition');
        Route::post('/trainees/{trainee}/nutrition-plans', [CoachTraineeNutritionPlanController::class, 'store'])->middleware(['coach.service:nutrition', 'subscription.active:coach', 'throttle:nutrition-writes']);
        Route::get('/trainees/{trainee}/nutrition-plans/{plan}', [CoachTraineeNutritionPlanController::class, 'show'])->whereNumber('plan')->middleware('coach.service:nutrition');
        Route::patch('/trainees/{trainee}/nutrition-plans/{plan}', [CoachTraineeNutritionPlanController::class, 'update'])->whereNumber('plan')->middleware(['coach.service:nutrition', 'subscription.active:coach', 'throttle:nutrition-writes']);
        Route::delete('/trainees/{trainee}/nutrition-plans/{plan}', [CoachTraineeNutritionPlanController::class, 'destroy'])->whereNumber('plan')->middleware(['coach.service:nutrition', 'subscription.active:coach', 'throttle:nutrition-writes']);
        Route::post('/trainees/{trainee}/nutrition-plans/{plan}/activate', [CoachTraineeNutritionPlanController::class, 'activate'])->whereNumber('plan')->middleware(['coach.service:nutrition', 'subscription.active:coach', 'throttle:nutrition-writes']);
        Route::post('/trainees/{trainee}/nutrition-plans/{plan}/deactivate', [CoachTraineeNutritionPlanController::class, 'deactivate'])->whereNumber('plan')->middleware(['coach.service:nutrition', 'subscription.active:coach', 'throttle:nutrition-writes']);

        Route::get('/programs', [CoachWorkoutProgramController::class, 'index']);
        Route::post('/programs', [CoachWorkoutProgramController::class, 'store'])->middleware('subscription.active:coach');
        Route::get('/programs/{program}', [CoachWorkoutProgramController::class, 'show']);
        Route::patch('/programs/{program}', [CoachWorkoutProgramController::class, 'update'])->middleware('subscription.active:coach');
        Route::delete('/programs/{program}', [CoachWorkoutProgramController::class, 'destroy'])->middleware('subscription.active:coach');
        Route::post('/programs/{program}/assignments', [CoachWorkoutProgramController::class, 'assign'])->middleware('subscription.active:coach');

        Route::get('/assignments', [CoachWorkoutAssignmentController::class, 'index']);
        Route::post('/assignments/{assignment}/end', [CoachWorkoutAssignmentController::class, 'end'])->middleware('subscription.active:coach');

        Route::get('/relationships', [CoachRelationshipController::class, 'indexRelationships']);

        Route::get('/exercise-requests', [CoachExerciseRequestController::class, 'index']);
        Route::post('/exercise-requests', [CoachExerciseRequestController::class, 'store'])->middleware(['subscription.active:coach', 'throttle:exercise-requests']);
        Route::get('/exercise-requests/{exerciseRequest}', [CoachExerciseRequestController::class, 'show'])->whereNumber('exerciseRequest');
    });

    // Admin
    Route::middleware(['auth:sanctum', 'active', 'verified', 'throttle:api', 'role:super_admin'])->prefix('admin')->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::post('/users/{user}/delete', [UserController::class, 'deleteAccount'])->middleware('throttle:account-deletion');
        Route::get('/exercises', [AdminExerciseController::class, 'index']);
        Route::post('/exercises', [AdminExerciseController::class, 'store']);
        Route::patch('/exercises/{exercise}', [AdminExerciseController::class, 'update']);
        Route::delete('/exercises/{exercise}', [AdminExerciseController::class, 'destroy']);
        // Food database management (audited; writes are rate limited).
        Route::get('/foods', [AdminFoodController::class, 'index']);
        Route::get('/foods/{food}', [AdminFoodController::class, 'show'])->whereNumber('food');
        Route::middleware('throttle:food-admin-writes')->group(function () {
            Route::post('/foods', [AdminFoodController::class, 'store']);
            Route::patch('/foods/{food}', [AdminFoodController::class, 'update'])->whereNumber('food');
            Route::delete('/foods/{food}', [AdminFoodController::class, 'destroy'])->whereNumber('food');
            Route::post('/foods/{food}/review', [AdminFoodController::class, 'review'])->whereNumber('food');
            Route::post('/foods/{food}/aliases', [AdminFoodController::class, 'storeAlias'])->whereNumber('food');
            Route::delete('/foods/{food}/aliases/{alias}', [AdminFoodController::class, 'destroyAlias'])->whereNumber(['food', 'alias']);
            Route::post('/foods/{food}/aliases/{alias}/approve', [AdminFoodController::class, 'approveAlias'])->whereNumber(['food', 'alias']);
            Route::post('/food-aliases/approve', [AdminFoodController::class, 'approveAliases']);
            Route::post('/foods/{food}/portions', [AdminFoodController::class, 'storePortion'])->whereNumber('food');
            Route::patch('/foods/{food}/portions/{portion}', [AdminFoodController::class, 'updatePortion'])->whereNumber(['food', 'portion']);
            Route::delete('/foods/{food}/portions/{portion}', [AdminFoodController::class, 'destroyPortion'])->whereNumber(['food', 'portion']);
            Route::put('/foods/{food}/ingredients', [AdminFoodController::class, 'setIngredients'])->whereNumber('food');
        });
        // Nutrition Knowledge Base (RAG): sources, document versions, review/indexing, retrieval test (audited, rate limited).
        Route::get('/knowledge/sources', [AdminKnowledgeController::class, 'index']);
        Route::get('/knowledge/sources/{source}', [AdminKnowledgeController::class, 'show'])->whereNumber('source');
        Route::get('/knowledge/documents/{document}', [AdminKnowledgeController::class, 'document'])->whereNumber('document');
        Route::get('/knowledge/documents/{document}/chunks', [AdminKnowledgeController::class, 'chunks'])->whereNumber('document');
        Route::middleware('throttle:knowledge-admin-writes')->group(function () {
            Route::post('/knowledge/sources', [AdminKnowledgeController::class, 'store']);
            Route::patch('/knowledge/sources/{source}', [AdminKnowledgeController::class, 'update'])->whereNumber('source');
            Route::delete('/knowledge/sources/{source}', [AdminKnowledgeController::class, 'destroy'])->whereNumber('source');
            Route::post('/knowledge/sources/{source}/approve', [AdminKnowledgeController::class, 'approve'])->whereNumber('source');
            Route::post('/knowledge/sources/{source}/retire', [AdminKnowledgeController::class, 'retire'])->whereNumber('source');
            Route::post('/knowledge/sources/{source}/documents', [AdminKnowledgeController::class, 'upload'])->whereNumber('source');
            Route::post('/knowledge/documents/{document}/approve', [AdminKnowledgeController::class, 'approveDocument'])->whereNumber('document');
            Route::post('/knowledge/documents/{document}/reject', [AdminKnowledgeController::class, 'rejectDocument'])->whereNumber('document');
            Route::post('/knowledge/documents/{document}/reindex', [AdminKnowledgeController::class, 'reindexDocument'])->whereNumber('document');
        });
        Route::post('/knowledge/search', [AdminKnowledgeController::class, 'search'])->middleware('throttle:knowledge-admin-search');
        Route::get('/audit-logs', [AuditLogController::class, 'index']);

        Route::get('/exercise-requests', [AdminExerciseRequestController::class, 'index']);
        Route::get('/exercise-requests/{exerciseRequest}', [AdminExerciseRequestController::class, 'show'])->whereNumber('exerciseRequest');
        Route::post('/exercise-requests/{exerciseRequest}/approve', [AdminExerciseRequestController::class, 'approve'])->whereNumber('exerciseRequest');
        Route::post('/exercise-requests/{exerciseRequest}/reject', [AdminExerciseRequestController::class, 'reject'])->whereNumber('exerciseRequest');

        Route::get('/relationships', [AdminRelationshipController::class, 'index']);
        Route::post('/relationships', [AdminRelationshipController::class, 'store']);
        Route::post('/relationships/{relationship}/end', [AdminRelationshipController::class, 'end']);
        Route::post('/relationships/{relationship}/services', [AdminRelationshipController::class, 'grantService'])->whereNumber('relationship');
        Route::post('/relationship-services/{entitlement}/revoke', [AdminRelationshipController::class, 'revokeService'])->whereNumber('entitlement');
        Route::post('/relationship-services/{entitlement}/extend', [AdminRelationshipController::class, 'extendService'])->whereNumber('entitlement');
        Route::post('/relationships/{relationship}/reject', [AdminRelationshipController::class, 'reject']);

        // No delete: plans are deactivated, never removed (history keeps its snapshot).
        Route::get('/subscription-plans', [AdminSubscriptionPlanController::class, 'index']);
        Route::post('/subscription-plans', [AdminSubscriptionPlanController::class, 'store']);
        Route::get('/subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'show'])->whereNumber('plan');
        Route::patch('/subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'update'])->whereNumber('plan');
        Route::get('/subscription-plans/{plan}/batches', [AdminSubscriptionPlanController::class, 'batches'])->whereNumber('plan');
        Route::get('/subscription-plans/{plan}/redemptions', [AdminSubscriptionPlanController::class, 'redemptions'])->whereNumber('plan');
        Route::get('/subscription-plans/{plan}/subscriptions', [AdminSubscriptionPlanController::class, 'subscriptions'])->whereNumber('plan');
        Route::post('/subscription-plans/{plan}/activate', [AdminSubscriptionPlanController::class, 'activate'])->whereNumber('plan');
        Route::post('/subscription-plans/{plan}/deactivate', [AdminSubscriptionPlanController::class, 'deactivate'])->whereNumber('plan');

        Route::get('/users/{user}/subscriptions', [UserSubscriptionController::class, 'index'])->whereNumber('user');
        Route::post('/users/{user}/subscriptions', [UserSubscriptionController::class, 'grant'])->whereNumber('user');
        Route::post('/subscriptions/{subscription}/cancel', [UserSubscriptionController::class, 'cancel'])->whereNumber('subscription');

        // Payments, discounts, receipts and activation codes (M5). Receipts are never edited or deleted.
        Route::get('/payments', [AdminPaymentController::class, 'index']);
        Route::get('/payments/{payment}', [AdminPaymentController::class, 'show'])->whereNumber('payment');
        Route::get('/payments/{payment}/evidence', [AdminPaymentController::class, 'evidence'])->whereNumber('payment');
        Route::post('/payments/{payment}/approve', [AdminPaymentController::class, 'approve'])->whereNumber('payment');
        Route::post('/payments/{payment}/reject', [AdminPaymentController::class, 'reject'])->whereNumber('payment');
        Route::get('/payments/{payment}/refunds', [AdminPaymentController::class, 'refunds'])->whereNumber('payment');
        Route::post('/payments/{payment}/refunds', [AdminPaymentController::class, 'refund'])->whereNumber('payment');
        Route::post('/payments/{payment}/refunds/{refund}/resolve', [AdminPaymentController::class, 'resolveRefund'])->whereNumber(['payment', 'refund']);

        Route::get('/discounts', [AdminDiscountController::class, 'index']);
        Route::post('/discounts', [AdminDiscountController::class, 'store']);
        Route::post('/discounts/{discount}/revoke', [AdminDiscountController::class, 'revoke'])->whereNumber('discount');

        // Code-based percentage vouchers (payment migration). Super admin only; every write is audited.
        Route::get('/discount-vouchers', [AdminDiscountVoucherController::class, 'index']);
        Route::post('/discount-vouchers', [AdminDiscountVoucherController::class, 'store']);
        Route::get('/discount-vouchers/{voucher}', [AdminDiscountVoucherController::class, 'show'])->whereNumber('voucher');
        Route::patch('/discount-vouchers/{voucher}', [AdminDiscountVoucherController::class, 'update'])->whereNumber('voucher');
        Route::post('/discount-vouchers/{voucher}/activate', [AdminDiscountVoucherController::class, 'activate'])->whereNumber('voucher');
        Route::post('/discount-vouchers/{voucher}/deactivate', [AdminDiscountVoucherController::class, 'deactivate'])->whereNumber('voucher');
        Route::get('/discount-vouchers/{voucher}/redemptions', [AdminDiscountVoucherController::class, 'redemptions'])->whereNumber('voucher');

        Route::get('/receipts', [AdminReceiptController::class, 'index']);
        Route::get('/receipts/{receipt}', [AdminReceiptController::class, 'show'])->whereNumber('receipt');
        Route::post('/receipts/{receipt}/void', [AdminReceiptController::class, 'void'])->whereNumber('receipt');

        Route::get('/activation-codes', [AdminActivationCodeController::class, 'index']);
        Route::post('/activation-codes', [AdminActivationCodeController::class, 'store'])->middleware('legacy:code_issuance');

        // Plan-based batch codes (docs/architecture/PLAN_CODES.md): generation, reveal/export of UNUSED codes, bulk revoke.
        Route::get('/activation-batches', [AdminActivationBatchController::class, 'index']);
        Route::post('/activation-batches', [AdminActivationBatchController::class, 'store'])->middleware(['legacy:code_issuance', 'throttle:code-generation']);
        Route::get('/activation-batches/{batch}', [AdminActivationBatchController::class, 'show'])->whereNumber('batch');
        Route::get('/activation-codes/export', [AdminActivationCodeController::class, 'export'])->middleware('throttle:code-export');
        Route::post('/activation-codes/bulk-revoke', [AdminActivationCodeController::class, 'bulkRevoke'])->middleware('throttle:code-bulk-revoke');
        Route::post('/activation-codes/{code}/reveal', [AdminActivationCodeController::class, 'reveal'])->whereNumber('code')->middleware('throttle:code-reveal');

        // Activation requests, per-user activation and coach-specific plan prices (owner decisions H and I).
        Route::get('/activation-requests', [AdminActivationRequestController::class, 'index']);
        Route::post('/activation-requests/{activationRequest}/cancel', [AdminActivationRequestController::class, 'cancel'])->whereNumber('activationRequest');
        Route::get('/users/{user}/activation', [AdminUserActivationController::class, 'show'])->whereNumber('user');
        Route::post('/users/{user}/activate', [AdminUserActivationController::class, 'activate'])->whereNumber('user');
        Route::get('/coach-plan-prices', [AdminCoachPlanPriceController::class, 'index']);
        Route::post('/coach-plan-prices', [AdminCoachPlanPriceController::class, 'store']);
        Route::post('/coach-plan-prices/{price}/deactivate', [AdminCoachPlanPriceController::class, 'deactivate'])->whereNumber('price');
        Route::post('/activation-codes/{code}/revoke', [AdminActivationCodeController::class, 'revoke'])->whereNumber('code');
        Route::post('/activation-codes/{code}/reissue', [AdminActivationCodeController::class, 'reissue'])->whereNumber('code');
    });
});
