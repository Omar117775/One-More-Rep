<?php

namespace App\Services\Nutrition;

use App\Models\NutritionMeal;
use App\Models\NutritionPlan;
use App\Models\NutritionPlanDay;
use Illuminate\Support\Facades\DB;

/**
 * Computed (never stored) kcal/macro totals per meal, day and plan, from ONE aggregated query that only
 * counts live (not soft-deleted) items, meals and days. Item values are for the stated quantity.
 * A plan total is the sum of its day rows (an every-day row counts once).
 */
class NutritionTotals
{
    private const FIELDS = ['kcal', 'protein_g', 'carbs_g', 'fat_g'];

    /**
     * @param  list<int>  $planIds
     * @return array{plans: array<int, array>, days: array<int, array>, meals: array<int, array>}
     */
    public function forPlans(array $planIds): array
    {
        $out = ['plans' => [], 'days' => [], 'meals' => []];

        if ($planIds === []) {
            return $out;
        }

        $rows = DB::table('nutrition_items as i')
            ->join('nutrition_meals as m', 'm.id', '=', 'i.nutrition_meal_id')
            ->join('nutrition_plan_days as d', 'd.id', '=', 'm.nutrition_plan_day_id')
            ->whereIn('d.nutrition_plan_id', $planIds)
            ->whereNull('i.deleted_at')
            ->whereNull('m.deleted_at')
            ->whereNull('d.deleted_at')
            ->groupBy('d.nutrition_plan_id', 'd.id', 'm.id')
            ->selectRaw('d.nutrition_plan_id as plan_id, d.id as day_id, m.id as meal_id, SUM(i.kcal) as kcal, SUM(i.protein_g) as protein_g, SUM(i.carbs_g) as carbs_g, SUM(i.fat_g) as fat_g, COUNT(i.id) as item_count')
            ->get();

        foreach ($rows as $row) {
            foreach ([['plans', $row->plan_id], ['days', $row->day_id], ['meals', $row->meal_id]] as [$level, $id]) {
                $out[$level][(int) $id] ??= $this->zero();

                foreach (self::FIELDS as $field) {
                    $out[$level][(int) $id][$field] += (float) $row->{$field};
                }
                $out[$level][(int) $id]['item_count'] += (int) $row->item_count;
            }
        }

        foreach (['plans', 'days', 'meals'] as $level) {
            foreach ($out[$level] as $id => $totals) {
                $out[$level][$id] = $this->rounded($totals);
            }
        }

        return $out;
    }

    /**
     * Attach totals to plans (and to their days and meals when those relations are loaded).
     *
     * @param  iterable<NutritionPlan>  $plans
     */
    public function attach(iterable $plans): void
    {
        $plans = $plans instanceof \Traversable ? iterator_to_array($plans, false) : array_values($plans);
        $totals = $this->forPlans(array_map(fn (NutritionPlan $plan) => $plan->id, $plans));
        $zero = $this->rounded($this->zero());
        $dayCounts = $this->dayCounts(array_map(fn (NutritionPlan $plan) => $plan->id, $plans));

        foreach ($plans as $plan) {
            $plan->computedTotals = $totals['plans'][$plan->id] ?? $zero;
            $plan->computedSummary = $this->summary($plan->computedTotals, $dayCounts[$plan->id] ?? null);

            if (! $plan->relationLoaded('days')) {
                continue;
            }

            /** @var NutritionPlanDay $day */
            foreach ($plan->days as $day) {
                $day->computedTotals = $totals['days'][$day->id] ?? $zero;

                if (! $day->relationLoaded('meals')) {
                    continue;
                }

                /** @var NutritionMeal $meal */
                foreach ($day->meals as $meal) {
                    $meal->computedTotals = $totals['meals'][$meal->id] ?? $zero;
                }
            }
        }
    }

    /**
     * Live day rows per plan, in one aggregated query.
     *
     * @param  list<int>  $planIds
     * @return array<int, array{count: int, null_days: int}>
     */
    private function dayCounts(array $planIds): array
    {
        if ($planIds === []) {
            return [];
        }

        $out = [];
        $rows = DB::table('nutrition_plan_days')
            ->whereIn('nutrition_plan_id', $planIds)
            ->whereNull('deleted_at')
            ->groupBy('nutrition_plan_id')
            ->selectRaw('nutrition_plan_id, COUNT(*) as day_count, SUM(CASE WHEN day_of_week IS NULL THEN 1 ELSE 0 END) as null_days')
            ->get();

        foreach ($rows as $row) {
            $out[(int) $row->nutrition_plan_id] = ['count' => (int) $row->day_count, 'null_days' => (int) $row->null_days];
        }

        return $out;
    }

    /**
     * An every-day plan (single day row with NULL day_of_week) shows that day's totals; otherwise the plan total
     * is averaged over its day rows. Null when there are no days.
     *
     * @param  array<string, float|int>  $planTotals
     * @param  array{count: int, null_days: int}|null  $days
     * @return array{day_count: int, every_day: bool, per_day_totals: array<string, float>|null}
     */
    private function summary(array $planTotals, ?array $days): array
    {
        $count = $days['count'] ?? 0;
        $everyDay = $count === 1 && ($days['null_days'] ?? 0) === 1;

        if ($count === 0) {
            return ['day_count' => 0, 'every_day' => false, 'per_day_totals' => null];
        }

        $perDay = [];
        foreach (self::FIELDS as $field) {
            $perDay[$field] = round($everyDay ? (float) $planTotals[$field] : (float) $planTotals[$field] / $count, 2);
        }

        return ['day_count' => $count, 'every_day' => $everyDay, 'per_day_totals' => $perDay];
    }

    /** @return array<string, float|int> */
    private function zero(): array
    {
        return ['kcal' => 0.0, 'protein_g' => 0.0, 'carbs_g' => 0.0, 'fat_g' => 0.0, 'item_count' => 0];
    }

    /** @return array<string, float|int> */
    private function rounded(array $totals): array
    {
        foreach (self::FIELDS as $field) {
            $totals[$field] = round($totals[$field], 2);
        }

        return $totals;
    }
}
