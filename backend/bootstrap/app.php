<?php

use App\Http\Middleware\EnsureSubscriptionActive;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\EnsureWebEmailIsVerified;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TrustHostsFromConfig;
use App\Http\Middleware\TrustProxiesFromConfig;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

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
            'subscription.active' => EnsureSubscriptionActive::class,
        ]);

        // Safe by default: nothing configured in config/security.php means X-Forwarded-* is ignored and no
        // host restriction applies. Values are read from config at request time (works with config:cache).
        $middleware->trustHosts();
        $middleware->replace(TrustProxies::class, TrustProxiesFromConfig::class);
        $middleware->replace(TrustHosts::class, TrustHostsFromConfig::class);

        // Global so unmatched routes (404), errors and /up also get the headers, on both web and api.
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
        });

        $exceptions->render(function (AuthorizationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $e->getMessage() ?: 'Forbidden.'], 403);
            }
        });
    })->create();
