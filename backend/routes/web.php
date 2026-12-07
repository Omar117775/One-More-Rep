<?php

use App\Http\Controllers\Web\AccountDeletionController;
use App\Http\Controllers\Web\Admin\AdminActivationBatchController;
use App\Http\Controllers\Web\Admin\AdminActivationCodeController;
use App\Http\Controllers\Web\Admin\AdminActivationRequestController;
use App\Http\Controllers\Web\Admin\AdminAuditLogController;
use App\Http\Controllers\Web\Admin\AdminCoachPriceController;
use App\Http\Controllers\Web\Admin\AdminDashboardController;
use App\Http\Controllers\Web\Admin\AdminDiscountController;
use App\Http\Controllers\Web\Admin\AdminDiscountVoucherController;
use App\Http\Controllers\Web\Admin\AdminExerciseController;
use App\Http\Controllers\Web\Admin\AdminExerciseRequestController;
use App\Http\Controllers\Web\Admin\AdminFoodAliasController;
use App\Http\Controllers\Web\Admin\AdminFoodController;
use App\Http\Controllers\Web\Admin\AdminKnowledgeController;
use App\Http\Controllers\Web\Admin\AdminNutritionController;
use App\Http\Controllers\Web\Admin\AdminPaymentController;
use App\Http\Controllers\Web\Admin\AdminReceiptController;
use App\Http\Controllers\Web\Admin\AdminRelationshipController;
use App\Http\Controllers\Web\Admin\AdminSubscriptionPlanController;
use App\Http\Controllers\Web\Admin\AdminUserActivationController;
use App\Http\Controllers\Web\Admin\AdminUserController;
use App\Http\Controllers\Web\Admin\AdminUserSubscriptionController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\Coach\CoachDashboardController;
use App\Http\Controllers\Web\Coach\CoachExerciseRequestController;
use App\Http\Controllers\Web\Coach\CoachNutritionController;
use App\Http\Controllers\Web\Coach\CoachProgramController;
use App\Http\Controllers\Web\Coach\CoachSubscriptionController;
use App\Http\Controllers\Web\Coach\CoachTraineeScheduleController;
use App\Http\Controllers\Web\LegalController;
use App\Http\Controllers\Web\LocaleController;
use App\Http\Controllers\Web\MockPaymentPageController;
use App\Http\Controllers\Web\PasswordResetController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes — One More Rep Portal
|--------------------------------------------------------------------------
*/

// Home: guests go to the login page; a signed-in admin/coach is forwarded to their dashboard by the login action (a
// signed-in trainee gets the login page too, never a redirect back to "/" because the guest middleware sends them here).
Route::get('/', fn () => Auth::check()
    ? app(AuthController::class)->showLoginForm()
    : redirect()->route('login'));

// Language switch (cookie only; validated ar|en, redirects to the previous same-host page)
Route::post('/locale', [LocaleController::class, 'update'])->name('locale.update');

// Authentication
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgotForm'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLink'])->middleware('throttle:password')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password')->name('password.update');
});

// Public legal pages (store listings). No auth, no data.
Route::get('/privacy', [LegalController::class, 'privacy'])->name('legal.privacy');
Route::get('/terms', [LegalController::class, 'terms'])->name('legal.terms');

// Public account deletion (Google Play data-deletion URL). Not behind guest/auth; the POST verifies email + password itself.
Route::get('/account/delete', [AccountDeletionController::class, 'show'])->name('account.delete');
Route::post('/account/delete', [AccountDeletionController::class, 'destroy'])->middleware('throttle:account-deletion-web')->name('account.delete.destroy');
Route::get('/account/deleted', [AccountDeletionController::class, 'done'])->name('account.delete.done');

// Mock gateway hosted page (test mode only; 404 unless PAYMENTS_GATEWAY=mock). Signed, expiring URLs; no login.
Route::middleware(['signed', 'throttle:60,1'])->group(function () {
    Route::get('/payments/mock/{payment}', [MockPaymentPageController::class, 'show'])->whereNumber('payment')->name('payments.mock.show');
    Route::post('/payments/mock/{payment}/{outcome}', [MockPaymentPageController::class, 'complete'])->whereNumber('payment')->whereIn('outcome', ['success', 'decline'])->name('payments.mock.complete');
});

