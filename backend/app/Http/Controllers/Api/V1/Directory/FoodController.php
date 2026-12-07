<?php

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\Enums\FoodKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nutrition\FoodPickerRequest;
use App\Http\Resources\FoodResource;
use App\Models\Food;
use App\Services\Nutrition\Food\FoodPickerSearch;
use App\Services\Nutrition\Food\FoodSearch;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Read-only food catalog for trainees, coaches and admins. Inactive foods are visible to admins only. */
class FoodController extends Controller
{
    public function __construct(private readonly FoodSearch $search) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Food::class);

        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
            'locale' => ['sometimes', 'nullable', Rule::in(['en', 'ar', 'ar-EG'])],
            'kind' => ['sometimes', 'nullable', Rule::enum(FoodKind::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->search->query($filters, $request->user()->isSuperAdmin())
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return FoodResource::collection($page)->response();
    }

    /**
     * Picker for nutrition plans: same matching as index, but the user's own recent foods and the most used foods come
     * first within equal relevance. Each food carries per-100 g macros and portions, `recently_used` is the caller's own.
     */
    public function picker(FoodPickerRequest $request, FoodPickerSearch $picker): JsonResponse
    {
        return $request->results($picker)->response();
    }

    public function show(Request $request, int $food): JsonResponse
    {
        $model = Food::query()->with(['portions', 'ingredients.ingredient'])->findOrFail($food);
        Gate::authorize('view', $model);

        return (new FoodResource($model))->response();
    }
}
