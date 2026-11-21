<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Controllers\Controller;
use App\Http\Requests\Nutrition\StoreNutritionPlanRequest;
use App\Http\Requests\Nutrition\UpdateNutritionPlanRequest;
use App\Http\Resources\NutritionPlanResource;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Services\Nutrition\NutritionPlanService;
use App\Services\Nutrition\NutritionTotals;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * A coach's own nutrition plans for one trainee. Every action is behind `coach.service:nutrition` AND
 * re-checks `coach-nutrition-access`; every lookup is scoped to source=coach, this coach and this trainee, so
 * other coaches' plans and the trainee's own plans are not found (404). Writes also carry `subscription.active:coach`.
 */
class TraineeNutritionPlanController extends Controller
{
    public function __construct(
        private readonly NutritionPlanService $plans,
        private readonly NutritionTotals $totals,
    ) {}

    public function index(Request $request, User $trainee): JsonResponse
    {
        Gate::authorize('coach-nutrition-access', $trainee);

        $filters = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = NutritionPlan::query()
            ->authoredByCoachFor($request->user()->id, $trainee->id)
            ->when(array_key_exists('is_active', $filters), fn ($q) => $q->where('is_active', (bool) $filters['is_active']))
            ->activeFirst()
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        $this->totals->attach($page->items());

        return NutritionPlanResource::collection($page)->response();
    }

    public function show(Request $request, User $trainee, int $plan): JsonResponse
    {
        Gate::authorize('coach-nutrition-access', $trainee);

        return $this->respond($this->find($request, $trainee, $plan));
    }

    public function store(StoreNutritionPlanRequest $request, User $trainee): JsonResponse
    {
        Gate::authorize('coach-nutrition-access', $trainee);

        return $this->respond($this->plans->createForCoach($request->user(), $trainee, $request->validated()), 201);
    }

    public function update(UpdateNutritionPlanRequest $request, User $trainee, int $plan): JsonResponse
    {
        Gate::authorize('coach-nutrition-access', $trainee);
        $owned = $this->find($request, $trainee, $plan);

        return $this->respond($this->plans->updateForCoach($request->user(), $owned->id, $request->validated()));
    }

    public function activate(Request $request, User $trainee, int $plan): JsonResponse
    {
        Gate::authorize('coach-nutrition-access', $trainee);
        $owned = $this->find($request, $trainee, $plan);

        return $this->respond($this->plans->setActiveForCoach($request->user(), $owned->id, true));
    }

    public function deactivate(Request $request, User $trainee, int $plan): JsonResponse
    {
        Gate::authorize('coach-nutrition-access', $trainee);
        $owned = $this->find($request, $trainee, $plan);

        return $this->respond($this->plans->setActiveForCoach($request->user(), $owned->id, false));
    }

    public function destroy(Request $request, User $trainee, int $plan): JsonResponse
    {
        Gate::authorize('coach-nutrition-access', $trainee);
        $owned = $this->find($request, $trainee, $plan);
        $this->plans->deleteForCoach($request->user(), $owned->id);

        return response()->json(null, 204);
    }

    private function find(Request $request, User $trainee, int $plan): NutritionPlan
    {
        $found = NutritionPlan::query()
            ->authoredByCoachFor($request->user()->id, $trainee->id)
            ->with('days.meals.items')
            ->findOrFail($plan);
        $this->totals->attach([$found]);

        return $found;
    }

    private function respond(NutritionPlan $plan, int $status = 200): JsonResponse
    {
        return (new NutritionPlanResource($plan))->response()->setStatusCode($status);
    }
}
