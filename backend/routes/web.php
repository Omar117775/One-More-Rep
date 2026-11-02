<?php

use App\Http\Controllers\Web\Admin\AdminActivationCodeController;
use App\Http\Controllers\Web\Admin\AdminAuditLogController;
use App\Http\Controllers\Web\Admin\AdminDashboardController;
use App\Http\Controllers\Web\Admin\AdminDiscountController;
use App\Http\Controllers\Web\Admin\AdminExerciseController;
use App\Http\Controllers\Web\Admin\AdminExerciseRequestController;
use App\Http\Controllers\Web\Admin\AdminPaymentController;
use App\Http\Controllers\Web\Admin\AdminReceiptController;
use App\Http\Controllers\Web\Admin\AdminRelationshipController;
use App\Http\Controllers\Web\Admin\AdminSubscriptionPlanController;
use App\Http\Controllers\Web\Admin\AdminUserController;
use App\Http\Controllers\Web\Admin\AdminUserSubscriptionController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\Coach\CoachDashboardController;
use App\Http\Controllers\Web\Coach\CoachExerciseRequestController;
use App\Http\Controllers\Web\PasswordResetController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — One More Rep Portal
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    return view('welcome');
});

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:password')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password')->name('password.update');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Coach Web Dashboard
Route::middleware(['auth', 'web.verified', 'active', 'role:coach'])->prefix('coach')->name('coach.')->group(function () {
    Route::get('/dashboard', [CoachDashboardController::class, 'index'])->name('dashboard');
    Route::get('/trainees', [CoachDashboardController::class, 'trainees'])->name('trainees');
    Route::get('/trainees/{id}', [CoachDashboardController::class, 'showTrainee'])->name('trainees.show');
    Route::get('/programs', [CoachDashboardController::class, 'programs'])->name('programs');
    Route::get('/exercises', [CoachDashboardController::class, 'exercises'])->name('exercises');
    Route::post('/exercise-requests', [CoachExerciseRequestController::class, 'store'])->middleware(['subscription.active:coach', 'throttle:exercise-requests'])->name('exercise-requests.store');
});

// Super Admin Web Dashboard
Route::middleware(['auth', 'web.verified', 'active', 'role:super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/users', [AdminDashboardController::class, 'users'])->name('users');
    Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::get('/users/{id}', [AdminUserController::class, 'show'])->whereNumber('id')->name('users.show');
    Route::post('/users/{id}/toggle-status', [AdminDashboardController::class, 'toggleUserStatus'])->name('users.toggle');
    Route::get('/exercise-requests', [AdminExerciseRequestController::class, 'index'])->name('exercise-requests');
    Route::post('/exercise-requests/{id}/approve', [AdminExerciseRequestController::class, 'approve'])->whereNumber('id')->name('exercise-requests.approve');
    Route::post('/exercise-requests/{id}/reject', [AdminExerciseRequestController::class, 'reject'])->whereNumber('id')->name('exercise-requests.reject');
    Route::get('/relationships', [AdminRelationshipController::class, 'index'])->name('relationships');
    Route::post('/relationships', [AdminRelationshipController::class, 'store'])->name('relationships.store');
    Route::post('/relationships/{id}/end', [AdminRelationshipController::class, 'end'])->whereNumber('id')->name('relationships.end');
    Route::get('/exercises', [AdminExerciseController::class, 'index'])->name('exercises');
    Route::get('/exercises/create', [AdminExerciseController::class, 'create'])->name('exercises.create');
    Route::post('/exercises', [AdminExerciseController::class, 'store'])->name('exercises.store');
    Route::get('/exercises/{id}/edit', [AdminExerciseController::class, 'edit'])->whereNumber('id')->name('exercises.edit');
    Route::put('/exercises/{id}', [AdminExerciseController::class, 'update'])->whereNumber('id')->name('exercises.update');
    Route::get('/audit', [AdminAuditLogController::class, 'index'])->name('audit');
    Route::get('/subscription-plans', [AdminSubscriptionPlanController::class, 'index'])->name('subscription-plans');
    Route::get('/subscription-plans/create', [AdminSubscriptionPlanController::class, 'create'])->name('subscription-plans.create');
    Route::post('/subscription-plans', [AdminSubscriptionPlanController::class, 'store'])->name('subscription-plans.store');
    Route::get('/subscription-plans/{id}/edit', [AdminSubscriptionPlanController::class, 'edit'])->whereNumber('id')->name('subscription-plans.edit');
    Route::put('/subscription-plans/{id}', [AdminSubscriptionPlanController::class, 'update'])->whereNumber('id')->name('subscription-plans.update');
    Route::post('/subscription-plans/{id}/activate', [AdminSubscriptionPlanController::class, 'activate'])->whereNumber('id')->name('subscription-plans.activate');
    Route::post('/subscription-plans/{id}/deactivate', [AdminSubscriptionPlanController::class, 'deactivate'])->whereNumber('id')->name('subscription-plans.deactivate');
    Route::post('/users/{id}/subscriptions', [AdminUserSubscriptionController::class, 'grant'])->whereNumber('id')->name('users.subscriptions.grant');
    Route::post('/subscriptions/{id}/cancel', [AdminUserSubscriptionController::class, 'cancel'])->whereNumber('id')->name('subscriptions.cancel');
    Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments');
    Route::get('/payments/{id}', [AdminPaymentController::class, 'show'])->whereNumber('id')->name('payments.show');
    Route::get('/payments/{id}/evidence', [AdminPaymentController::class, 'evidence'])->whereNumber('id')->name('payments.evidence');
    Route::post('/payments/{id}/approve', [AdminPaymentController::class, 'approve'])->whereNumber('id')->name('payments.approve');
    Route::post('/payments/{id}/reject', [AdminPaymentController::class, 'reject'])->whereNumber('id')->name('payments.reject');
    Route::get('/discounts', [AdminDiscountController::class, 'index'])->name('discounts');
    Route::post('/discounts', [AdminDiscountController::class, 'store'])->name('discounts.store');
    Route::post('/discounts/{id}/revoke', [AdminDiscountController::class, 'revoke'])->whereNumber('id')->name('discounts.revoke');
    Route::get('/receipts', [AdminReceiptController::class, 'index'])->name('receipts');
    Route::get('/receipts/{id}', [AdminReceiptController::class, 'show'])->whereNumber('id')->name('receipts.show');
    Route::post('/receipts/{id}/void', [AdminReceiptController::class, 'void'])->whereNumber('id')->name('receipts.void');
    Route::get('/activation-codes', [AdminActivationCodeController::class, 'index'])->name('activation-codes');
    Route::post('/activation-codes/{id}/revoke', [AdminActivationCodeController::class, 'revoke'])->whereNumber('id')->name('activation-codes.revoke');
    Route::post('/activation-codes/{id}/reissue', [AdminActivationCodeController::class, 'reissue'])->whereNumber('id')->name('activation-codes.reissue');
});