Route::post('/logout', [AuthController::class, 'logout'])->name('logout')->middleware('auth');

// Coach Web Dashboard
Route::middleware(['auth', 'web.verified', 'active', 'role:coach'])->prefix('coach')->name('coach.')->group(function () {
    Route::get('/dashboard', [CoachDashboardController::class, 'index'])->name('dashboard');
    Route::get('/trainees', [CoachDashboardController::class, 'trainees'])->name('trainees');
    Route::get('/trainees/{trainee}', [CoachDashboardController::class, 'showTrainee'])->whereNumber('trainee')->name('trainees.show');
    Route::get('/trainees/{trainee}/nutrition/create', [CoachNutritionController::class, 'create'])->whereNumber('trainee')->name('nutrition.create');
    Route::get('/trainees/{trainee}/nutrition/{plan}/edit', [CoachNutritionController::class, 'edit'])->whereNumber(['trainee', 'plan'])->name('nutrition.edit');
    Route::get('/foods/search', [CoachNutritionController::class, 'foods'])->middleware('throttle:food-search')->name('foods.search');
    Route::get('/programs', [CoachProgramController::class, 'index'])->name('programs');
    Route::get('/programs/create', [CoachProgramController::class, 'create'])->name('programs.create');
    Route::get('/programs/{id}', [CoachProgramController::class, 'show'])->whereNumber('id')->name('programs.show');
    Route::get('/programs/{id}/edit', [CoachProgramController::class, 'edit'])->whereNumber('id')->name('programs.edit');

    // Renewal stays open to an expired coach (NOT behind `subscription.active`), like the API payment routes.
    Route::get('/subscription', [CoachSubscriptionController::class, 'show'])->name('subscription');
    Route::post('/subscription/payments', [CoachSubscriptionController::class, 'storePayment'])->middleware(['legacy:manual_payments', 'throttle:payments'])->name('subscription.payments.store');
    // Online checkout (unavailable gateway: only a 100 % voucher activates).
    Route::post('/subscription/checkout', [CoachSubscriptionController::class, 'checkout'])->middleware('throttle:checkout')->name('subscription.checkout');
    Route::get('/subscription/checkout/{payment}', [CoachSubscriptionController::class, 'continueCheckout'])->whereNumber('payment')->name('subscription.checkout.continue');
    Route::post('/subscription/checkout/{payment}/cancel', [CoachSubscriptionController::class, 'cancelCheckout'])->middleware('throttle:checkout')->whereNumber('payment')->name('subscription.checkout.cancel');

    // Coach management writes: same `subscription.active:coach` enforcement as the API; reads stay open.
    Route::middleware(['subscription.active:coach', 'throttle:coach-web-writes'])->group(function () {
        Route::post('/programs', [CoachProgramController::class, 'store'])->name('programs.store');
        Route::put('/programs/{id}', [CoachProgramController::class, 'update'])->whereNumber('id')->name('programs.update');
        Route::delete('/programs/{id}', [CoachProgramController::class, 'destroy'])->whereNumber('id')->name('programs.destroy');
        Route::post('/programs/{id}/toggle-active', [CoachProgramController::class, 'toggleActive'])->whereNumber('id')->name('programs.toggle-active');
        Route::post('/trainees/{trainee}/nutrition', [CoachNutritionController::class, 'store'])->whereNumber('trainee')->middleware('throttle:nutrition-writes')->name('nutrition.store');
        Route::put('/trainees/{trainee}/nutrition/{plan}', [CoachNutritionController::class, 'update'])->whereNumber(['trainee', 'plan'])->middleware('throttle:nutrition-writes')->name('nutrition.update');
        Route::post('/trainees/{trainee}/nutrition/{plan}/activate', [CoachNutritionController::class, 'activate'])->whereNumber(['trainee', 'plan'])->middleware('throttle:nutrition-writes')->name('nutrition.activate');
        Route::post('/trainees/{trainee}/nutrition/{plan}/deactivate', [CoachNutritionController::class, 'deactivate'])->whereNumber(['trainee', 'plan'])->middleware('throttle:nutrition-writes')->name('nutrition.deactivate');
        Route::delete('/trainees/{trainee}/nutrition/{plan}', [CoachNutritionController::class, 'destroy'])->whereNumber(['trainee', 'plan'])->middleware('throttle:nutrition-writes')->name('nutrition.destroy');
        Route::post('/assignments', [CoachProgramController::class, 'assign'])->name('assignments.store');
        Route::post('/assignments/{id}/end', [CoachProgramController::class, 'endAssignment'])->whereNumber('id')->name('assignments.end');
        Route::post('/trainees/{trainee}/schedule/generate', [CoachTraineeScheduleController::class, 'generate'])->whereNumber('trainee')->middleware('throttle:schedule-generate')->name('trainees.schedule.generate');
        Route::post('/trainees/{trainee}/schedule/{entry}/cancel', [CoachTraineeScheduleController::class, 'cancel'])->whereNumber(['trainee', 'entry'])->name('trainees.schedule.cancel');
    });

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
    Route::post('/users/{id}/delete', [AdminDashboardController::class, 'deleteUser'])->whereNumber('id')->middleware('throttle:account-deletion')->name('users.delete');
    Route::get('/exercise-requests', [AdminExerciseRequestController::class, 'index'])->name('exercise-requests');
    Route::post('/exercise-requests/{id}/approve', [AdminExerciseRequestController::class, 'approve'])->whereNumber('id')->name('exercise-requests.approve');
    Route::post('/exercise-requests/{id}/reject', [AdminExerciseRequestController::class, 'reject'])->whereNumber('id')->name('exercise-requests.reject');
    Route::get('/relationships', [AdminRelationshipController::class, 'index'])->name('relationships');
    Route::post('/relationships', [AdminRelationshipController::class, 'store'])->name('relationships.store');
    Route::post('/relationships/{id}/end', [AdminRelationshipController::class, 'end'])->whereNumber('id')->name('relationships.end');
    Route::post('/relationships/{id}/services', [AdminRelationshipController::class, 'grantService'])->whereNumber('id')->name('relationships.services.grant');
    Route::post('/relationship-services/{id}/revoke', [AdminRelationshipController::class, 'revokeService'])->whereNumber('id')->name('relationships.services.revoke');
    Route::get('/exercises', [AdminExerciseController::class, 'index'])->name('exercises');
    Route::get('/exercises/create', [AdminExerciseController::class, 'create'])->name('exercises.create');
    Route::post('/exercises', [AdminExerciseController::class, 'store'])->name('exercises.store');
    Route::get('/exercises/{id}/edit', [AdminExerciseController::class, 'edit'])->whereNumber('id')->name('exercises.edit');
    Route::put('/exercises/{id}', [AdminExerciseController::class, 'update'])->whereNumber('id')->name('exercises.update');
    Route::post('/exercises/{id}/review', [AdminExerciseController::class, 'review'])->whereNumber('id')->name('exercises.review');
    Route::post('/exercises/{id}/review-arabic', [AdminExerciseController::class, 'reviewArabic'])->whereNumber('id')->name('exercises.review-arabic');
    Route::get('/knowledge', [AdminKnowledgeController::class, 'index'])->name('knowledge');
    Route::get('/knowledge/create', [AdminKnowledgeController::class, 'create'])->name('knowledge.create');
    Route::get('/knowledge/{id}', [AdminKnowledgeController::class, 'show'])->whereNumber('id')->name('knowledge.show');
    Route::get('/knowledge/documents/{id}', [AdminKnowledgeController::class, 'document'])->whereNumber('id')->name('knowledge.documents.show');
    Route::middleware('throttle:knowledge-admin-writes')->group(function () {
        Route::post('/knowledge', [AdminKnowledgeController::class, 'store'])->name('knowledge.store');
        Route::post('/knowledge/{id}/approve', [AdminKnowledgeController::class, 'approve'])->whereNumber('id')->name('knowledge.approve');
        Route::post('/knowledge/{id}/retire', [AdminKnowledgeController::class, 'retire'])->whereNumber('id')->name('knowledge.retire');
        Route::post('/knowledge/{id}/documents', [AdminKnowledgeController::class, 'upload'])->whereNumber('id')->name('knowledge.upload');
        Route::post('/knowledge/documents/{id}/approve', [AdminKnowledgeController::class, 'approveDocument'])->whereNumber('id')->name('knowledge.documents.approve');
        Route::post('/knowledge/documents/{id}/reject', [AdminKnowledgeController::class, 'rejectDocument'])->whereNumber('id')->name('knowledge.documents.reject');
        Route::post('/knowledge/documents/{id}/reindex', [AdminKnowledgeController::class, 'reindexDocument'])->whereNumber('id')->name('knowledge.documents.reindex');
    });
    Route::get('/foods', [AdminFoodController::class, 'index'])->name('foods');
    Route::get('/foods/create', [AdminFoodController::class, 'create'])->name('foods.create');
    Route::get('/foods/{id}', [AdminFoodController::class, 'show'])->whereNumber('id')->name('foods.show');
    Route::get('/food-aliases', [AdminFoodAliasController::class, 'index'])->name('food-aliases');
    Route::get('/foods/{id}/edit', [AdminFoodController::class, 'edit'])->whereNumber('id')->name('foods.edit');
    Route::middleware('throttle:food-admin-writes')->group(function () {
        Route::post('/foods', [AdminFoodController::class, 'store'])->name('foods.store');
        Route::put('/foods/{id}', [AdminFoodController::class, 'update'])->whereNumber('id')->name('foods.update');
        Route::delete('/foods/{id}', [AdminFoodController::class, 'destroy'])->whereNumber('id')->name('foods.destroy');
        Route::post('/foods/{id}/review', [AdminFoodController::class, 'review'])->whereNumber('id')->name('foods.review');
        Route::post('/foods/{id}/aliases', [AdminFoodController::class, 'storeAlias'])->whereNumber('id')->name('foods.aliases.store');
        Route::delete('/foods/{id}/aliases/{alias}', [AdminFoodController::class, 'destroyAlias'])->whereNumber(['id', 'alias'])->name('foods.aliases.destroy');
        Route::post('/foods/{id}/aliases/{alias}/approve', [AdminFoodController::class, 'approveAlias'])->whereNumber(['id', 'alias'])->name('foods.aliases.approve');
        Route::post('/food-aliases/approve', [AdminFoodAliasController::class, 'approve'])->name('food-aliases.approve');
        Route::post('/foods/{id}/portions', [AdminFoodController::class, 'storePortion'])->whereNumber('id')->name('foods.portions.store');
        Route::delete('/foods/{id}/portions/{portion}', [AdminFoodController::class, 'destroyPortion'])->whereNumber(['id', 'portion'])->name('foods.portions.destroy');
        Route::put('/foods/{id}/ingredients', [AdminFoodController::class, 'setIngredients'])->whereNumber('id')->name('foods.ingredients.update');
    });
    Route::get('/nutrition-plans', [AdminNutritionController::class, 'index'])->name('nutrition');
    Route::get('/nutrition-plans/{id}', [AdminNutritionController::class, 'show'])->whereNumber('id')->name('nutrition.show');
    Route::get('/audit', [AdminAuditLogController::class, 'index'])->name('audit');
    Route::get('/subscription-plans', [AdminSubscriptionPlanController::class, 'index'])->name('subscription-plans');
    Route::get('/subscription-plans/create', [AdminSubscriptionPlanController::class, 'create'])->name('subscription-plans.create');
    Route::post('/subscription-plans', [AdminSubscriptionPlanController::class, 'store'])->name('subscription-plans.store');
    Route::get('/subscription-plans/{id}', [AdminSubscriptionPlanController::class, 'show'])->whereNumber('id')->name('subscription-plans.show');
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
    Route::post('/payments/{id}/refunds', [AdminPaymentController::class, 'refund'])->whereNumber('id')->name('payments.refunds.store');
    Route::post('/payments/{id}/refunds/{refund}/resolve', [AdminPaymentController::class, 'resolveRefund'])->whereNumber(['id', 'refund'])->name('payments.refunds.resolve');
    Route::get('/discounts', [AdminDiscountController::class, 'index'])->name('discounts');
    Route::post('/discounts', [AdminDiscountController::class, 'store'])->name('discounts.store');
    Route::post('/discounts/{id}/revoke', [AdminDiscountController::class, 'revoke'])->whereNumber('id')->name('discounts.revoke');
    Route::get('/vouchers', [AdminDiscountVoucherController::class, 'index'])->name('vouchers');
    Route::get('/vouchers/create', [AdminDiscountVoucherController::class, 'create'])->name('vouchers.create');
    Route::post('/vouchers', [AdminDiscountVoucherController::class, 'store'])->name('vouchers.store');
    Route::get('/vouchers/{id}', [AdminDiscountVoucherController::class, 'show'])->whereNumber('id')->name('vouchers.show');
    Route::put('/vouchers/{id}', [AdminDiscountVoucherController::class, 'update'])->whereNumber('id')->name('vouchers.update');
    Route::post('/vouchers/{id}/activate', [AdminDiscountVoucherController::class, 'activate'])->whereNumber('id')->name('vouchers.activate');
    Route::post('/vouchers/{id}/deactivate', [AdminDiscountVoucherController::class, 'deactivate'])->whereNumber('id')->name('vouchers.deactivate');
    Route::get('/receipts', [AdminReceiptController::class, 'index'])->name('receipts');
    Route::get('/receipts/{id}', [AdminReceiptController::class, 'show'])->whereNumber('id')->name('receipts.show');
    Route::post('/receipts/{id}/void', [AdminReceiptController::class, 'void'])->whereNumber('id')->name('receipts.void');
    Route::get('/activation-codes', [AdminActivationCodeController::class, 'index'])->name('activation-codes');
    Route::post('/activation-codes', [AdminActivationCodeController::class, 'store'])->middleware('legacy:code_issuance')->name('activation-codes.store');
    Route::get('/activation-batches', [AdminActivationBatchController::class, 'index'])->name('activation-batches');
    Route::post('/activation-batches', [AdminActivationBatchController::class, 'store'])->middleware(['legacy:code_issuance', 'throttle:code-generation'])->name('activation-batches.store');
    Route::get('/activation-batches/{id}', [AdminActivationBatchController::class, 'show'])->whereNumber('id')->name('activation-batches.show');
    Route::post('/activation-codes/export', [AdminActivationCodeController::class, 'export'])->middleware('throttle:code-export')->name('activation-codes.export');
    Route::post('/activation-codes/bulk-revoke', [AdminActivationCodeController::class, 'bulkRevoke'])->middleware('throttle:code-bulk-revoke')->name('activation-codes.bulk-revoke');
    Route::post('/activation-codes/{id}/reveal', [AdminActivationCodeController::class, 'reveal'])->whereNumber('id')->middleware('throttle:code-reveal')->name('activation-codes.reveal');
    Route::get('/activation-requests', [AdminActivationRequestController::class, 'index'])->name('activation-requests');
    Route::post('/activation-requests/{id}/cancel', [AdminActivationRequestController::class, 'cancel'])->whereNumber('id')->name('activation-requests.cancel');
    Route::get('/users/{id}/activation', [AdminUserActivationController::class, 'show'])->whereNumber('id')->name('users.activation');
    Route::post('/users/{id}/activate', [AdminUserActivationController::class, 'activate'])->whereNumber('id')->name('users.activate');
    Route::get('/coach-prices', [AdminCoachPriceController::class, 'index'])->name('coach-prices');
    Route::post('/coach-prices', [AdminCoachPriceController::class, 'store'])->name('coach-prices.store');
    Route::post('/coach-prices/{id}/deactivate', [AdminCoachPriceController::class, 'deactivate'])->whereNumber('id')->name('coach-prices.deactivate');
    Route::post('/activation-codes/{id}/revoke', [AdminActivationCodeController::class, 'revoke'])->whereNumber('id')->name('activation-codes.revoke');
    Route::post('/activation-codes/{id}/reissue', [AdminActivationCodeController::class, 'reissue'])->whereNumber('id')->name('activation-codes.reissue');
});
