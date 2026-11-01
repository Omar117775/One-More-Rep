<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Enums\SubscriptionAccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubscriptionPlanRequest;
use App\Http\Requests\Admin\UpdateSubscriptionPlanRequest;
use App\Http\Resources\SubscriptionPlanResource;
use App\Models\SubscriptionPlan;
use App\Services\Subscriptions\SubscriptionPlanService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Super-admin plan management. There is deliberately no delete: deactivate a plan instead. */
class SubscriptionPlanController extends Controller
{
    public function __construct(private readonly SubscriptionPlanService $plans) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SubscriptionPlan::class);

        $filters = $request->validate([
            'account_type' => ['sometimes', Rule::enum(SubscriptionAccountType::class)],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        if (array_key_exists('is_active', $filters)) {
            $filters['is_active'] = $request->boolean('is_active');
        }

        $page = $this->plans->adminQuery($filters)->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return SubscriptionPlanResource::collection($page)->response();
    }

    public function show(SubscriptionPlan $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        return (new SubscriptionPlanResource($plan))->response();
    }

    public function store(StoreSubscriptionPlanRequest $request): JsonResponse
    {
        $this->authorize('create', SubscriptionPlan::class);

        $plan = $this->plans->create($request->user(), $request->planData());

        return (new SubscriptionPlanResource($plan))->response()->setStatusCode(201);
    }

    public function update(UpdateSubscriptionPlanRequest $request, SubscriptionPlan $plan): JsonResponse
    {
        $this->authorize('update', $plan);

        $updated = $this->plans->update($request->user(), $plan, $request->planData());

        return (new SubscriptionPlanResource($updated))->response();
    }

    public function activate(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        $this->authorize('update', $plan);

        return (new SubscriptionPlanResource($this->plans->setActive($request->user(), $plan, true)))->response();
    }

    public function deactivate(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        $this->authorize('update', $plan);

        return (new SubscriptionPlanResource($this->plans->setActive($request->user(), $plan, false)))->response();
    }
}
