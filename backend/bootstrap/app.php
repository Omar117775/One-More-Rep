<?php

use App\Exceptions\ApiErrorRenderer;
use App\Http\Middleware\EnableRequestMemo;
use App\Http\Middleware\EnsureApiEmailIsVerified;
use App\Http\Middleware\EnsureCoachServiceAccess;
use App\Http\Middleware\EnsureLegacyFlowEnabled;
use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\EnsureSubscriptionFeature;
use App\Http\Middleware\EnsureTraineeActivated;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureWebEmailIsVerified;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetApiLocale;
use App\Http\Middleware\SetWebLocale;
use App\Http\Middleware\TrustHostsFromConfig;
use App\Http\Middleware\TrustProxiesFromConfig;
use App\Support\Logging\QueryExceptionContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'role' => EnsureUserHasRole::class,
            'web.verified' => EnsureWebEmailIsVerified::class,
            'coach.service' => EnsureCoachServiceAccess::class,
            'subscription.active' => EnsureSubscriptionActive::class,
            'subscription.feature' => EnsureSubscriptionFeature::class,
            'activated' => EnsureTraineeActivated::class,
            'verified' => EnsureApiEmailIsVerified::class,
            'legacy' => EnsureLegacyFlowEnabled::class,
        ]);

        // Same reasoning for the activation gate: an unactivated trainee must get 403 activation_required for
        // existing and missing ids alike, never a 404-vs-403 difference from route-model binding.
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureTraineeActivated::class,
        );

        // Documented order: active, verified, role, activated. An unverified email is reported before the gate.
        $middleware->prependToPriorityList(
            before: EnsureTraineeActivated::class,
            prepend: EnsureApiEmailIsVerified::class,
        );

        // P2-01 (QA-20261118-0215): the role gate must also run before route-model binding. Otherwise a caller
        // with the wrong role gets 403 for an existing child id but 404 for a missing one (an id existence
        // oracle) on every role-gated route with a bound model. Inserted between verified and activated.
        $middleware->prependToPriorityList(
            before: EnsureTraineeActivated::class,
            prepend: EnsureUserHasRole::class,
        );

        // A disabled account must get `account_disabled` before it can get `activation_required`.
        $middleware->prependToPriorityList(
            before: EnsureApiEmailIsVerified::class,
            prepend: EnsureUserIsActive::class,
        );

        // D-1: the service gate must run before route-model binding. Otherwise a related coach without the
        // service gets 403 for an existing child id (session/cardio/measurement/entry) but 404 for a missing
        // one, which reveals which ids exist. Registered last so it lands directly before SubstituteBindings,
        // after active, verified and role (QA-20261118-0215 P3-05: registered first, it ran before them and
        // a disabled or unverified coach got the generic 403 instead of account_disabled / unverified).
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureCoachServiceAccess::class,
        );

        // Safe by default: nothing configured in config/security.php means X-Forwarded-* is ignored and no
        // host restriction applies. Values are read from config at request time (works with config:cache).
        $middleware->trustHosts();
        $middleware->replace(TrustProxies::class, TrustProxiesFromConfig::class);
        $middleware->replace(TrustHosts::class, TrustHostsFromConfig::class);

        // Global so unmatched routes (404), errors and /up also get the headers, on both web and api.
        $middleware->append(SecurityHeaders::class);

        // Locale: Arabic-default web cookie (not encrypted: it holds only ar|en) and Accept-Language for the API.
        $middleware->encryptCookies(except: [SetWebLocale::COOKIE]);
        $middleware->append(SetWebLocale::class);
        $middleware->append(SetApiLocale::class);
        $middleware->append(EnableRequestMemo::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // S-L6: a QueryException message embeds the SQL and its bindings (payer data, addresses, sometimes the connection
        // URL). Log the class, SQLSTATE, connection and a sanitised, truncated driver message, and stop the default reporter.
        $exceptions->report(function (QueryException $e) {
            Log::error('Database query failed.', QueryExceptionContext::from($e));
        })->stop();

        // Q-M9: one JSON error shape {message, code, errors?}; 40P01/40001 render as 409 conflict_retry.
        $exceptions->render(fn (Throwable $e, Request $request) => ApiErrorRenderer::render($e, $request));
    })->create();
