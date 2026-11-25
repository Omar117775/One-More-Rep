<?php

namespace App\Http\Middleware;

use App\Enums\Enums\SubscriptionAccountType;
use App\Services\Subscriptions\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: `subscription.feature:workout` or `subscription.feature:nutrition`, always AFTER `subscription.active:trainee`
 * (docs/architecture/PLAN_CODES.md decision 7). Checks the feature snapshot of the subscription that covers now.
 * 403 {message, code:'subscription_feature_required', feature}.
 */
class EnsureSubscriptionFeature
{
    public const CODE = 'subscription_feature_required';

    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => __('Unauthenticated.'), 'code' => 'unauthenticated'], 401);
        }

        if ($this->subscriptions->hasFeature($user, $feature, SubscriptionAccountType::TRAINEE)) {
            return $next($request);
        }

        return response()->json([
            'message' => __('Your subscription plan does not include the :feature feature.', ['feature' => $feature]),
            'code' => self::CODE,
            'feature' => $feature,
        ], 403);
    }
}
