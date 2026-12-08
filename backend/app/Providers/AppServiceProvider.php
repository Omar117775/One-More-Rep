<?php

namespace App\Providers;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\User;
use App\Services\Knowledge\Contracts\Embedder;
use App\Services\Knowledge\Contracts\KnowledgeRetriever;
use App\Services\Knowledge\Contracts\VectorStore;
use App\Services\Knowledge\NullEmbedder;
use App\Services\Knowledge\Retrieval\HybridKnowledgeRetriever;
use App\Services\Knowledge\Retrieval\PhpVectorStore;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Mock\MockPaymentGateway;
use App\Services\Payments\UnavailablePaymentGateway;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Localization\Label;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\AliasLoader;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Short alias for Blade views: Label::of($status->value) renders a localised enum/status label.
        AliasLoader::getInstance()->alias('Label', Label::class);

        // Nutrition Knowledge Base: swap these bindings (for example a pgvector store) without touching the retriever.
        $this->app->bind(Embedder::class, NullEmbedder::class);
        $this->app->bind(VectorStore::class, PhpVectorStore::class);
        $this->app->bind(KnowledgeRetriever::class, HybridKnowledgeRetriever::class);

        // Payments: `none` (default) offers no online payment; `mock` is the test-environment gateway (no real money).
        // Defence in depth: the mock gateway is NEVER bound in production, whatever the (cached) config says
        // (app:production-check also fails on it). Production then behaves like `none`.
        $this->app->bind(PaymentGateway::class, fn () => config('payments.gateway') === 'mock' && ! $this->app->isProduction()
            ? new MockPaymentGateway
            : new UnavailablePaymentGateway);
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

        // S-L4 / Q-H4: a non-numeric id is a 404 before binding, never a PostgreSQL cast error (500).
        foreach (['id', 'trainee', 'program', 'session', 'cardio', 'measurement', 'assignment', 'relationship', 'exercise', 'entry', 'coach', 'plan', 'payment', 'receipt', 'code', 'discount', 'subscription', 'exerciseRequest', 'entitlement', 'user', 'voucher'] as $parameter) {
            Route::pattern($parameter, '[0-9]+');
        }

        // Q-H1: lazy loads are bugs (N+1). Throws outside production; production keeps lazy loading as a safe fallback.
        Model::preventLazyLoading(! $this->app->isProduction());

        // uncompromised(): HIBP k-anonymity range lookup; NotPwnedVerifier fails open (no result) when the service is down.
        Password::defaults(fn () => Password::min(10)->letters()->numbers()->uncompromised());
        $this->app->bind(UncompromisedVerifier::class, fn ($app) => new NotPwnedVerifier($app->make(HttpFactory::class), 3));

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            $email = strtolower((string) $request->input('email'));

            // The per-account budget counts only FAILED attempts and lives in LoginService (S-M2).
            return [
                Limit::perMinute(5)->by('auth:'.($email !== '' ? $email.'|'.$request->ip() : $request->ip())),
                Limit::perMinute(20)->by('auth-ip:'.$request->ip()),
            ];
        });

        // Public registration: per IP per hour and a global breaker. The per-email budget counts only SUCCESSFUL
        // registrations and lives in RegistrationService, so failed attempts cannot lock an address out.
        // Per-IP limits need a correct TRUSTED_PROXIES behind a load balancer (docs/operations/PRODUCTION_READINESS.md).
        RateLimiter::for('register', function (Request $request) {
            return [
                Limit::perHour((int) config('activation.register.per_ip_per_hour', 5))->by('register-ip:'.$request->ip()),
                Limit::perMinute((int) config('activation.register.global_per_minute', 60))->by('register-global'),
            ];
        });

        // Activation requests per trainee (idempotent in the service; this bounds abuse of the endpoint).
        RateLimiter::for('activation-requests', function (Request $request) {
            return Limit::perHour(10)->by('activation-requests:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('password', function (Request $request) {
            $email = strtolower((string) $request->input('email'));

            return [
                Limit::perMinute(3)->by('password:'.($email !== '' ? $email.'|'.$request->ip() : $request->ip())),
                Limit::perMinute(10)->by('password-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('exercise-requests', function (Request $request) {
            return Limit::perHour(20)->by('exercise-requests:'.($request->user()?->id ?: $request->ip()));
        });

        // Trainee custom-exercise writes per user (the 200-exercise quota is enforced in the service).
        RateLimiter::for('custom-exercises', function (Request $request) {
            $key = 'custom-exercises:'.($request->user()?->id ?: $request->ip());

            return [Limit::perMinute(30)->by($key.':min'), Limit::perDay(400)->by($key.':day')];
        });

        // Own-program writes (a payload can create inline custom exercises): per user.
        RateLimiter::for('trainee-program-writes', function (Request $request) {
            $key = 'trainee-program-writes:'.($request->user()?->id ?: $request->ip());

            return [Limit::perMinute(30)->by($key.':min'), Limit::perDay(300)->by($key.':day')];
        });

        // Workout session writes (create/edit/delete) per user: an edit can rewrite up to 200 sets and journal each change.
        RateLimiter::for('trainee-session-writes', function (Request $request) {
            $key = 'trainee-session-writes:'.($request->user()?->id ?: $request->ip());

            return [Limit::perMinute(30)->by($key.':min'), Limit::perDay(300)->by($key.':day')];
        });

        RateLimiter::for('schedule-generate', function (Request $request) {
            return Limit::perHour(30)->by('schedule-generate:'.($request->user()?->id ?: $request->ip()));
        });

        // Nutrition plan writes (create/update/activate/delete, API and web) per user: bounds tree-replace churn.
        RateLimiter::for('nutrition-writes', function (Request $request) {
            $key = 'nutrition-writes:'.($request->user()?->id ?: $request->ip());

            return [Limit::perMinute(30)->by($key.':min'), Limit::perDay(300)->by($key.':day')];
        });

        // Food database: search per user, log writes per user, admin catalog writes per user.
        RateLimiter::for('food-search', function (Request $request) {
            return Limit::perMinute(60)->by('food-search:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('food-log-writes', function (Request $request) {
            $key = 'food-log-writes:'.($request->user()?->id ?: $request->ip());

            return [Limit::perMinute(60)->by($key.':min'), Limit::perDay(1000)->by($key.':day')];
        });

        // Nutrition day tracker: meal checklist and water writes per user.
        foreach (['nutrition-day-writes', 'water-writes'] as $name) {
            RateLimiter::for($name, function (Request $request) use ($name) {
                $key = $name.':'.($request->user()?->id ?: $request->ip());

                return [Limit::perMinute(60)->by($key.':min'), Limit::perDay(1000)->by($key.':day')];
            });
        }

        // AI food description parsing: each call runs a local model, so it is limited per user per minute and per day.
        RateLimiter::for('food-ai-parse', function (Request $request) {
            $key = 'food-ai-parse:'.($request->user()?->id ?: $request->ip());

            return [
                Limit::perMinute((int) config('ai.food_parse.per_minute'))->by($key.':min'),
                Limit::perDay((int) config('ai.food_parse.per_day'))->by($key.':day'),
                // Global ceilings: the local model is one shared resource, so no group of users can monopolise it.
                Limit::perMinute((int) config('ai.food_parse.global_per_minute'))->by('food-ai-parse:global:min'),
                Limit::perDay((int) config('ai.food_parse.global_per_day'))->by('food-ai-parse:global:day'),
            ];
        });

        // Knowledge base admin: writes (uploads, workflow) and the retrieval test (runs an embedding call).
        RateLimiter::for('knowledge-admin-writes', function (Request $request) {
            return Limit::perMinute(30)->by('knowledge-admin-writes:'.($request->user()?->id ?: $request->ip()));
        });
        RateLimiter::for('knowledge-admin-search', function (Request $request) {
            return Limit::perMinute(20)->by('knowledge-admin-search:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('food-admin-writes', function (Request $request) {
            return Limit::perMinute(60)->by('food-admin-writes:'.($request->user()?->id ?: $request->ip()));
        });

        // Spartan AI: per user per minute and per day, plus a global per-minute ceiling that protects the provider's free tier.
        RateLimiter::for('ai-messages', function (Request $request) {
            $user = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute((int) config('ai.limits.per_minute'))->by('ai-user-min:'.$user),
                Limit::perDay((int) config('ai.limits.per_day'))->by('ai-user-day:'.$user),
                Limit::perMinute((int) config('ai.limits.global_per_minute'))->by('ai-global'),
                Limit::perDay((int) config('ai.limits.global_per_day'))->by('ai-global-day'),
            ];
        });

        // Starting an async plan: per user per minute (the daily cap and the one-open-request rule are in the controller).
        RateLimiter::for('ai-plan-requests', function (Request $request) {
            $user = $request->user()?->id ?: $request->ip();

            // Per-user per-day and the global ceilings share their counters with `ai-messages` (same keys): plan requests
            // count toward ai.limits.per_day and the provider-wide limits. `daily_limit` in ai.plan_jobs is a separate, lower cap.
            return [
                Limit::perMinute(5)->by('ai-plan-requests:'.$user),
                Limit::perDay((int) config('ai.limits.per_day'))->by('ai-user-day:'.$user),
                Limit::perMinute((int) config('ai.limits.global_per_minute'))->by('ai-global'),
                Limit::perDay((int) config('ai.limits.global_per_day'))->by('ai-global-day'),
            ];
        });

        RateLimiter::for('ai-conversations', function (Request $request) {
            return Limit::perMinute(20)->by('ai-conversations:'.($request->user()?->id ?: $request->ip()));
        });

        // S-L1: web coach writes per user (schedule generation and nutrition writes also carry their own limiter).
        RateLimiter::for('coach-web-writes', function (Request $request) {
            return Limit::perMinute(120)->by('coach-web-writes:'.($request->user()?->id ?: $request->ip()));
        });

        // Checkout: quote and checkout per user (a quote may be repeated while typing a voucher code).
        RateLimiter::for('checkout', function (Request $request) {
            return Limit::perMinute(30)->by('checkout:'.($request->user()?->id ?: $request->ip()));
        });

        // Mock payment completion (test mode): per user.
        RateLimiter::for('mock-payments', function (Request $request) {
            return Limit::perMinute(20)->by('mock-payments:'.($request->user()?->id ?: $request->ip()));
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

        // Admin plan-code operations (docs/architecture/PLAN_CODES.md): generation, plaintext views and CSV exports are
        // low-frequency by nature; the limits bound a stolen admin token and accidental loops. Per admin.
        RateLimiter::for('code-generation', function (Request $request) {
            return Limit::perHour(20)->by('code-generation:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('code-reveal', function (Request $request) {
            $key = 'code-reveal:'.($request->user()?->id ?: $request->ip());

            return [Limit::perMinute(30)->by($key.':min'), Limit::perHour(300)->by($key.':hour')];
        });

        RateLimiter::for('code-export', function (Request $request) {
            return Limit::perHour(10)->by('code-export:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('code-bulk-revoke', function (Request $request) {
            return Limit::perHour(30)->by('code-bulk-revoke:'.($request->user()?->id ?: $request->ip()));
        });

        // Code verification per user (the real limit is the DB-backed attempt counter on the code row).
        RateLimiter::for('code-verify', function (Request $request) {
            return Limit::perMinute(10)->by('code-verify:'.($request->user()?->id ?: $request->ip()));
        });

        RateLimiter::for('verification', function (Request $request) {
            return Limit::perMinute(6)->by($request->user()?->id ?: $request->ip());
        });

        // Account deletion (API and admin): per user + IP; tight because the action is irreversible and re-checks the password.
        RateLimiter::for('account-deletion', function (Request $request) {
            $key = 'account-deletion:'.($request->user()?->id ?: 'guest').'|'.$request->ip();

            return [Limit::perMinute(5)->by($key.':min'), Limit::perDay(20)->by($key.':day')];
        });

        // Public web deletion form (nobody is authenticated): per IP + submitted email, and per IP overall.
        RateLimiter::for('account-deletion-web', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email')));

            return [
                Limit::perMinute(3)->by('account-deletion-web:'.($email !== '' ? $email.'|'.$request->ip() : $request->ip())),
                Limit::perHour(10)->by('account-deletion-web-ip:'.$request->ip()),
            ];
        });

        // Coach web: UI hint only (banner + disabled write buttons). Writes are enforced server-side by
        // the `subscription.active:coach` route middleware regardless of this value. Q-M3: computed once per
        // request (the composer runs per partial): hasAccess() is memoised per request.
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

        // Per-service coach access (multi-coach entitlements). No admin shortcut: only coaches with an active
        // relationship AND a live, non-revoked entitlement pass; admins use the admin routes.
        foreach ([CoachService::WORKOUT, CoachService::NUTRITION] as $service) {
            Gate::define('coach-'.$service->value.'-access', function (User $user, User $trainee) use ($service): bool {
                if (! $user->isCoach() || ! $trainee->is_active || ! $trainee->isTrainee()) {
                    return false;
                }

                return $user->isCoachingFor($trainee, $service);
            });
        }

        // D-3: measurements and basic profile are readable with either service.
        Gate::define('coach-any-service-access', function (User $user, User $trainee): bool {
            if (! $user->isCoach() || ! $trainee->is_active || ! $trainee->isTrainee()) {
                return false;
            }

            return $user->isCoachingForAnyService($trainee);
        });
    }
}
