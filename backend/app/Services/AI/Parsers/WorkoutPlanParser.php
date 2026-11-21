<?php

namespace App\Services\AI\Parsers;

use App\Exceptions\AI\AiInvalidOutputException;
use App\Services\AI\Guard\OutputGuard;
use Illuminate\Support\Facades\Validator;

/**
 * Never trusts model JSON: Laravel validation with explicit bounds, cleaning of every string, then the safety scan.
 * The normalized result has the same shape as the schema, so parsing it again is idempotent (used when adopting).
 * Structural problems throw AiInvalidOutputException; unsafe content throws AiSafetyViolationException.
 */
class WorkoutPlanParser
{
    public const MAX_DAYS = 7;

    public const MAX_EXERCISES_PER_DAY = 12;

    public const MAX_SETS_PER_DAY = 30;

    public const MAX_SETS_PER_WEEK = 150;

    /** Minimum rest between sets (seconds): weight work needs real recovery. */
    public const MIN_REST_SECONDS = 30;

    public function __construct(private readonly OutputGuard $guard) {}

    /**
     * @param  array<string, mixed>  $raw
     * @return array{name: string, split: string, notes: ?string, days: list<array{day_number: int, name: string, exercises: list<array<string, mixed>>}>}
     */
    public function parse(array $raw, int $status = 502): array
    {
        $validator = Validator::make($raw, [
            'name' => ['required', 'string', 'max:300'],
            'split' => ['required', 'string', 'max:300'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'days' => ['required', 'array', 'min:1', 'max:'.self::MAX_DAYS],
            'days.*' => ['array'],
            'days.*.day_number' => ['required', 'integer', 'between:1,7', 'distinct'],
            'days.*.name' => ['required', 'string', 'max:300'],
            'days.*.exercises' => ['required', 'array', 'min:1', 'max:'.self::MAX_EXERCISES_PER_DAY],
            'days.*.exercises.*' => ['array'],
            'days.*.exercises.*.name' => ['required', 'string', 'max:300'],
            'days.*.exercises.*.sets' => ['required', 'integer', 'between:1,10'],
            'days.*.exercises.*.reps_min' => ['required', 'integer', 'between:1,100'],
            'days.*.exercises.*.reps_max' => ['required', 'integer', 'between:1,100', 'gte:days.*.exercises.*.reps_min'],
            'days.*.exercises.*.rest_seconds' => ['required', 'integer', 'between:'.self::MIN_REST_SECONDS.',600'],
            'days.*.exercises.*.instructions' => ['nullable', 'string', 'max:2000'],
            'days.*.exercises.*.notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($validator->fails()) {
            throw new AiInvalidOutputException(status: $status);
        }

        $days = [];

        foreach ($raw['days'] as $day) {
            $exercises = [];

            foreach ($day['exercises'] as $exercise) {
                $name = PlanText::clean($exercise['name']);

                if (mb_strlen($name) < 2 || mb_strlen($name) > 80 || (int) $exercise['reps_max'] < (int) $exercise['reps_min']) {
                    throw new AiInvalidOutputException(status: $status);
                }

                $exercises[] = [
                    'name' => $name,
                    'sets' => (int) $exercise['sets'],
                    'reps_min' => (int) $exercise['reps_min'],
                    'reps_max' => (int) $exercise['reps_max'],
                    'rest_seconds' => (int) $exercise['rest_seconds'],
                    'instructions' => PlanText::nullable($exercise['instructions'] ?? null, 300),
                    'notes' => PlanText::nullable($exercise['notes'] ?? null, 200),
                ];
            }

            $dayName = PlanText::clean($day['name']);

            if (mb_strlen($dayName) < 2) {
                throw new AiInvalidOutputException(status: $status);
            }

            $days[] = ['day_number' => (int) $day['day_number'], 'name' => mb_substr($dayName, 0, 100), 'exercises' => $exercises];
        }

        usort($days, fn (array $a, array $b) => $a['day_number'] <=> $b['day_number']);

        $this->assertVolume($days, $status);

        $name = PlanText::clean($raw['name']);

        if (mb_strlen($name) < 2) {
            throw new AiInvalidOutputException(status: $status);
        }

        $plan = [
            'name' => mb_substr($name, 0, 120),
            'split' => mb_substr(PlanText::clean($raw['split']), 0, 120),
            'notes' => PlanText::nullable($raw['notes'] ?? null, 1000),
            'days' => $days,
        ];

        $this->guard->assertSafe($this->strings($plan));

        return $plan;
    }

    /** Total sets per day and per week are capped, and a plan needs at least one rest day. */
    private function assertVolume(array $days, int $status): void
    {
        $week = 0;

        foreach ($days as $day) {
            $sets = array_sum(array_column($day['exercises'], 'sets'));
            $week += $sets;

            if ($sets > self::MAX_SETS_PER_DAY) {
                throw new AiInvalidOutputException(status: $status);
            }
        }

        if ($week > self::MAX_SETS_PER_WEEK || count($days) >= 7) {
            throw new AiInvalidOutputException(status: $status);
        }
    }

    /** @return list<string|null> */
    private function strings(array $plan): array
    {
        $strings = [$plan['name'], $plan['split'], $plan['notes']];

        foreach ($plan['days'] as $day) {
            $strings[] = $day['name'];

            foreach ($day['exercises'] as $exercise) {
                array_push($strings, $exercise['name'], $exercise['instructions'], $exercise['notes']);
            }
        }

        return $strings;
    }
}
