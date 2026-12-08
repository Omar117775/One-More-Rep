<?php

namespace App\Services\Nutrition;

use App\Enums\Enums\AuditAction;
use App\Models\FoodLogEntry;
use App\Models\NutritionItem;
use App\Models\NutritionMeal;
use App\Models\NutritionMealLog;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Nutrition\Food\ActivePlanResolver;
use App\Services\Nutrition\Food\FoodLogService;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The trainee day checklist: the meals of the ACTIVE plan for a date (same plan resolution as the food log summary),
 * each eaten, skipped or not yet logged. "Eaten" also writes the meal food items to the food log through
 * FoodLogService (server-side nutrient snapshots). Items without a food database reference cannot be logged
 * (food_log_entries.food_id is required) and are skipped: the meal is still recorded as eaten.
 * Everything is scoped to the authenticated user; a meal that is not in the trainee active plan day is a 404.
 */
class NutritionDayService
{
    public function __construct(
        private readonly ActivePlanResolver $plans,
        private readonly FoodLogService $log,
        private readonly SubscriptionService $subscriptions,
        private readonly AuditLogger $audit,
        private readonly WaterService $water,
    ) {}

    /** @return array<string, mixed> */
    public function day(User $user, string $date): array
    {
        $resolved = $this->plans->mealsFor($user, $date);
        $logs = NutritionMealLog::query()->where('user_id', $user->id)->whereDate('logged_on', $date)->get()->keyBy('nutrition_meal_id');

        $meals = [];
        if ($resolved !== null) {
            foreach ($resolved[1] as $meal) {
                $logRow = $logs->get($meal->id);
                $meals[] = [
                    'id' => $meal->id,
                    'name' => $meal->name,
                    'meal_time' => $meal->timeLabel(),
                    'sort_order' => $meal->sort_order,
                    'planned' => $this->planned($meal),
                    'status' => $logRow?->status,
                    'log_id' => $logRow?->id,
                    'is_next' => false,
                ];
            }
            $this->markNext($user, $date, $meals);
        }

        return [
            'date' => $date,
            'plan' => $resolved === null ? null : ['id' => $resolved[0]->id, 'title' => $resolved[0]->title],
            'meals' => $meals,
            'water' => $this->water->day($user, $date),
        ];
    }

    /**
     * @return array{0: NutritionMealLog, 1: bool} the log and whether it was newly written (false = same status again)
     */
    public function setStatus(User $user, int $mealId, string $date, string $status, ?string $clientId): array
    {
        $date = $this->assertDate($user, $date);
        $clientId = $clientId !== null ? strtolower($clientId) : null;

        try {
            return DB::transaction(function () use ($user, $mealId, $date, $status, $clientId) {
                User::query()->whereKey($user->id)->lockForUpdate()->first();

                if ($clientId !== null && ($replay = $this->byClientId($user, $clientId))) {
                    if ($replay->nutrition_meal_id === $mealId && $replay->status === $status) {
                        return [$replay, false];
                    }

                    throw $this->clientIdConflict();
                }

                [$plan, $meal] = $this->resolveMeal($user, $mealId, $date);

                $existing = $this->activeLog($user, $mealId, $date);
                if ($existing !== null && $existing->status === $status) {
                    return [$existing, false];
                }
                if ($existing !== null) {
                    $this->remove($user, $existing);
                }

                $row = new NutritionMealLog;
                $row->forceFill([
                    'user_id' => $user->id,
                    'nutrition_meal_id' => $meal->id,
                    'nutrition_plan_id' => $plan->id,
                    'logged_on' => $date,
                    'status' => $status,
                    'meal_name_snapshot' => $meal->name,
                    'meal_time_snapshot' => $meal->meal_time,
                    'client_entry_id' => $clientId,
                ])->save();

                if ($status === NutritionMealLog::STATUS_EATEN) {
                    $this->logItems($user, $meal, $row, $date);
                }

                return [$row, true];
            });
        } catch (UniqueConstraintViolationException $e) {
            $byClient = $clientId !== null ? $this->byClientId($user, $clientId) : null;
            if ($byClient !== null) {
                if ($byClient->nutrition_meal_id === $mealId && $byClient->status === $status) {
                    return [$byClient, false];
                }

                throw $this->clientIdConflict();
            }

            $existing = $this->activeLog($user, $mealId, $date);
            if ($existing !== null && $existing->status === $status) {
                return [$existing, false];
            }

            throw $e;
        }
    }

    private function clientIdConflict(): ValidationException
    {
        return ValidationException::withMessages(['client_entry_id' => __('This client_entry_id was already used for a different request.')]);
    }

