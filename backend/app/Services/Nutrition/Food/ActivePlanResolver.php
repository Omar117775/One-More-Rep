<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\NutritionSource;
use App\Models\NutritionMeal;
use App\Models\NutritionPlan;
use App\Models\ServiceEntitlement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which nutrition plans apply to a trainee on a date: the trainee own ACTIVE plans inside their date window, a live
 * coach plan first (owner rule). A coach plan only counts while its relationship is active and the coach nutrition
 * entitlement is live. Shared by the daily summary and the day tracker so both always agree.
 */
class ActivePlanResolver
{
    /** @return Collection<int, NutritionPlan> live plans in priority order */
    public function livePlans(User $user, string $date): Collection
    {
        return NutritionPlan::query()
            ->where('trainee_id', $user->id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $date))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date))
            ->orderByRaw("CASE WHEN source = 'coach' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get()
            ->filter(fn (NutritionPlan $plan) => $plan->source !== NutritionSource::COACH || $this->coachPlanIsLive($plan))
            ->values();
    }

    /**
     * Meals (with items) of the first live plan that has meals on the ISO weekday of the date. An every-day row
     * (day_of_week NULL) applies to all days.
     *
     * @return array{0: NutritionPlan, 1: EloquentCollection<int, NutritionMeal>}|null
     */
    public function mealsFor(User $user, string $date): ?array
    {
        $dow = CarbonImmutable::createFromFormat('Y-m-d', $date)->dayOfWeekIso;

        foreach ($this->livePlans($user, $date) as $plan) {
            $meals = NutritionMeal::query()
                ->whereHas('day', fn ($q) => $q->where('nutrition_plan_id', $plan->id)
                    ->where(fn ($q) => $q->whereNull('day_of_week')->orWhere('day_of_week', $dow)))
                ->with('items')
                ->orderBy('sort_order')->orderBy('id')
                ->get();

            if ($meals->isNotEmpty()) {
                return [$plan, $meals];
            }
        }

        return null;
    }

    private function coachPlanIsLive(NutritionPlan $plan): bool
    {
        if ($plan->relationship_id === null) {
            return false;
        }

        $active = DB::table('coach_trainee_relationships')
            ->where('id', $plan->relationship_id)->where('status', 'active')->whereNull('ended_at')->exists();

        return $active && ServiceEntitlement::query()->live()
            ->where('relationship_id', $plan->relationship_id)
            ->where('service', CoachService::NUTRITION->value)
            ->exists();
    }
}
