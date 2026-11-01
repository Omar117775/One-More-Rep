<?php

use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\ExerciseController as AdminExerciseController;
use App\Http\Controllers\Api\V1\Admin\ExerciseRequestController as AdminExerciseRequestController;
use App\Http\Controllers\Api\V1\Admin\RelationshipController as AdminRelationshipController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionPlanController as AdminSubscriptionPlanController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\UserSubscriptionController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\ForgotPasswordController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutAllController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\MeController;
use App\Http\Controllers\Api\V1\Auth\ResetPasswordController;
use App\Http\Controllers\Api\V1\Coach\ExerciseRequestController as CoachExerciseRequestController;
use App\Http\Controllers\Api\V1\Coach\RelationshipController as CoachRelationshipController;
use App\Http\Controllers\Api\V1\Coach\TraineeAnalyticsController as CoachTraineeAnalyticsController;
use App\Http\Controllers\Api\V1\Coach\TraineeCardioController as CoachTraineeCardioController;
use App\Http\Controllers\Api\V1\Coach\TraineeController as CoachTraineeController;
use App\Http\Controllers\Api\V1\Coach\TraineePersonalRecordController as CoachTraineePersonalRecordController;
use App\Http\Controllers\Api\V1\Coach\TraineeProgressController as CoachTraineeProgressController;
use App\Http\Controllers\Api\V1\Coach\TraineeScheduleController as CoachTraineeScheduleController;
use App\Http\Controllers\Api\V1\Coach\TraineeWorkoutController as CoachTraineeWorkoutController;
use App\Http\Controllers\Api\V1\Coach\WorkoutAssignmentController as CoachWorkoutAssignmentController;
use App\Http\Controllers\Api\V1\Coach\WorkoutProgramController as CoachWorkoutProgramController;
use App\Http\Controllers\Api\V1\Directory\CoachController as CoachDirectoryController;
use App\Http\Controllers\Api\V1\Directory\ExerciseController as ExerciseDirectoryController;
use App\Http\Controllers\Api\V1\Profile\ProfileController;
use App\Http\Controllers\Api\V1\Subscriptions\SubscriptionController;
use App\Http\Controllers\Api\V1\Trainee\AnalyticsController as TraineeAnalyticsController;
use App\Http\Controllers\Api\V1\Trainee\CardioSessionController as TraineeCardioSessionController;
use App\Http\Controllers\Api\V1\Trainee\PersonalRecordController as TraineePersonalRecordController;
use App\Http\Controllers\Api\V1\Trainee\ProgressController as TraineeProgressController;
use App\Http\Controllers\Api\V1\Trainee\RelationshipController as TraineeRelationshipController;
use App\Http\Controllers\Api\V1\Trainee\ScheduleController as TraineeScheduleController;
use App\Http\Controllers\Api\V1\Trainee\WorkoutAssignmentController as TraineeWorkoutAssignmentController;
use App\Http\Controllers\Api\V1\Trainee\WorkoutProgramController as TraineeWorkoutProgramController;
use App\Http\Controllers\Api\V1\Trainee\WorkoutSessionController as TraineeWorkoutSessionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::middleware(['throttle:api'])->get('/health', function () {
        return response()->json(['status' => 'ok']);
    });

    // Public auth
    Route::middleware(['throttle:api', 'throttle:auth'])->post('/auth/login', [LoginController::class, 'store']);
    Route::middleware(['throttle:api', 'throttle:password'])->post('/auth/forgot-password', [ForgotPasswordController::class, 'store']);
    Route::middleware(['throttle:api', 'throttle:password'])->post('/auth/reset-password', [ResetPasswordController::class, 'store']);
    Route::middleware(['auth:sanctum', 'signed', 'throttle:api'])->get('/auth/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->name('verification.verify');

    // Authenticated
    Route::middleware(['auth:sanctum', 'active', 'throttle:api'])->group(function () {
        Route::get('/auth/me', [MeController::class, 'show']);
        Route::post('/auth/logout', [LogoutController::class, 'store']);
        Route::post('/auth/logout-all', [LogoutAllController::class, 'store']);
        Route::middleware(['throttle:verification'])->post('/auth/email/verification-notification', [EmailVerificationController::class, 'send']);
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::patch('/profile', [ProfileController::class, 'update']);

        // Non-sensitive coach directory (name, display name, bio only; no email).
        Route::get('/coaches', [CoachDirectoryController::class, 'index']);
        Route::get('/coaches/{coach}', [CoachDirectoryController::class, 'show']);

        // Shared, authorization-scoped exercise library.
        Route::middleware(['role:coach,trainee'])->group(function () {
            Route::get('/exercises', [ExerciseDirectoryController::class, 'index']);
            Route::get('/exercises/{exercise}', [ExerciseDirectoryController::class, 'show']);
        });

        // Own subscription and the active plans of the caller's own account type only.
        Route::middleware(['role:coach,trainee'])->group(function () {
            Route::get('/subscription', [SubscriptionController::class, 'show']);
            Route::get('/subscription-plans', [SubscriptionController::class, 'plans']);
        });
    });

    // Subscription-protected writes carry `subscription.active:trainee|coach` (PRODUCT_DECISIONS_R1 #6, #7);
    // reads and trainee deletes stay open. docs/architecture/SUBSCRIPTIONS.md lists the matrix.

    // Trainee
    Route::middleware(['auth:sanctum', 'active', 'verified', 'throttle:api', 'role:trainee'])->prefix('trainee')->group(function () {
        Route::get('/relationships', [TraineeRelationshipController::class, 'index']);
        Route::get('/relationships/{relationship}', [TraineeRelationshipController::class, 'show']);

        Route::get('/progress', [TraineeProgressController::class, 'index']);
        Route::post('/progress', [TraineeProgressController::class, 'store'])->middleware('subscription.active:trainee');
        Route::get('/progress/{measurement}', [TraineeProgressController::class, 'show']);
        Route::patch('/progress/{measurement}', [TraineeProgressController::class, 'update'])->middleware('subscription.active:trainee');
        Route::delete('/progress/{measurement}', [TraineeProgressController::class, 'destroy']);

        Route::get('/programs', [TraineeWorkoutProgramController::class, 'index']);
        Route::post('/programs', [TraineeWorkoutProgramController::class, 'store'])->middleware('subscription.active:trainee');
        Route::get('/programs/{program}', [TraineeWorkoutProgramController::class, 'show']);
        Route::patch('/programs/{program}', [TraineeWorkoutProgramController::class, 'update'])->middleware('subscription.active:trainee');
        Route::delete('/programs/{program}', [TraineeWorkoutProgramController::class, 'destroy']);

        Route::get('/schedule', [TraineeScheduleController::class, 'index']);
        Route::post('/schedule/generate', [TraineeScheduleController::class, 'generate'])->middleware(['subscription.active:trainee', 'throttle:schedule-generate']);
        Route::post('/schedule/{entry}/cancel', [TraineeScheduleController::class, 'cancel'])->whereNumber('entry')->middleware('subscription.active:trainee');

        Route::get('/assignments', [TraineeWorkoutAssignmentController::class, 'index']);
        Route::get('/assignments/{assignment}', [TraineeWorkoutAssignmentController::class, 'show']);

        Route::get('/sessions', [TraineeWorkoutSessionController::class, 'index']);
        Route::post('/sessions', [TraineeWorkoutSessionController::class, 'store'])->middleware('subscription.active:trainee');
        Route::get('/sessions/{session}', [TraineeWorkoutSessionController::class, 'show']);
        Route::patch('/sessions/{session}', [TraineeWorkoutSessionController::class, 'update'])->middleware('subscription.active:trainee');
        Route::delete('/sessions/{session}', [TraineeWorkoutSessionController::class, 'destroy']);

        Route::get('/cardio', [TraineeCardioSessionController::class, 'index']);
        Route::post('/cardio', [TraineeCardioSessionController::class, 'store'])->middleware('subscription.active:trainee');
        Route::get('/cardio/{cardio}', [TraineeCardioSessionController::class, 'show']);
        Route::patch('/cardio/{cardio}', [TraineeCardioSessionController::class, 'update'])->middleware('subscription.active:trainee');
        Route::delete('/cardio/{cardio}', [TraineeCardioSessionController::class, 'destroy']);

        Route::get('/personal-records', [TraineePersonalRecordController::class, 'index']);

        Route::get('/analytics', [TraineeAnalyticsController::class, 'show']);
    });

    // Coach
    Route::middleware(['auth:sanctum', 'active', 'verified', 'throttle:api', 'role:coach'])->prefix('coach')->group(function () {
        Route::get('/trainees', [CoachTraineeController::class, 'index']);
        Route::get('/trainees/{trainee}', [CoachTraineeController::class, 'show']);
        Route::get('/trainees/{trainee}/progress', [CoachTraineeProgressController::class, 'index']);
        Route::get('/trainees/{trainee}/progress/{measurement}', [CoachTraineeProgressController::class, 'show']);
        Route::get('/trainees/{trainee}/workouts', [CoachTraineeWorkoutController::class, 'index']);
        Route::get('/trainees/{trainee}/workouts/{session}', [CoachTraineeWorkoutController::class, 'show']);
        Route::get('/trainees/{trainee}/cardio', [CoachTraineeCardioController::class, 'index']);
        Route::get('/trainees/{trainee}/cardio/{cardio}', [CoachTraineeCardioController::class, 'show']);
        Route::get('/trainees/{trainee}/analytics', [CoachTraineeAnalyticsController::class, 'show']);
        Route::get('/trainees/{trainee}/personal-records', [CoachTraineePersonalRecordController::class, 'index']);
        Route::get('/trainees/{trainee}/schedule', [CoachTraineeScheduleController::class, 'index']);
        Route::post('/trainees/{trainee}/schedule/generate', [CoachTraineeScheduleController::class, 'generate'])->middleware(['subscription.active:coach', 'throttle:schedule-generate']);
        Route::post('/trainees/{trainee}/schedule/{entry}/cancel', [CoachTraineeScheduleController::class, 'cancel'])->whereNumber('entry')->middleware('subscription.active:coach');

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
        Route::get('/exercises', [AdminExerciseController::class, 'index']);
        Route::post('/exercises', [AdminExerciseController::class, 'store']);
        Route::patch('/exercises/{exercise}', [AdminExerciseController::class, 'update']);
        Route::delete('/exercises/{exercise}', [AdminExerciseController::class, 'destroy']);
        Route::get('/audit-logs', [AuditLogController::class, 'index']);

        Route::get('/exercise-requests', [AdminExerciseRequestController::class, 'index']);
        Route::get('/exercise-requests/{exerciseRequest}', [AdminExerciseRequestController::class, 'show'])->whereNumber('exerciseRequest');
        Route::post('/exercise-requests/{exerciseRequest}/approve', [AdminExerciseRequestController::class, 'approve'])->whereNumber('exerciseRequest');
        Route::post('/exercise-requests/{exerciseRequest}/reject', [AdminExerciseRequestController::class, 'reject'])->whereNumber('exerciseRequest');

        Route::get('/relationships', [AdminRelationshipController::class, 'index']);
        Route::post('/relationships', [AdminRelationshipController::class, 'store']);
        Route::post('/relationships/{relationship}/end', [AdminRelationshipController::class, 'end']);
        Route::post('/relationships/{relationship}/reject', [AdminRelationshipController::class, 'reject']);

        // No delete: plans are deactivated, never removed (history keeps its snapshot).
        Route::get('/subscription-plans', [AdminSubscriptionPlanController::class, 'index']);
        Route::post('/subscription-plans', [AdminSubscriptionPlanController::class, 'store']);
        Route::get('/subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'show'])->whereNumber('plan');
        Route::patch('/subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'update'])->whereNumber('plan');
        Route::post('/subscription-plans/{plan}/activate', [AdminSubscriptionPlanController::class, 'activate'])->whereNumber('plan');
        Route::post('/subscription-plans/{plan}/deactivate', [AdminSubscriptionPlanController::class, 'deactivate'])->whereNumber('plan');

        Route::get('/users/{user}/subscriptions', [UserSubscriptionController::class, 'index'])->whereNumber('user');
        Route::post('/users/{user}/subscriptions', [UserSubscriptionController::class, 'grant'])->whereNumber('user');
        Route::post('/subscriptions/{subscription}/cancel', [UserSubscriptionController::class, 'cancel'])->whereNumber('subscription');
    });
});
