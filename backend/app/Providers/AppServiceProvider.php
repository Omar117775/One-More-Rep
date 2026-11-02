<?php

namespace App\Providers;

use App\Enums\Enums\SubscriptionAccountType;
use App\Models\User;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! $this->app->environment('testing')) {
            DB::prohibitDestructiveCommands();
        }

        if ($this->app->environment('production') && ! config('subscriptions.enforce', true)) {
            Log::warning('Subscription enforcement is DISABLED in production (SUBSCRIPTIONS_ENFORCE=false).');
        }

        // Build reset links from APP_URL, never from the request Host header (host-header poisoning).
        ResetPassword::createUrlUsing(fn ($user, string $token) => rtrim((string) config('app.url'), '/').route('password.reset', [
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ], false));

        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            $email = strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(5)->by('auth:'.($email !== '' ? $email.'|'.$request->ip() : $request->ip())),
                Limit::perMinute(20)->by('auth-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('password', function (Request $request) {
            $email = strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(3)->by('password:'.($email !== '' ? $email.'|'.$request->ip() : $request->ip())),
                Limit::perMinute(10)->by('password-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('voucher', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('exercise-requests', function (Request $request) {
            return Limit::perHour(20)->by('exercise-requests:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('schedule-generate', function (Request $request) {
            return Limit::perHour(30)->by('schedule-generate:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('payments', function (Request $request) {
            return Limit::perHour(10)->by('payments:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('activation-redeem', function (Request $request) {
            $key = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(5)->by('activation-redeem-min:'.$key),
                Limit::perHour(20)->by('activation-redeem-hour:'.$key),
                Limit::perHour(60)->by('activation-redeem-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('verification', function (Request $request) {
            return Limit::perMinute(6)->by($request->user()?->id ?: $request->ip());
        });

        // Coach web: UI hint only (banner + disabled write buttons). Writes are enforced server-side by
        // the `subscription.active:coach` route middleware regardless of this value.
        View::composer('coach.*', function ($view) {
            $user = auth()->user();

            $view->with('coachCanManage', $user !== null && app(SubscriptionService::class)->hasAccess($user, SubscriptionAccountType::COACH));
        });

        Gate::define('access-trainee', function (User $user, User $trainee): bool {
            // Only a pure super admin (no coach role) has the admin shortcut. Anyone holding the coach
            // role, super_admin or not, goes through the normal coach-trainee assignment check.
            if ($user->isSuperAdmin() && ! $user->isCoach()) {
                return ! $user->isTrainee();
            }

            if (! $user->isCoach() || ! $trainee->is_active || ! $trainee->isTrainee()) {
                return false;
            }

            return $user->isCoaching($trainee);
        });
    }
}