    /** Undo: soft-delete the active log and exactly its linked food log entries. 404 when there is none. */
    public function undo(User $user, int $mealId, string $date): void
    {
        $date = $this->assertDate($user, $date);

        DB::transaction(function () use ($user, $mealId, $date) {
            User::query()->whereKey($user->id)->lockForUpdate()->first();
            $existing = $this->activeLog($user, $mealId, $date);
            if ($existing === null) {
                throw new ModelNotFoundException;
            }
            $this->remove($user, $existing);
        });
    }

    /** Trainee today +/- 1 day in the trainee timezone. */
    public function assertDate(User $user, string $date): string
    {
        $tz = $this->subscriptions->timezoneFor($user);
        $today = CarbonImmutable::now($tz)->startOfDay();
        $day = CarbonImmutable::createFromFormat('Y-m-d', $date, $tz)->startOfDay();

        if ($day->lt($today->subDay()) || $day->gt($today->addDay())) {
            throw ValidationException::withMessages(['date' => __('The date must be within one day of today.')]);
        }

        return $day->toDateString();
    }

    /** @return array{0: NutritionPlan, 1: NutritionMeal} */
    private function resolveMeal(User $user, int $mealId, string $date): array
    {
        $resolved = $this->plans->mealsFor($user, $date);
        $meal = $resolved === null ? null : $resolved[1]->firstWhere('id', $mealId);
        if ($resolved === null || $meal === null) {
            throw new ModelNotFoundException;
        }

        return [$resolved[0], $meal];
    }

    private function activeLog(User $user, int $mealId, string $date): ?NutritionMealLog
    {
        return NutritionMealLog::query()->where('user_id', $user->id)->where('nutrition_meal_id', $mealId)->whereDate('logged_on', $date)->first();
    }

    private function byClientId(User $user, string $clientId): ?NutritionMealLog
    {
        return NutritionMealLog::query()->where('user_id', $user->id)->where('client_entry_id', $clientId)->first();
    }

    /** Soft-delete a log and exactly the food log entries it created. */
    private function remove(User $user, NutritionMealLog $row): void
    {
        FoodLogEntry::query()->where('user_id', $user->id)->where('nutrition_meal_log_id', $row->id)->get()->each(function (FoodLogEntry $entry) use ($user) {
            $entry->delete();
            $this->audit->log($user, AuditAction::FOOD_LOG_DELETED->value, $entry, ['via' => 'nutrition_meal_log']);
        });
        $row->delete();
    }

    private function logItems(User $user, NutritionMeal $meal, NutritionMealLog $row, string $date): void
    {
        $slot = $this->slotFor($meal->timeLabel());

        /** @var NutritionItem $item */
        foreach ($meal->items as $item) {
            if ($item->food_id === null || $item->grams === null || $item->grams <= 0) {
                continue;
            }

            try {
                $this->log->create($user, ['food_id' => $item->food_id, 'grams' => $item->grams, 'meal' => $slot, 'date' => $date], mealLogId: $row->id);
            } catch (ValidationException) {
                // The food is no longer available (inactive or removed): the item cannot be logged, the rest still is.
                continue;
            }
        }
    }

    /** Meal slot from the planned time; no time means "other". */
    private function slotFor(?string $time): string
    {
        if ($time === null) {
            return 'other';
        }

        return match (true) {
            $time < '11:00' => 'breakfast',
            $time < '15:00' => 'lunch',
            $time < '18:00' => 'snack',
            default => 'dinner',
        };
    }

    /** @return array<string, float>|null */
    private function planned(NutritionMeal $meal): ?array
    {
        if ($meal->items->isEmpty()) {
            return null;
        }

        return [
            'kcal' => round((float) $meal->items->sum('kcal'), 1),
            'protein_g' => round((float) $meal->items->sum('protein_g'), 1),
            'carbs_g' => round((float) $meal->items->sum('carbs_g'), 1),
            'fat_g' => round((float) $meal->items->sum('fat_g'), 1),
        ];
    }

    /**
     * The first unlogged meal whose time has not passed (today only), else the first unlogged meal.
     *
     * @param  array<int, array<string, mixed>>  $meals
     */
    private function markNext(User $user, string $date, array &$meals): void
    {
        $tz = $this->subscriptions->timezoneFor($user);
        $now = CarbonImmutable::now($tz);
        $isToday = $now->toDateString() === $date;

        $pick = null;
        foreach ($meals as $i => $meal) {
            if ($meal['status'] !== null) {
                continue;
            }
            $pick ??= $i;
            if ($isToday && $meal['meal_time'] !== null && $meal['meal_time'] >= $now->format('H:i')) {
                $pick = $i;
                break;
            }
        }

        if ($pick !== null) {
            $meals[$pick]['is_next'] = true;
        }
    }
}
