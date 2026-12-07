<?php

namespace App\Http\Controllers\Web\Coach;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\FoodUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Nutrition\FoodPickerRequest;
use App\Http\Requests\Nutrition\StoreNutritionPlanRequest;
use App\Http\Requests\Nutrition\UpdateNutritionPlanRequest;
use App\Models\NutritionPlan;
use App\Services\Coaching\CoachTraineeAccess;
use App\Services\Nutrition\Food\FoodPickerSearch;
use App\Services\Nutrition\NutritionPlanService;
use App\Services\Nutrition\NutritionTotals;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Coach nutrition panel (web). The trainee is resolved through CoachTraineeAccess with the NUTRITION service
 * (active relationship + live entitlement, otherwise 404) and every plan lookup is scoped to this coach's own
 * plans for that trainee. Business rules live in NutritionPlanService and the shared FormRequests.
 */
class CoachNutritionController extends Controller
{
    public function __construct(
        private readonly NutritionPlanService $plans,
        private readonly NutritionTotals $totals,
        private readonly CoachTraineeAccess $access,
    ) {}

    /** Food picker of the plan builder (JSON, same contract as GET /api/v1/foods/picker). Reads the shared catalog only. */
    public function foods(FoodPickerRequest $request, FoodPickerSearch $picker): JsonResponse
    {
        return $request->results($picker)->response();
    }

    public function create(Request $request, int $trainee): View
    {
        $resolved = $this->access->resolveTrainee($request->user(), $trainee, CoachService::NUTRITION);

        return view('coach.nutrition.form', $this->formData($resolved, null));
    }

    public function store(StoreNutritionPlanRequest $request, int $trainee): RedirectResponse
    {
        $resolved = $this->access->resolveTrainee($request->user(), $trainee, CoachService::NUTRITION);
        $this->plans->createForCoach($request->user(), $resolved, $request->validated());

        return redirect()->route('coach.trainees.show', $resolved->id)->with('success', __('Nutrition plan created.'));
    }

    public function edit(Request $request, int $trainee, int $plan): View
    {
        $resolved = $this->access->resolveTrainee($request->user(), $trainee, CoachService::NUTRITION);

        return view('coach.nutrition.form', $this->formData($resolved, $this->findOwned($request, $resolved->id, $plan)));
    }

    public function update(UpdateNutritionPlanRequest $request, int $trainee, int $plan): RedirectResponse
    {
        $resolved = $this->access->resolveTrainee($request->user(), $trainee, CoachService::NUTRITION);
        $owned = $this->findOwned($request, $resolved->id, $plan);
        $this->plans->updateForCoach($request->user(), $owned->id, $request->validated());

        return redirect()->route('coach.trainees.show', $resolved->id)->with('success', __('Nutrition plan updated.'));
    }

    public function activate(Request $request, int $trainee, int $plan): RedirectResponse
    {
        return $this->setActive($request, $trainee, $plan, true);
    }

    public function deactivate(Request $request, int $trainee, int $plan): RedirectResponse
    {
        return $this->setActive($request, $trainee, $plan, false);
    }

    public function destroy(Request $request, int $trainee, int $plan): RedirectResponse
    {
        $resolved = $this->access->resolveTrainee($request->user(), $trainee, CoachService::NUTRITION);
        $owned = $this->findOwned($request, $resolved->id, $plan);
        $this->plans->deleteForCoach($request->user(), $owned->id);

        return redirect()->route('coach.trainees.show', $resolved->id)->with('success', __('Nutrition plan deleted.'));
    }

    private function setActive(Request $request, int $trainee, int $plan, bool $active): RedirectResponse
    {
        $resolved = $this->access->resolveTrainee($request->user(), $trainee, CoachService::NUTRITION);
        $owned = $this->findOwned($request, $resolved->id, $plan);
        $this->plans->setActiveForCoach($request->user(), $owned->id, $active);

        return back()->with('success', $active ? __('Nutrition plan activated.') : __('Nutrition plan deactivated.'));
    }

    private function findOwned(Request $request, int $traineeId, int $plan): NutritionPlan
    {
        return NutritionPlan::query()->authoredByCoachFor($request->user()->id, $traineeId)->findOrFail($plan);
    }

    /** @return array<string, mixed> */
    private function formData($trainee, ?NutritionPlan $plan): array
    {
        $initial = [['day_of_week' => null, 'meals' => []]];

        if ($plan) {
            $plan->load('days.meals.items');
            $this->totals->attach([$plan]);
            $initial = $plan->days->map(fn ($day) => [
                'day_of_week' => $day->day_of_week,
                'meals' => $day->meals->map(fn ($meal) => [
                    'name' => $meal->name,
                    'meal_time' => $meal->timeLabel(),
                    'notes' => $meal->notes,
                    'items' => $meal->items->map(fn ($item) => [
                        'food_id' => $item->food_id,
                        'food_portion_id' => $item->food_portion_id,
                        'grams' => $item->grams,
                        'food_name' => $item->food_name,
                        'quantity' => $item->quantity,
                        'unit' => $item->unit->value,
                        'kcal' => $item->kcal,
                        'protein_g' => $item->protein_g,
                        'carbs_g' => $item->carbs_g,
                        'fat_g' => $item->fat_g,
                    ])->all(),
                ])->all(),
            ])->all();
        }

        return [
            'trainee' => $trainee,
            'plan' => $plan,
            'units' => FoodUnit::values(),
            'initialDays' => old('days', $initial),
        ];
    }
}
