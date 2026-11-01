<?php

use App\Http\Controllers\Web\Admin\AdminDashboardController;
use App\Http\Controllers\Web\Admin\AdminExerciseRequestController;
use App\Http\Controllers\Web\Admin\AdminUserController;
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
    Route::post('/exercise-requests', [CoachExerciseRequestController::class, 'store'])->middleware('throttle:exercise-requests')->name('exercise-requests.store');
});

// Super Admin Web Dashboard
Route::middleware(['auth', 'web.verified', 'active', 'role:super_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/users', [AdminDashboardController::class, 'users'])->name('users');
    Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::post('/users/{id}/toggle-status', [AdminDashboardController::class, 'toggleUserStatus'])->name('users.toggle');
    Route::get('/exercise-requests', [AdminExerciseRequestController::class, 'index'])->name('exercise-requests');
    Route::post('/exercise-requests/{id}/approve', [AdminExerciseRequestController::class, 'approve'])->whereNumber('id')->name('exercise-requests.approve');
    Route::post('/exercise-requests/{id}/reject', [AdminExerciseRequestController::class, 'reject'])->whereNumber('id')->name('exercise-requests.reject');
    Route::get('/subscriptions', [AdminDashboardController::class, 'subscriptions'])->name('subscriptions');
    Route::get('/vouchers', [AdminDashboardController::class, 'vouchers'])->name('vouchers');
    Route::get('/payments', [AdminDashboardController::class, 'payments'])->name('payments');
});
