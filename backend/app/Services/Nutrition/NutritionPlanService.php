<?php

namespace App\Services\Nutrition;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\NutritionSource;
use App\Models\CoachTraineeRelationship;
use App\Models\NutritionItem;
use App\Models\NutritionMeal;
use App\Models\NutritionPlan;
use App\Models\NutritionPlanDay;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Coaching\CoachServiceAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Nutrition plan writes (M7). Two authors only:
 *  - a coach, for a trainee with an ACTIVE relationship and a live NUTRITION entitlement (re-checked
 *    under lock), only on their own coach-source plans;
 *  - the trainee, only on their own trainee-source plans.
 * Source, coach, trainee and relationship are always derived here, never taken from the client. `ai` is created only
 * by createOwnFromAi (Spartan AI adoption, owner decision 2026-11-04); no request payload can select it.
 * Lock order: trainee row, then (create) relationship row or (update) plan row.
 * Header edits are in place; a tree change soft-deletes the replaced days/meals/items and inserts new rows.
 */
class NutritionPlanService
{
    public const HEADER_FIELDS = ['title', 'notes', 'starts_on', 'ends_on'];

    /** Live (not deleted) plans: per trainee for trainee-source plans, per coach-trainee pair for coach plans. */
    public const MAX_LIVE_PLANS = 20;

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly CoachServiceAccess $access,
        private readonly NutritionTotals $totals,
        private readonly NutritionItemFoodResolver $foodItems,
    ) {}

    // ------------------------------------------------------------------ coach

    public function createForCoach(User $coach, User $trainee, array $data): NutritionPlan
    {
        return DB::transaction(function () use ($coach, $trainee, $data) {
            $lockedTrainee = User::query()->lockForUpdate()->findOrFail($trainee->id);
            $relationship = $this->liveNutritionRelationship($coach, $lockedTrainee);

            $live = NutritionPlan::query()->authoredByCoachFor($coach->id, $lockedTrainee->id)->count();
            $this->assertUnderPlanCap($live);

            $plan = (new NutritionPlan)->forceFill([
                'trainee_id' => $lockedTrainee->id,
                'source' => NutritionSource::COACH,
                'coach_id' => $coach->id,
                'relationship_id' => $relationship->id,
                'title' => $data['title'],
                'notes' => $data['notes'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'starts_on' => $data['starts_on'] ?? null,
                'ends_on' => $data['ends_on'] ?? null,
            ]);
            $plan->save();

            $counts = $this->insertTree($plan, $data['days']);
            $this->auditLogger->log($coach, AuditAction::NUTRITION_PLAN_CREATED->value, $plan, $this->meta($plan) + $counts);

            return $this->load($plan);
        }, 3);
    }

    public function updateForCoach(User $coach, int $planId, array $data): NutritionPlan
    {
        return $this->mutateCoachPlan($coach, $planId, fn (NutritionPlan $plan) => $this->applyUpdate($coach, $plan, $data));
    }

    public function setActiveForCoach(User $coach, int $planId, bool $active): NutritionPlan
    {
        return $this->mutateCoachPlan($coach, $planId, fn (NutritionPlan $plan) => $this->applyUpdate($coach, $plan, ['is_active' => $active]));
    }

    public function deleteForCoach(User $coach, int $planId): void
    {
        $this->mutateCoachPlan($coach, $planId, fn (NutritionPlan $plan) => $this->softDeletePlan($coach, $plan));
    }

    // ---------------------------------------------------------------- trainee

    public function createOwn(User $trainee, array $data): NutritionPlan
    {
        return $this->persistOwn($trainee, $data, NutritionSource::TRAINEE);
    }

    /** The only path that writes source `ai`: a validated Spartan AI plan saved as the trainee's own plan. */
    public function createOwnFromAi(User $trainee, array $data): NutritionPlan
    {
        return $this->persistOwn($trainee, $data, NutritionSource::AI);
    }

    private function persistOwn(User $trainee, array $data, NutritionSource $source): NutritionPlan
    {
        return DB::transaction(function () use ($trainee, $data, $source) {
            $locked = User::query()->lockForUpdate()->findOrFail($trainee->id);

            if (! $locked->isTrainee()) {
                throw new AuthorizationException(__('Only trainees can create their own nutrition plans.'));
            }

            $this->assertUnderPlanCap(NutritionPlan::query()->ownedByTrainee($locked->id)->count());

            $plan = (new NutritionPlan)->forceFill([
                'trainee_id' => $locked->id,
                'source' => $source,
                'coach_id' => null,
                'relationship_id' => null,
                'title' => $data['title'],
                'notes' => $data['notes'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'starts_on' => $data['starts_on'] ?? null,
                'ends_on' => $data['ends_on'] ?? null,
            ]);
            $plan->save();

            $counts = $this->insertTree($plan, $data['days'], $source === NutritionSource::AI);
            $this->auditLogger->log($locked, AuditAction::NUTRITION_PLAN_CREATED->value, $plan, $this->meta($plan) + $counts);

            return $this->load($plan);
        }, 3);
    }

    public function updateOwn(User $trainee, int $planId, array $data): NutritionPlan
    {
        return $this->mutateOwnPlan($trainee, $planId, fn (NutritionPlan $plan) => $this->applyUpdate($trainee, $plan, $data));
    }

    public function deleteOwn(User $trainee, int $planId): void
    {
        $this->mutateOwnPlan($trainee, $planId, fn (NutritionPlan $plan) => $this->softDeletePlan($trainee, $plan));
    }

    // ------------------------------------------------------------------ shared

    /** Lock trainee, then the coach's own plan; the live relationship + entitlement is re-checked under the lock. */
    private function mutateCoachPlan(User $coach, int $planId, callable $callback): mixed
    {
        $traineeId = NutritionPlan::query()
            ->where('source', NutritionSource::COACH->value)
            ->where('coach_id', $coach->id)
            ->findOrFail($planId)
            ->trainee_id;

        return DB::transaction(function () use ($coach, $planId, $traineeId, $callback) {
            $trainee = User::query()->lockForUpdate()->findOrFail($traineeId);
            $plan = NutritionPlan::query()
                ->authoredByCoachFor($coach->id, $trainee->id)
                ->lockForUpdate()
                ->findOrFail($planId);

            if (! $this->mayCoach($coach, $trainee)) {
                throw new AuthorizationException(__('This action is unauthorized.'));
            }

            return $callback($plan);
        }, 3);
    }

    private function mutateOwnPlan(User $trainee, int $planId, callable $callback): mixed
    {
        return DB::transaction(function () use ($trainee, $planId, $callback) {
            $locked = User::query()->lockForUpdate()->findOrFail($trainee->id);
            $plan = NutritionPlan::query()->ownedByTrainee($locked->id)->lockForUpdate()->findOrFail($planId);

            return $callback($plan);
        }, 3);
    }

    private function assertUnderPlanCap(int $live): void
    {
        if ($live >= self::MAX_LIVE_PLANS) {
            throw ValidationException::withMessages([
                'plan' => __('At most :max nutrition plans are allowed here. Delete one first.', ['max' => self::MAX_LIVE_PLANS]),
            ]);
        }
    }

    private function mayCoach(User $coach, User $trainee): bool
    {
        return $coach->isCoach()
            && $trainee->is_active
            && $trainee->isTrainee()
            && $this->access->allows($coach, $trainee, CoachService::NUTRITION);
    }

    /** The active relationship holding a live nutrition entitlement, locked; otherwise unauthorized. */
    private function liveNutritionRelationship(User $coach, User $trainee): CoachTraineeRelationship
    {
        if (! $this->mayCoach($coach, $trainee)) {
            throw new AuthorizationException(__('This action is unauthorized.'));
        }

        $relationship = CoachTraineeRelationship::query()
            ->where('coach_id', $coach->id)
            ->where('trainee_id', $trainee->id)
            ->active()
            ->holdingService(CoachService::NUTRITION)
            ->lockForUpdate()
            ->first();

        if (! $relationship) {
            throw new AuthorizationException(__('This action is unauthorized.'));
        }

        return $relationship;
    }

    private function applyUpdate(User $actor, NutritionPlan $plan, array $data): NutritionPlan
    {
        $header = array_intersect_key($data, array_flip(self::HEADER_FIELDS));
        $startsOn = array_key_exists('starts_on', $header) ? $header['starts_on'] : $plan->starts_on?->toDateString();
        $endsOn = array_key_exists('ends_on', $header) ? $header['ends_on'] : $plan->ends_on?->toDateString();

        if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
            throw ValidationException::withMessages(['ends_on' => __('The end date must be on or after the start date.')]);
        }

        $plan->forceFill($header);
        $headerChanged = $plan->isDirty();

        $activeChanged = false;
        if (array_key_exists('is_active', $data) && (bool) $data['is_active'] !== (bool) $plan->is_active) {
            $plan->forceFill(['is_active' => (bool) $data['is_active']]);
            $activeChanged = true;
        }

        $plan->save();

        $meta = $this->meta($plan);

        if ($headerChanged) {
            $this->auditLogger->log($actor, AuditAction::NUTRITION_PLAN_UPDATED->value, $plan, $meta + ['fields' => array_keys($header)]);
        }

        if ($activeChanged) {
            $action = $plan->is_active ? AuditAction::NUTRITION_PLAN_ACTIVATED : AuditAction::NUTRITION_PLAN_DEACTIVATED;
            $this->auditLogger->log($actor, $action->value, $plan, $meta);
        }

        if (array_key_exists('days', $data)) {
            $plan->touch(); // a content edit moves updated_at even when no header field changed
            $replaced = $this->softDeleteTree($plan, $actor);
            $counts = $this->insertTree($plan, $data['days']);
            $this->auditLogger->log($actor, AuditAction::NUTRITION_PLAN_TREE_REPLACED->value, $plan, $meta + $counts + [
                'replaced_days' => $replaced['days'],
                'replaced_meals' => $replaced['meals'],
                'replaced_items' => $replaced['items'],
            ]);
        }

        return $this->load($plan);
    }

    private function softDeletePlan(User $actor, NutritionPlan $plan): null
    {
        $this->softDeleteTree($plan, $actor);
        $plan->softDeleteBy($actor->id);
        $this->auditLogger->log($actor, AuditAction::NUTRITION_PLAN_DELETED->value, $plan, $this->meta($plan));

        return null;
    }

    /**
     * Soft-deletes every live day, meal and item of the plan, stamping the actor in the same UPDATE as
     * deleted_at so the deleted_by CHECK always holds.
     *
     * @return array{days: int, meals: int, items: int}
     */
    private function softDeleteTree(NutritionPlan $plan, User $actor): array
    {
        $dayIds = NutritionPlanDay::query()->where('nutrition_plan_id', $plan->id)->pluck('id')->all();
        $mealIds = NutritionMeal::query()->whereIn('nutrition_plan_day_id', $dayIds)->pluck('id')->all();
        $now = now();
        $stamp = ['deleted_at' => $now, 'deleted_by' => $actor->id, 'updated_at' => $now];

        return [
            'items' => NutritionItem::query()->whereIn('nutrition_meal_id', $mealIds)->update($stamp),
            'meals' => NutritionMeal::query()->whereIn('id', $mealIds)->update($stamp),
            'days' => NutritionPlanDay::query()->whereIn('id', $dayIds)->update($stamp),
        ];
    }

    /**
     * Inserts the new tree. Meals and items are re-numbered 0..n in the supplied sort order, so the
     * per-day unique sort_order can never collide.
     *
     * @return array{days: int, meals: int, items: int}
     */
    private function insertTree(NutritionPlan $plan, array $days, bool $lenientFoods = false): array
    {
        $this->assertDayShape($days);
        // Food items: grams and macros are computed here from the food database; client values are never stored.
        $days = $this->foodItems->resolveTree($days, $lenientFoods);
        $counts = ['days' => 0, 'meals' => 0, 'items' => 0];

        foreach ($days as $dayData) {
            $day = (new NutritionPlanDay)->forceFill([
                'nutrition_plan_id' => $plan->id,
                'day_of_week' => $dayData['day_of_week'] ?? null,
            ]);
            $day->save();
            $counts['days']++;

            foreach ($this->ordered($dayData['meals']) as $mealIndex => $mealData) {
                $meal = (new NutritionMeal)->forceFill([
                    'nutrition_plan_day_id' => $day->id,
                    'name' => $mealData['name'],
                    'meal_time' => $mealData['meal_time'] ?? null,
                    'sort_order' => $mealIndex,
                    'notes' => $mealData['notes'] ?? null,
                ]);
                $meal->save();
                $counts['meals']++;

                $now = now();
                $rows = [];

                foreach ($this->ordered($mealData['items']) as $itemIndex => $itemData) {
                    $rows[] = [
                        'nutrition_meal_id' => $meal->id,
                        'food_id' => $itemData['food_id'],
                        'food_portion_id' => $itemData['food_portion_id'],
                        'food_name' => $itemData['food_name'],
                        'quantity' => $itemData['quantity'],
                        'unit' => $itemData['unit'],
                        'grams' => $itemData['grams'],
                        'kcal' => $itemData['kcal'],
                        'protein_g' => $itemData['protein_g'],
                        'carbs_g' => $itemData['carbs_g'],
                        'fat_g' => $itemData['fat_g'],
                        'sort_order' => $itemIndex,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                // One INSERT per meal. Only whitelisted columns above are written: smuggled ids are ignored.
                DB::table('nutrition_items')->insert($rows);
                $counts['items'] += count($rows);
            }
        }

        return $counts;
    }

    /** One every-day row (NULL) OR 1..7 distinct specific days, never both. */
    private function assertDayShape(array $days): void
    {
        $values = array_map(fn (array $day) => $day['day_of_week'] ?? null, $days);
        $everyDay = count(array_filter($values, fn ($v) => $v === null));
        $specific = array_filter($values, fn ($v) => $v !== null);

        $invalid = $days === []
            || ($everyDay > 0 && count($values) > 1)
            || count($specific) !== count(array_unique($specific))
            || array_filter($specific, fn ($v) => (int) $v < 1 || (int) $v > 7) !== [];

        if ($invalid) {
            throw ValidationException::withMessages([
                'days' => __('Use either one every-day row, or up to seven distinct days of the week (1 = Monday ... 7 = Sunday).'),
            ]);
        }
    }

    /** @return list<array> */
    private function ordered(array $rows): array
    {
        $indexed = array_values($rows);
        usort($indexed, fn (array $a, array $b) => (int) ($a['sort_order'] ?? 0) <=> (int) ($b['sort_order'] ?? 0));

        return $indexed;
    }

    /** IDs only: never titles, notes or food names. */
    private function meta(NutritionPlan $plan): array
    {
        return [
            'source' => $plan->source instanceof NutritionSource ? $plan->source->value : $plan->source,
            'trainee_id' => $plan->trainee_id,
            'coach_id' => $plan->coach_id,
            'relationship_id' => $plan->relationship_id,
        ];
    }

    private function load(NutritionPlan $plan): NutritionPlan
    {
        $fresh = NutritionPlan::query()->with('days.meals.items', 'adoption')->findOrFail($plan->id);
        $this->totals->attach([$fresh]);

        return $fresh;
    }
}
