<?php

namespace App\Services\Training;

use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\PersonalRecordType;
use App\Models\PersonalRecord;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Models\WorkoutSet;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Derives personal records (PRODUCT_DECISIONS_R1 #5) from completed sets of completed,
 * non-deleted sessions. Recalculation is idempotent: it always rebuilds the full set of
 * records for one (trainee, exercise) pair from source data.
 */
class PersonalRecordService
{
    /**
     * Epley estimated 1RM = weight * (1 + reps / 30). The formula is only a reasonable estimator
     * for low-to-moderate repetition counts; above 12 reps it increasingly overestimates, so sets
     * outside 1..12 reps do not qualify for an estimated 1RM.
     */
    public const EPLEY_MIN_REPS = 1;

    public const EPLEY_MAX_REPS = 12;

    public static function epley(float $weightKg, int $reps): float
    {
        return round($weightKg * (1 + $reps / 30), 2);
    }

    public function recalculateForSession(WorkoutSession $session): void
    {
        $this->recalculateExercises(
            $session->trainee_id,
            $session->sets()->pluck('exercise_id')->all(),
        );
    }

    /**
     * @param  array<int, int|string>  $exerciseIds
     */
    public function recalculateExercises(int $traineeId, array $exerciseIds): void
    {
        $ids = array_unique(array_map('intval', $exerciseIds));
        sort($ids);

        foreach ($ids as $exerciseId) {
            $this->recalculate($traineeId, $exerciseId);
        }
    }

    public function recalculate(int $traineeId, int $exerciseId): void
    {
        DB::transaction(function () use ($traineeId, $exerciseId) {
            // Serialise PR recalculation per trainee: a concurrent transaction waits here until the
            // other commits, then (READ COMMITTED) reads its sets too, so neither a duplicate first
            // insert nor a stale lower PR can result.
            User::query()->whereKey($traineeId)->lockForUpdate()->first(['id']);

            $sets = WorkoutSet::query()
                ->with('session:id,completed_at')
                ->where('exercise_id', $exerciseId)
                ->where('is_completed', true)
                ->whereHas('session', fn ($query) => $query
                    ->where('trainee_id', $traineeId)
                    ->whereNotNull('completed_at'))
                ->get();

            $qualifying = [
                PersonalRecordType::MAX_WEIGHT->value => $this->best($sets, fn (WorkoutSet $set) => $this->maxWeightValue($set)),
                PersonalRecordType::ESTIMATED_1RM->value => $this->best($sets, fn (WorkoutSet $set) => $this->estimatedOneRepMax($set)),
                PersonalRecordType::MAX_BODYWEIGHT_REPS->value => $this->best($sets, fn (WorkoutSet $set) => $this->bodyweightReps($set)),
            ];

            foreach ($qualifying as $type => $winner) {
                if ($winner === null) {
                    PersonalRecord::query()
                        ->where('trainee_id', $traineeId)
                        ->where('exercise_id', $exerciseId)
                        ->where('record_type', $type)
                        ->delete();

                    continue;
                }

                [$set, $value] = $winner;

                PersonalRecord::query()->updateOrCreate(
                    ['trainee_id' => $traineeId, 'exercise_id' => $exerciseId, 'record_type' => $type],
                    [
                        'value' => $value,
                        'reps' => $set->reps,
                        'workout_session_id' => $set->workout_session_id,
                        'workout_set_id' => $set->id,
                        'achieved_at' => $set->session->completed_at,
                    ],
                );
            }
        }, 3);
    }

    /**
     * Highest value wins; ties go to the earliest completed session, then the lowest set id,
     * so the result is deterministic across recalculations.
     *
     * @param  Collection<int, WorkoutSet>  $sets
     * @return array{0: WorkoutSet, 1: float}|null
     */
    private function best($sets, callable $valueOf): ?array
    {
        $best = null;

        foreach ($sets as $set) {
            $value = $valueOf($set);

            if ($value === null || $value <= 0) {
                continue;
            }

            if ($best === null
                || $value > $best[1]
                || ($value === $best[1] && $this->isEarlier($set, $best[0]))) {
                $best = [$set, $value];
            }
        }

        return $best;
    }

    private function isEarlier(WorkoutSet $candidate, WorkoutSet $current): bool
    {
        $a = $candidate->session->completed_at->getTimestamp();
        $b = $current->session->completed_at->getTimestamp();

        return $a < $b || ($a === $b && $candidate->id < $current->id);
    }

    private function maxWeightValue(WorkoutSet $set): ?float
    {
        if ($set->metric_type !== ExerciseMetricType::WEIGHT_REPS || $set->weight_kg === null) {
            return null;
        }

        return round((float) $set->weight_kg, 2);
    }

    private function estimatedOneRepMax(WorkoutSet $set): ?float
    {
        if ($set->metric_type !== ExerciseMetricType::WEIGHT_REPS
            || $set->weight_kg === null
            || $set->reps === null
            || $set->reps < self::EPLEY_MIN_REPS
            || $set->reps > self::EPLEY_MAX_REPS) {
            return null;
        }

        return self::epley((float) $set->weight_kg, $set->reps);
    }

    /** Maximum repetitions at bodyweight: sets with no added external load. */
    private function bodyweightReps(WorkoutSet $set): ?float
    {
        if ($set->metric_type !== ExerciseMetricType::BODYWEIGHT_REPS
            || $set->reps === null
            || ($set->added_load_kg !== null && (float) $set->added_load_kg > 0)) {
            return null;
        }

        return (float) $set->reps;
    }
}
