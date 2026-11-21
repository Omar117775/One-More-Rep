<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCoachPlanPriceRequest;
use App\Http\Resources\CoachPlanPriceResource;
use App\Models\CoachPlanPrice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Subscriptions\CoachPlanPriceService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Coach-specific service plan prices (owner decision I). Append-only; no update or delete endpoint. */
class CoachPlanPriceController extends Controller
{
    public function __construct(private readonly CoachPlanPriceService $prices) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CoachPlanPrice::class);

        $filters = $request->validate([
            'coach_id' => ['sometimes', 'integer', 'min:1'],
            'plan_id' => ['sometimes', 'integer', 'min:1'],
            'active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->prices->adminQuery($filters)->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return CoachPlanPriceResource::collection($page)->response();
    }

    /** Setting a price for a (plan, coach) pair replaces the active one (the old row is kept as history). */
    public function store(StoreCoachPlanPriceRequest $request): JsonResponse
    {
        $this->authorize('create', CoachPlanPrice::class);

        $data = $request->validated();
        $row = $this->prices->set(
            $request->user(),
            SubscriptionPlan::query()->findOrFail($data['plan_id']),
            User::query()->findOrFail($data['coach_id']),
            (int) $data['price_minor'],
            (bool) ($data['is_available'] ?? true),
            $data['reason'] ?? null,
        );

        return (new CoachPlanPriceResource($row->load(['plan:id,name,service,price_minor,currency', 'coach:id,name'])))->response()->setStatusCode(201);
    }

    public function deactivate(Request $request, int $price): JsonResponse
    {
        $model = CoachPlanPrice::query()->findOrFail($price);
        $this->authorize('deactivate', $model);

        $reason = $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;

        return (new CoachPlanPriceResource($this->prices->deactivate($request->user(), $model, $reason)->load(['plan:id,name,service,price_minor,currency', 'coach:id,name'])))->response();
    }
}
