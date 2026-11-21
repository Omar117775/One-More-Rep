<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Enums\Enums\NutritionSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nutrition\StoreNutritionPlanRequest;
use App\Http\Requests\Nutrition\UpdateNutritionPlanRequest;
use App\Http\Resources\NutritionPlanResource;
use App\Models\NutritionPlan;
use App\Services\Nutrition\NutritionPlanService;
use App\Services\Nutrition\NutritionTotals;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The trainee's nutrition plans. Reads: their own plans and plans coaches wrote for them, including after a
 * coach entitlement lapses (history, D-4). Writes: only their own trainee-source plans, behind
 * `subscription.active:trainee` on create/update. Every lookup is scoped to the authenticated trainee.
 */
class NutritionPlanController extends Controller
{
    public function __construct(
        private readonly NutritionPlanService $plans,
        private readonly NutritionTotals $totals,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'source' => ['sometimes', Rule::in([NutritionSource::COACH->value, NutritionSource::TRAINEE->value, NutritionSource::AI->value])],
            'coach_id' => ['sometimes', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = NutritionPlan::query()
            ->where('trainee_id', $request->user()->id)
            ->whereIn('source', [NutritionSource::COACH->value, NutritionSource::TRAINEE->value, NutritionSource::AI->value])
            ->when(isset($filters['source']), fn ($q) => $q->where('source', $filters['source']))
            ->when(isset($filters['coach_id']), fn ($q) => $q->where('coach_id', (int) $filters['coach_id']))
            ->when(array_key_exists('is_active', $filters), fn ($q) => $q->where('is_active', (bool) $filters['is_active']))
            ->with('adoption')
            ->activeFirst()
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        $this->totals->attach($page->items());

        return NutritionPlanResource::collection($page)->response();
    }

    public function show(Request $request, int $plan): JsonResponse
    {
        return $this->respond($this->find($request, $plan));
    }

    public function store(StoreNutritionPlanRequest $request): JsonResponse
    {
        return $this->respond($this->plans->createOwn($request->user(), $request->validated()), 201);
    }

    public function update(UpdateNutritionPlanRequest $request, int $plan): JsonResponse
    {
        $own = NutritionPlan::query()->ownedByTrainee($request->user()->id)->findOrFail($plan);

        return $this->respond($this->plans->updateOwn($request->user(), $own->id, $request->validated()));
    }

    /** Soft delete: history is retained and the row is hidden from every resource. */
    public function destroy(Request $request, int $plan): JsonResponse
    {
        $own = NutritionPlan::query()->ownedByTrainee($request->user()->id)->findOrFail($plan);
        $this->plans->deleteOwn($request->user(), $own->id);

        return response()->json(null, 204);
    }

    private function find(Request $request, int $plan): NutritionPlan
    {
        $found = NutritionPlan::query()
            ->where('trainee_id', $request->user()->id)
            ->whereIn('source', [NutritionSource::COACH->value, NutritionSource::TRAINEE->value, NutritionSource::AI->value])
            ->with('days.meals.items', 'adoption')
            ->findOrFail($plan);
        $this->totals->attach([$found]);

        return $found;
    }

    private function respond(NutritionPlan $plan, int $status = 200): JsonResponse
    {
        return (new NutritionPlanResource($plan))->response()->setStatusCode($status);
    }
}
