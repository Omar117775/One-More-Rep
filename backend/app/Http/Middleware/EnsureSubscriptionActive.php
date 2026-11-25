<?php

namespace App\Http\Middleware;

use App\Enums\Enums\SubscriptionAccountResolution;
use App\Enums\Enums\SubscriptionAccountType;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;
use App\Services\Subscriptions\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: `subscription.active:trainee` or `subscription.active:coach`.
 * Blocks subscription-protected actions when the user has no current subscription of that account
 * type (PRODUCT_DECISIONS_R1 #6, #7). API: 403 {"code":"subscription_expired"}. Web: redirect + flash.
 */
class EnsureSubscriptionActive
{
    public const CODE = 'subscription_expired';

    public const MESSAGE = 'Your subscription has expired. Renew your subscription to use this feature.';

    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next, string $accountType): Response
    {
        $type = SubscriptionAccountType::from($accountType);
        $user = $request->user();

        if (! $user) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => __('Unauthenticated.'), 'code' => 'unauthenticated'], 401);
            }

            return redirect()->guest('/login');
        }

        // Multi-role accounts are never resolved to one type: fail closed with a distinct code.
        if ($this->subscriptions->enforced() && $this->subscriptions->resolution($user) === SubscriptionAccountResolution::AMBIGUOUS) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => __(SubscriptionAccountTypeResolver::AMBIGUOUS_MESSAGE),
                    'code' => SubscriptionAccountTypeResolver::AMBIGUOUS_CODE,
                ], 403);
            }

            return redirect()->route($type === SubscriptionAccountType::COACH ? 'coach.dashboard' : 'login')
                ->with('error', __(SubscriptionAccountTypeResolver::AMBIGUOUS_MESSAGE));
        }

        if ($this->subscriptions->hasAccess($user, $type)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => __(self::MESSAGE), 'code' => self::CODE], 403);
        }

        return redirect()->route($type === SubscriptionAccountType::COACH ? 'coach.dashboard' : 'login')
            ->with('error', __(self::MESSAGE));
    }
}
