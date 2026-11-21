<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Enums\Enums\SubscriptionAccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\StoreActivationRequestRequest;
use App\Http\Resources\ActivationPlanResource;
use App\Services\Activation\ActivationService;
use App\Services\Subscriptions\SubscriptionPlanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The only trainee endpoints reachable before activation (besides /auth/*, redeem). Any communication or payment
 * confirmation between the Super Admin and the trainee happens manually outside the application.
 */
class ActivationController extends Controller
{
    public function __construct(
        private readonly ActivationService $activation,
        private readonly SubscriptionPlanService $plans,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->activation->payload($request->user())]);
    }

    /**
     * Active platform trainee plans with their price, included features and admin-authored payment instructions
     * (docs/architecture/PLAN_CODES.md decision 8). Open before activation; the same data the activated user sees
     * under /subscription-plans. A small admin-managed list, deliberately not paginated (capped at 100).
     */
    public function plans(): JsonResponse
    {
        return ActivationPlanResource::collection($this->plans->availableFor(SubscriptionAccountType::TRAINEE)->limit(100)->get())->response();
    }

    /** 201 for a new request, 200 when the open request is returned (idempotent). */
    public function store(StoreActivationRequestRequest $request): JsonResponse
    {
        $validated = $request->validated();
        [, $created] = $this->activation->request(
            $request->user(),
            isset($validated['requested_plan_id']) ? (int) $validated['requested_plan_id'] : null,
            isset($validated['note']) ? trim((string) $validated['note']) ?: null : null,
        );

        return response()->json(['data' => $this->activation->payload($request->user())], $created ? 201 : 200);
    }
}
