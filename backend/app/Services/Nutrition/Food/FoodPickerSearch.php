<?php

namespace App\Services\Nutrition\Food;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Food search for the nutrition plan picker. The matching is FoodSearch's (AR/EN names, aliases, normalization); this only
 * adds the personal order. Inside the same relevance it lists first the foods the user has already put in their own
 * plans (most recent first: trainee = plans they own, coach = plans they authored), then the foods used most across all
 * plans. Only the ORDER leaks popularity (no counts or other users' data are returned); `recently_used` is the
 * user's own history.
 */
class FoodPickerSearch
{
    /** Distinct trainees a food must appear for before it influences popularity ordering. */
    public const POPULAR_MIN_TRAINEES = 5;

    public function __construct(private readonly FoodSearch $search) {}

    /** @param  array{q?: string|null, locale?: string|null, kind?: string|null}  $filters */
    public function paginate(User $user, array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->query($user, $filters)->paginate($perPage);
    }

    /** @param  array{q?: string|null, locale?: string|null, kind?: string|null}  $filters */
    public function query(User $user, array $filters): Builder
    {
        $builder = $this->search->query($filters);
        $base = $builder->getQuery();

        if ($base->columns === null) {
            $builder->select('foods.*');
        }

        $builder->leftJoinSub($this->recent($user), 'rc', 'rc.food_id', '=', 'foods.id')
            ->leftJoinSub($this->popular(), 'pp', 'pp.food_id', '=', 'foods.id')
            ->addSelect(DB::raw('CASE WHEN rc.food_id IS NULL THEN 0 ELSE 1 END as recently_used'));

        // Relevance first (match tier, state, processed form, whole word); personal order breaks the remaining ties.
        $personal = [
            ['type' => 'Raw', 'sql' => 'CASE WHEN rc.food_id IS NULL THEN 1 ELSE 0 END'],
            ['type' => 'Raw', 'sql' => 'rc.last_used DESC'],
            ['type' => 'Raw', 'sql' => 'COALESCE(pp.uses, 0) DESC'],
        ];

        $orders = $base->orders ?? [];
        $at = 0;
        foreach ($orders as $index => $order) {
            if (($order['column'] ?? null) === 'r.whole_rank') {
                $at = $index + 1;
            }
        }
        $base->orders = [...array_slice($orders, 0, $at), ...$personal, ...array_slice($orders, $at)];

        return $builder;
    }

    /** food_id => last_used for the user's own live items. */
    private function recent(User $user): \Illuminate\Database\Query\Builder
    {
        $query = $this->items()->selectRaw('ni.food_id as food_id, MAX(ni.created_at) as last_used');

        if ($user->isCoach()) {
            $query->where('np.coach_id', $user->id);
        } elseif ($user->isTrainee()) {
            $query->where('np.trainee_id', $user->id)->whereNull('np.coach_id');
        } else {
            $query->whereRaw('1 = 0');
        }

        return $query;
    }

    /** food_id => number of live items across all plans (ordering only, never returned). */
    private function popular(): \Illuminate\Database\Query\Builder
    {
        // k-anonymity floor: a food only counts as popular once it appears in plans of at least
        // POPULAR_MIN_TRAINEES distinct trainees, so the order cannot reveal one person's choice.
        return $this->items()
            ->selectRaw('ni.food_id as food_id, COUNT(*) as uses')
            ->havingRaw('COUNT(DISTINCT np.trainee_id) >= ?', [self::POPULAR_MIN_TRAINEES]);
    }

    private function items(): \Illuminate\Database\Query\Builder
    {
        return DB::table('nutrition_items as ni')
            ->join('nutrition_meals as nm', 'nm.id', '=', 'ni.nutrition_meal_id')
            ->join('nutrition_plan_days as nd', 'nd.id', '=', 'nm.nutrition_plan_day_id')
            ->join('nutrition_plans as np', 'np.id', '=', 'nd.nutrition_plan_id')
            ->whereNotNull('ni.food_id')
            ->whereNull('ni.deleted_at')
            ->groupBy('ni.food_id');
    }
}
