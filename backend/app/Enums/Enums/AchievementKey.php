<?php

namespace App\Enums\Enums;

/**
 * Release 1.0 achievement definitions (PRODUCT_DECISIONS_R1 #17). Defined in code, not editable
 * by admins. `type` selects the metric the target is measured against.
 */
enum AchievementKey: string
{
    case FIRST_WORKOUT = 'first_workout';
    case WORKOUTS_10 = 'workouts_10';
    case WORKOUTS_50 = 'workouts_50';
    case WORKOUTS_100 = 'workouts_100';
    case STREAK_4_WEEKS = 'streak_4_weeks';
    case FIRST_PR = 'first_pr';
    case PRS_10 = 'prs_10';

    public const TYPE_WORKOUTS = 'completed_workouts';

    public const TYPE_STREAK = 'weekly_streak';

    public const TYPE_PRS = 'personal_records';

    public function type(): string
    {
        return match ($this) {
            self::FIRST_WORKOUT, self::WORKOUTS_10, self::WORKOUTS_50, self::WORKOUTS_100 => self::TYPE_WORKOUTS,
            self::STREAK_4_WEEKS => self::TYPE_STREAK,
            self::FIRST_PR, self::PRS_10 => self::TYPE_PRS,
        };
    }

    /**
     * Counts or streaks computed across ALL of a trainee's training (any program, personal included).
     * Showing them to a coach would leak the size of training outside that coach's programs.
     */
    public function isAllTrainingAggregate(): bool
    {
        return match ($this) {
            self::WORKOUTS_10, self::WORKOUTS_50, self::WORKOUTS_100, self::STREAK_4_WEEKS => true,
            default => false,
        };
    }

    public function target(): int
    {
        return match ($this) {
            self::FIRST_WORKOUT, self::FIRST_PR => 1,
            self::WORKOUTS_10, self::PRS_10 => 10,
            self::STREAK_4_WEEKS => 4,
            self::WORKOUTS_50 => 50,
            self::WORKOUTS_100 => 100,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $case) => $case->value, self::cases());
    }
}
