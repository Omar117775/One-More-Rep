<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\AliasLocale;
use App\Enums\Enums\AliasSource;
use App\Enums\Enums\FoodKind;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveFoodPortionRequest;
use App\Http\Requests\Admin\SetRecipeIngredientsRequest;
use App\Http\Requests\Admin\StoreFoodAliasRequest;
use App\Http\Requests\Admin\StoreFoodRequest;
use App\Http\Requests\Admin\UpdateFoodRequest;
use App\Models\Food;
use App\Models\FoodAlias;
use App\Models\FoodPortion;
use App\Services\Nutrition\Food\FoodSearch;
use App\Services\Nutrition\Food\FoodService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Web food catalog management (super admin). Same services and requests as the API; every write is audited. */
class AdminFoodController extends Controller
{
    public function __construct(
        private readonly FoodService $foods,
        private readonly FoodSearch $search,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('manage', Food::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'kind' => ['nullable', Rule::enum(FoodKind::class)],
            'review' => ['nullable', Rule::in(['reviewed', 'unreviewed'])],
        ]);

        $query = $this->search->query($filters, true)
            ->when(($filters['review'] ?? null) === 'reviewed', fn ($q) => $q->whereNotNull('foods.reviewed_at'))
            ->when(($filters['review'] ?? null) === 'unreviewed', fn ($q) => $q->whereNull('foods.reviewed_at'));

        return view('admin.foods.index', [
            'foods' => $query->paginate(20)->withQueryString(),
            'filters' => $filters,
            'kinds' => FoodKind::values(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Food::class);

        return view('admin.foods.form', ['food' => null, 'kinds' => FoodKind::values()]);
    }

    public function store(StoreFoodRequest $request): RedirectResponse
    {
        $this->authorize('create', Food::class);

        $food = $this->foods->create($request->user(), $request->validated());

        return redirect()->route('admin.foods.show', $food->id)->with('success', __('Food :name_en was created (unreviewed).', ['name_en' => $food->name_en]));
    }

    public function show(int $id): View
    {
        $this->authorize('manage', Food::class);

        return view('admin.foods.show', [
            'food' => Food::query()->with(['portions', 'aliases', 'ingredients.ingredient'])->findOrFail($id),
            'locales' => AliasLocale::values(),
        ]);
    }

    public function edit(int $id): View
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('update', $food);

        return view('admin.foods.form', ['food' => $food, 'kinds' => FoodKind::values()]);
    }

    public function update(UpdateFoodRequest $request, int $id): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('update', $food);

        $this->foods->update($request->user(), $food, $request->validated());

        return redirect()->route('admin.foods.show', $food->id)->with('success', __('Food updated. Any edit of values or sources clears its review.'));
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('delete', $food);
        $this->foods->delete($request->user(), $food);

        return redirect()->route('admin.foods')->with('success', __('Food deleted. Existing log entries keep their snapshots.'));
    }

    public function review(Request $request, int $id): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('review', $food);
        $this->foods->review($request->user(), $food);

        return back()->with('success', __('Food marked as reviewed.'));
    }

    public function storeAlias(StoreFoodAliasRequest $request, int $id): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('update', $food);
        $this->foods->addAlias($request->user(), $food, $request->validated());

        return back()->with('success', __('Alias added.'));
    }

    public function destroyAlias(Request $request, int $id, int $alias): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('update', $food);
        $row = FoodAlias::query()->where('food_id', $food->id)->findOrFail($alias);
        // A curated alias is kept as a rejected tombstone (FoodService::removeAlias), so say so instead of "removed".
        $rejected = $row->source === AliasSource::CURATED_LIST;
        $this->foods->removeAlias($request->user(), $food, $row);

        return back()->with('success', $rejected ? __('Alias rejected. It stays hidden from search and matching.') : __('Alias removed.'));
    }

    public function approveAlias(Request $request, int $id, int $alias): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('update', $food);
        $this->foods->approveAlias($request->user(), $food, FoodAlias::query()->where('food_id', $food->id)->findOrFail($alias));

        return back()->with('success', __('Alias approved.'));
    }

    public function storePortion(SaveFoodPortionRequest $request, int $id): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('update', $food);
        $this->foods->savePortion($request->user(), $food, $request->validated());

        return back()->with('success', __('Portion saved.'));
    }

    public function destroyPortion(Request $request, int $id, int $portion): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('update', $food);
        $this->foods->removePortion($request->user(), $food, FoodPortion::query()->where('food_id', $food->id)->findOrFail($portion));

        return back()->with('success', __('Portion removed.'));
    }

    public function setIngredients(SetRecipeIngredientsRequest $request, int $id): RedirectResponse
    {
        $food = Food::query()->findOrFail($id);
        $this->authorize('update', $food);
        $this->foods->setIngredients($request->user(), $food, $request->validated()['ingredients']);

        return back()->with('success', __('Recipe recomputed from its ingredients.'));
    }
}
