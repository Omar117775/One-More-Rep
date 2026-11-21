<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Enums\Enums\ActivationCodeSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RedeemActivationCodeRequest;
use App\Http\Resources\ServiceEntitlementResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\ActivationCode;
use App\Models\ActivationCodeBatch;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\Activation\ActivationService;
use App\Services\Payments\ActivationCodeService;
use Illuminate\Http\JsonResponse;

/**
 * Redemption is rate limited (`throttle:activation-redeem`, plus a failed-attempt lockout in the service) and not
 * behind `subscription.active` or `activated`, so an unactivated or expired trainee can use a code. Every failure
 * is the same generic 422.
 */
class ActivationCodeController extends Controller
{
    public function __construct(
        private readonly ActivationCodeService $codes,
        private readonly ActivationService $activation,
    ) {}

    public function redeem(RedeemActivationCodeRequest $request): JsonResponse
    {
        $result = $this->codes->redeem($request->user(), $request->validated()['code'], $request->validated()['plan_id'] ?? null);
        $activation = $this->activation->payload($request->user()->fresh(['roles']));

        // Plan-based code: the plan it belonged to and the subscription it created (features included).
        if ($result instanceof ActivationCode && $result->source === ActivationCodeSource::BATCH) {
            $plan = SubscriptionPlan::query()->findOrFail($result->plan_id);
            $batch = ActivationCodeBatch::query()->findOrFail($result->batch_id);
            $subscription = Subscription::query()->findOrFail($result->redeemed_subscription_id);

            return response()->json(['data' => [
                'type' => 'plan_code',
                'plan' => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'duration_unit' => $batch->duration_unit,
                    'duration_value' => $batch->duration_value,
                    'includes_workout' => (bool) $batch->includes_workout,
                    'includes_nutrition' => (bool) $batch->includes_nutrition,
                ],
                'subscription' => (new SubscriptionResource($subscription))->resolve($request),
            ], 'activation' => $activation], 201);
        }

        // Admin-issued multi-item code: the items delivered, in id order.
        if ($result instanceof ActivationCode) {
            $delivered = $result->items->map(fn ($item) => [
                'kind' => $item->kind->value,
                'plan_id' => $item->plan_id,
                'plan_name' => $item->plan_name,
                'service' => $item->service?->value,
                'relationship_id' => $item->relationship_id,
                'subscription_id' => $item->redeemed_subscription_id,
                'relationship_service_id' => $item->redeemed_relationship_service_id,
            ])->all();

            return response()->json(['data' => [
                'type' => 'admin_code',
                'items' => $delivered,
                'subscription' => $this->subscriptionOf($result, $request),
                'entitlements' => $this->entitlementsOf($result, $request),
            ], 'activation' => $activation], 201);
        }

        // A service code delivers an entitlement for one coach; a platform code delivers a subscription.
        $resource = $result instanceof ServiceEntitlement
            ? new ServiceEntitlementResource($result->load('payment:id,user_id'))
            : new SubscriptionResource($result);

        return $resource->additional(['activation' => $activation])->response()->setStatusCode(201);
    }

    private function subscriptionOf(ActivationCode $code, $request): ?array
    {
        $id = $code->items->firstWhere('redeemed_subscription_id', '!=', null)?->redeemed_subscription_id;

        return $id === null ? null : (new SubscriptionResource(Subscription::query()->findOrFail($id)))->resolve($request);
    }

    private function entitlementsOf(ActivationCode $code, $request): array
    {
        $ids = $code->items->pluck('redeemed_relationship_service_id')->filter()->all();

        return ServiceEntitlement::query()->whereIn('id', $ids)->orderBy('id')->get()
            ->map(fn (ServiceEntitlement $e) => (new ServiceEntitlementResource($e))->resolve($request))->all();
    }
}
