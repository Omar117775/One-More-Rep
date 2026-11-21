<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreSubscriptionPlanRequest;
use App\Http\Requests\Admin\UpdateSubscriptionPlanRequest;
use App\Http\Resources\ActivationCodeBatchResource;
use App\Http\Resources\ActivationCodeResource;
use App\Http\Resources\SubscriptionPlanResource;
use App\Http\Resources\SubscriptionResource;
use App\Models\SubscriptionPlan;
use App\Services\Payments\ActivationCodeBatchService;
use App\Services\Subscriptions\SubscriptionPlanService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Super-admin plan management. There is deliberately no delete: deactivate a plan instead. */
class SubscriptionPlanController extends Controller
{
    public function __construct(
        private readonly SubscriptionPlanService $plans,
        private readonly ActivationCodeBatchService $batches,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SubscriptionPlan::class);

        $filters = $request->validate([
            'account_type' => ['sometimes', Rule::enum(SubscriptionAccountType::class)],
            'service' => ['sometimes', Rule::in(['platform', ...array_map(fn (CoachService $s) => $s->value, CoachService::cases())])],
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

        // Plan detail: the plan plus a summary of its plan codes by state. Batches, redemptions and subscription
        // history are the paginated sub-resources below.
        return (new SubscriptionPlanResource($plan))->additional(['codes_summary' => $this->batches->countsForPlan($plan->id)])->response();
    }

    public function batches(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = $this->batches->batchQuery(['plan_id' => $plan->id])->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));
        $this->batches->attachCounts($page->getCollection());

        return ActivationCodeBatchResource::collection($page)->response();
    }

    public function redemptions(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = $this->plans->redemptionsQuery($plan)->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return ActivationCodeResource::collection($page)->response();
    }

    public function subscriptions(Request $request, SubscriptionPlan $plan): JsonResponse
    {
        $this->authorize('view', $plan);

        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = $this->plans->subscriptionHistoryQuery($plan)->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return SubscriptionResource::collection($page)->response();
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

        // Deactivation keeps already generated codes redeemable unless revoke_unused_codes is set (reason required).
        $data = $request->validate([
            'revoke_unused_codes' => ['sometimes', 'boolean'],
            'reason' => ['required_if_accepted:revoke_unused_codes', 'nullable', 'string', 'min:3', 'max:1000'],
        ]);

        $reason = ($data['revoke_unused_codes'] ?? false) ? $data['reason'] : null;

        return (new SubscriptionPlanResource($this->plans->setActive($request->user(), $plan, false, $reason)))->response();
    }
}
