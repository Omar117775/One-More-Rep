<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Enums\FoodKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveFoodPortionRequest;
use App\Http\Requests\Admin\SetRecipeIngredientsRequest;
use App\Http\Requests\Admin\StoreFoodAliasRequest;
use App\Http\Requests\Admin\StoreFoodRequest;
use App\Http\Requests\Admin\UpdateFoodRequest;
use App\Http\Resources\FoodResource;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\FoodPortion;
use App\Services\Nutrition\Food\FoodSearch;
use App\Services\Nutrition\Food\FoodService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Super admin food catalog management: foods, aliases, portions, recipes, review. Every write is audited. */
class FoodController extends Controller
{
    public function __construct(
        private readonly FoodService $foods,
        private readonly FoodSearch $search,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('manage', Food::class);

        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
            'locale' => ['sometimes', 'nullable', Rule::in(['en', 'ar', 'ar-EG'])],
            'kind' => ['sometimes', 'nullable', Rule::enum(FoodKind::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return FoodResource::collection(
            $this->search->query($filters, true)->with('aliases')->paginate(PaginationConfig::perPage($filters['per_page'] ?? null))
        )->response();
    }

    public function show(int $food): JsonResponse
    {
        Gate::authorize('manage', Food::class);

        return (new FoodResource($this->load($food)))->response();
    }

    public function store(StoreFoodRequest $request): JsonResponse
    {
        Gate::authorize('create', Food::class);

        return (new FoodResource($this->foods->create($request->user(), $request->validated())))->response()->setStatusCode(201);
    }

    public function update(UpdateFoodRequest $request, int $food): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('update', $model);

        return (new FoodResource($this->foods->update($request->user(), $model, $request->validated())))->response();
    }

    public function destroy(Request $request, int $food): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('delete', $model);
        $this->foods->delete($request->user(), $model);

        return response()->json(null, 204);
    }

    public function review(Request $request, int $food): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('review', $model);

        return (new FoodResource($this->foods->review($request->user(), $model)))->response();
    }

    public function storeAlias(StoreFoodAliasRequest $request, int $food): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('update', $model);
        $this->foods->addAlias($request->user(), $model, $request->validated());

        return (new FoodResource($this->load($food)))->response()->setStatusCode(201);
    }

    public function destroyAlias(Request $request, int $food, int $alias): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('update', $model);
        $this->foods->removeAlias($request->user(), $model, FoodAlias::query()->where('food_id', $model->id)->findOrFail($alias));

        return response()->json(null, 204);
    }

    public function approveAlias(Request $request, int $food, int $alias): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('update', $model);
        $this->foods->approveAlias($request->user(), $model, FoodAlias::query()->where('food_id', $model->id)->findOrFail($alias));

        return (new FoodResource($this->load($food)))->response();
    }

    /** Bulk approve of pending aliases (at most 200 ids per request). */
    public function approveAliases(Request $request): JsonResponse
    {
        Gate::authorize('manage', Food::class);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => ['approved' => $this->foods->approveAliases($request->user(), array_map('intval', $data['ids']))]]);
    }

    public function storePortion(SaveFoodPortionRequest $request, int $food): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('update', $model);
        $this->foods->savePortion($request->user(), $model, $request->validated());

        return (new FoodResource($this->load($food)))->response()->setStatusCode(201);
    }

    public function updatePortion(SaveFoodPortionRequest $request, int $food, int $portion): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('update', $model);
        $this->foods->savePortion($request->user(), $model, $request->validated(), FoodPortion::query()->where('food_id', $model->id)->findOrFail($portion));

        return (new FoodResource($this->load($food)))->response();
    }

    public function destroyPortion(Request $request, int $food, int $portion): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('update', $model);
        $this->foods->removePortion($request->user(), $model, FoodPortion::query()->where('food_id', $model->id)->findOrFail($portion));

        return response()->json(null, 204);
    }

    public function setIngredients(SetRecipeIngredientsRequest $request, int $food): JsonResponse
    {
        $model = Food::query()->findOrFail($food);
        Gate::authorize('update', $model);

        return (new FoodResource($this->foods->setIngredients($request->user(), $model, $request->validated()['ingredients'])))->response();
    }

    private function load(int $id): Food
    {
        return Food::query()->with(['portions', 'aliases', 'ingredients.ingredient'])->findOrFail($id);
    }
}
