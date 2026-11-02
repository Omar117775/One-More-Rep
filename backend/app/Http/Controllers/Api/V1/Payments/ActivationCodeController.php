<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\RedeemActivationCodeRequest;
use App\Http\Resources\SubscriptionResource;
use App\Services\Payments\ActivationCodeService;
use Illuminate\Http\JsonResponse;

/**
 * Redemption is rate limited (`throttle:activation-redeem`) and not behind `subscription.active`, so
 * an expired trainee can renew. Every failure is the same generic 422.
 */
class ActivationCodeController extends Controller
{
    public function __construct(private readonly ActivationCodeService $codes) {}

    public function redeem(RedeemActivationCodeRequest $request): JsonResponse
    {
        $subscription = $this->codes->redeem($request->user(), $request->validated()['code']);

        return (new SubscriptionResource($subscription))->response()->setStatusCode(201);
    }
}
