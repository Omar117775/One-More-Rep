<?php

namespace App\Services\AI;

use App\Enums\Enums\AuditAction;
use App\Exceptions\AI\AiInvalidOutputException;
use App\Exceptions\AI\AiSafetyViolationException;
use App\Exceptions\ApiException;
use App\Models\AiMessage;
use App\Models\AiPlanAdoption;
use App\Models\Exercise;
use App\Models\NutritionPlan;
use App\Models\User;
use App\Models\WorkoutProgram;
use App\Services\AI\Parsers\WorkoutPlanParser;
use App\Services\AI\Plans\NutritionPlanResolver;
use App\Services\Audit\AuditLogger;
use App\Services\Nutrition\NutritionPlanService;
use App\Services\Nutrition\NutritionTotals;
use App\Services\Training\WorkoutProgramService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * P9: saves an assistant plan as the trainee's OWN plan (owner decision 2026-11-04). Only the owner of the message
 * can adopt it; the stored structure is re-validated first; the program/plan goes through the same services (caps,
 * custom-exercise quota, totals) as hand-made ones and is never assigned to a coach. Idempotent per message and
 * type: the message row is locked, an existing adoption is returned, and UNIQUE (message, type) is the backstop.
 */
class PlanAdoptionService
{
    public function __construct(
        private readonly WorkoutProgramService $programs,
        private readonly NutritionPlanService $nutrition,
        private readonly NutritionTotals $totals,
        private readonly WorkoutPlanParser $workoutParser,
        private readonly NutritionPlanResolver $nutritionResolver,
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @return array{program: WorkoutProgram, created: bool} */
    public function adoptWorkout(User $user, int $messageId): array
    {
        return DB::transaction(function () use ($user, $messageId) {
            $message = $this->lockOwnedPlanMessage($user, $messageId, AiMessage::KIND_WORKOUT_PLAN);
            $existing = AiPlanAdoption::query()->where('ai_message_id', $message->id)->where('plan_type', AiPlanAdoption::TYPE_WORKOUT)->first();

            if ($existing !== null) {
                return ['program' => $this->loadProgram($user, (int) $existing->workout_program_id), 'created' => false];
            }

            $plan = $this->revalidate(fn () => $this->workoutParser->parse((array) $message->structured, 422));
            $program = $this->programs->createOwn($user, $this->workoutPayload($plan), WorkoutProgram::ORIGIN_AI);

            $this->record($user, $message, AiPlanAdoption::TYPE_WORKOUT, ['workout_program_id' => $program->id], $program);

            return ['program' => $program, 'created' => true];
        }, 3);
    }

    /** @return array{plan: NutritionPlan, created: bool} */
    public function adoptNutrition(User $user, int $messageId): array
    {
        return DB::transaction(function () use ($user, $messageId) {
            $message = $this->lockOwnedPlanMessage($user, $messageId, AiMessage::KIND_NUTRITION_PLAN);
            $existing = AiPlanAdoption::query()->where('ai_message_id', $message->id)->where('plan_type', AiPlanAdoption::TYPE_NUTRITION)->first();

            if ($existing !== null) {
                $plan = NutritionPlan::query()->ownedByTrainee($user->id)->with('days.meals.items', 'adoption')->find($existing->nutrition_plan_id);

                if ($plan === null) {
                    // The adopted plan was soft-deleted by the user: the adoption is spent, a new copy is not created silently.
                    throw ValidationException::withMessages(['message' => __('This plan was already saved and later deleted.')]);
                }

                $this->totals->attach([$plan]);

                return ['plan' => $plan, 'created' => false];
            }

            // Plans stored before nutrition values came from the food database carry model-invented numbers: never adopted.
            if (($message->structured['nutrition_source'] ?? null) !== NutritionPlanResolver::SOURCE) {
                throw new ApiException(409, __('This plan was created with an older version and its nutrition values are not verified. Ask Spartan AI to create it again.'), 'ai_plan_outdated');
            }

            $plan = $this->revalidate(fn () => $this->nutritionResolver->revalidate((array) $message->structured, 422));
            $created = $this->nutrition->createOwnFromAi($user, $this->nutritionPayload($plan));

            $this->record($user, $message, AiPlanAdoption::TYPE_NUTRITION, ['nutrition_plan_id' => $created->id], $created);

            return ['plan' => $created, 'created' => true];
        }, 3);
    }

    /** The assistant message of THIS user's live conversation, locked. Anything else is the same 404. */
    private function lockOwnedPlanMessage(User $user, int $messageId, string $kind): AiMessage
    {
        $message = AiMessage::query()
            ->ownedBy($user->id)
            ->where('role', AiMessage::ROLE_ASSISTANT)
            ->lockForUpdate()
            ->findOrFail($messageId);

        if ($message->kind !== $kind || ! is_array($message->structured)) {
            throw ValidationException::withMessages([
                'message' => $kind === AiMessage::KIND_WORKOUT_PLAN ? __('This message does not contain a workout plan.') : __('This message does not contain a nutrition plan.'),
            ]);
        }

        return $message;
    }

    /** Re-validation at adopt time: nothing stored earlier is trusted. */
    private function revalidate(callable $parse): array
    {
        try {
            return $parse();
        } catch (AiSafetyViolationException) {
            throw new AiInvalidOutputException('This plan can no longer be saved.', 422);
        }
    }

    /** @param  array<string, int>  $target */
    private function record(User $user, AiMessage $message, string $type, array $target, $entity): void
    {
        $adoption = new AiPlanAdoption;
        $adoption->forceFill(['ai_message_id' => $message->id, 'user_id' => $user->id, 'plan_type' => $type] + $target)->save();

        // Ids only.
        $this->auditLogger->log($user, AuditAction::AI_PLAN_ADOPTED->value, $entity, [
            'message_id' => $message->id,
            'plan_type' => $type,
        ] + $target);
    }

    private function loadProgram(User $user, int $programId): WorkoutProgram
    {
        return WorkoutProgram::query()->ownedByTrainee($user->id)->with(['days.exercises.exercise', 'days.cardioItems'])->findOrFail($programId);
    }

    /**
     * Catalog exercises are matched by case-insensitive name (public, rep-based only, lowest id); anything else becomes
     * the trainee's private custom exercise through the inline path of createOwn.
     *
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function workoutPayload(array $plan): array
    {
        $names = [];
        foreach ($plan['days'] as $day) {
            foreach ($day['exercises'] as $exercise) {
                $names[mb_strtolower($exercise['name'])] = true;
            }
        }

        $catalog = [];
        Exercise::query()
            ->where('is_public', true)
            ->whereIn(DB::raw('lower(name)'), array_keys($names))
            ->orderBy('id')
            ->get(['id', 'name', 'metric_type'])
            ->each(function (Exercise $exercise) use (&$catalog) {
                $key = mb_strtolower($exercise->name);

                if ($exercise->metric_type->usesReps() && ! isset($catalog[$key])) {
                    $catalog[$key] = $exercise->id;
                }
            });

        $days = [];

        foreach ($plan['days'] as $day) {
            $rows = [];

            foreach ($day['exercises'] as $index => $exercise) {
                $row = [
                    'sort_order' => $index,
                    'target_sets' => $exercise['sets'],
                    'target_reps_min' => $exercise['reps_min'],
                    'target_reps_max' => $exercise['reps_max'],
                    'rest_seconds' => $exercise['rest_seconds'],
                    'notes' => $this->exerciseNotes($exercise['instructions'], $exercise['notes']),
                ];
                $key = mb_strtolower($exercise['name']);
                $rows[] = isset($catalog[$key])
                    ? $row + ['exercise_id' => $catalog[$key]]
                    : $row + ['custom_exercise' => ['name' => $exercise['name']]];
            }

            $days[] = ['day_number' => $day['day_number'], 'name' => $day['name'], 'exercises' => $rows];
        }

        return [
            'name' => $plan['name'],
            'description' => trim("Split: {$plan['split']}".($plan['notes'] !== null ? "\n{$plan['notes']}" : '')),
            'is_active' => true,
            'days' => $days,
        ];
    }

    private function exerciseNotes(?string $instructions, ?string $notes): ?string
    {
        $text = trim(implode("\n", array_filter([$instructions, $notes])));

        return $text === '' ? null : mb_substr($text, 0, 500);
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function nutritionPayload(array $plan): array
    {
        // Totals are the backend's own (catalog-computed) values, recomputed from the stored items.
        $targets = sprintf('Daily targets: %s kcal, protein %s g, carbs %s g, fat %s g.', $this->num($plan['daily_kcal']), $this->num($plan['protein_g']), $this->num($plan['carbs_g']), $this->num($plan['fat_g']));

        $days = [];

        foreach ($plan['days'] as $day) {
            $meals = [];

            foreach ($day['meals'] as $mealIndex => $meal) {
                $items = [];

                foreach ($meal['items'] as $itemIndex => $item) {
                    $items[] = [
                        'food_name' => $item['food'],
                        'quantity' => $item['quantity'],
                        'unit' => $item['unit'],
                        'kcal' => $item['kcal'],
                        'protein_g' => $item['protein_g'],
                        'carbs_g' => $item['carbs_g'],
                        'fat_g' => $item['fat_g'],
                        // Grounding: a matched catalog food links the item (NutritionPlanService recomputes grams and macros from it,
                        // and falls back to these stored values only if the food is no longer available).
                        'food_id' => $item['food_id'] ?? null,
                        'grams' => $item['grams'] ?? null,
                        'sort_order' => $itemIndex,
                    ];
                }

                $meals[] = ['name' => $meal['name'], 'meal_time' => $meal['time'], 'sort_order' => $mealIndex, 'notes' => null, 'items' => $items];
            }

            $days[] = ['day_of_week' => $day['day_of_week'], 'meals' => $meals];
        }

        return [
            'title' => $plan['name'],
            'notes' => trim($targets.($plan['notes'] !== null ? "\n{$plan['notes']}" : '')),
            'is_active' => true,
            'days' => $days,
        ];
    }

    private function num(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
    }
}
