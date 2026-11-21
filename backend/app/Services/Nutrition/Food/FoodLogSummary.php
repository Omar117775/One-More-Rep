<?php

namespace App\Services\Nutrition\Food;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\NutritionSource;
use App\Models\NutritionPlan;
use App\Models\ServiceEntitlement;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Daily totals versus targets. Targets are never invented: they are the item totals of the trainee own ACTIVE
 * nutrition plan for that weekday, or null. A live coach plan has priority over the trainee or AI plan (owner rule).
 * A coach plan only counts while its relationship is active and the coach nutrition entitlement is live.
 */
class FoodLogSummary
{
    public function __construct(
        private readonly FoodLogService $log,
        private readonly NutritionEngine $engine,
    ) {}

    /** @return array<string, mixed> */
    public function forDate(User $user, string $date): array
    {
        $entries = $this->log->entriesOn($user, $date);
        $totals = $this->log->totals($entries);
        $target = $this->target($user, $date);

        return [
            'date' => $date,
            'entry_count' => $entries->count(),
            'totals' => $totals,
            'plan' => $target['plan'] ?? null,
            'targets' => $target['targets'] ?? null,
            'remaining' => isset($target['targets']) ? $this->engine->remaining($totals, $target['targets']) : null,
        ];
    }

    /** @return array{plan: array<string, mixed>, targets: array<string, float>}|null */
    private function target(User $user, string $date): ?array
    {
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date);
        $dow = $day->dayOfWeekIso;

        $plans = NutritionPlan::query()
            ->where('trainee_id', $user->id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_on')->orWhereDate('starts_on', '<=', $date))
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date))
            ->orderByRaw("CASE WHEN source = 'coach' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get();

        foreach ($plans as $plan) {
            if ($plan->source === NutritionSource::COACH && ! $this->coachPlanIsLive($plan)) {
                continue;
            }

            $targets = $this->dayTargets($plan->id, $dow);
            if ($targets !== null) {
                return ['plan' => ['id' => $plan->id, 'source' => $plan->source->value, 'title' => $plan->title], 'targets' => $targets];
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

    /**
     * Item totals of the plan day rows that apply to this ISO weekday (an every-day row applies to all). Null when
     * the plan has no items on that day: no target is better than an invented one.
     *
     * @return array<string, float>|null
     */
    private function dayTargets(int $planId, int $dow): ?array
    {
        $row = DB::table('nutrition_items as i')
            ->join('nutrition_meals as m', 'm.id', '=', 'i.nutrition_meal_id')
            ->join('nutrition_plan_days as d', 'd.id', '=', 'm.nutrition_plan_day_id')
            ->where('d.nutrition_plan_id', $planId)
            ->where(fn ($q) => $q->whereNull('d.day_of_week')->orWhere('d.day_of_week', $dow))
            ->whereNull('i.deleted_at')->whereNull('m.deleted_at')->whereNull('d.deleted_at')
            ->selectRaw('COUNT(i.id) as items, SUM(i.kcal) as kcal, SUM(i.protein_g) as protein_g, SUM(i.carbs_g) as carbs_g, SUM(i.fat_g) as fat_g')
            ->first();

        if ($row === null || (int) $row->items === 0) {
            return null;
        }

        return [
            'kcal' => (float) $this->engine->round('kcal', (float) $row->kcal),
            'protein_g' => $this->engine->round('protein_g', (float) $row->protein_g),
            'carbs_g' => $this->engine->round('carbs_g', (float) $row->carbs_g),
            'fat_g' => $this->engine->round('fat_g', (float) $row->fat_g),
        ];
    }
}
