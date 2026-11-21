<?php

namespace App\Services\Achievements;

use App\Enums\Enums\AchievementKey;
use App\Enums\Enums\ScheduleEntryStatus;
use App\Models\PersonalRecord;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\UserAchievement;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutSession;
use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Rule-based achievements (PRODUCT_DECISIONS_R1 #17), see docs/architecture/ACHIEVEMENTS.md.
 *
 * Everything is derived from live, non-deleted data (completed workout sessions, current
 * personal records). Awards are insert-or-ignore on a unique (user, key) so reruns and
 * concurrent evaluations never duplicate; awards are never revoked.
 */
class AchievementService
{
    public const STREAK_TARGET_WEEKS = 4;

    /** Warrior state: no completed workout for this many local days = "inactive". */
    public const INACTIVE_AFTER_DAYS = 3;

    /** Warrior state: "just earned" / "recent PR" window. */
    public const RECENT_HOURS = 24;

    /** Weeks (5 years) looked back when evaluating the streak. */
    public const STREAK_HORIZON_WEEKS = 260;

    public function __construct(private readonly ScheduleService $schedule) {}

    /**
     * Evaluate once the surrounding transaction commits (immediately when there is none). Never
     * lets an evaluation failure break the training write that triggered it; the backfill command
     * repairs any missed award.
     */
    public function evaluateAfterCommit(int $traineeId): void
    {
        DB::afterCommit(function () use ($traineeId): void {
            try {
                $this->evaluate($traineeId);
            } catch (Throwable $e) {
                // Report the exception only: no request or user context is attached, so nothing
                // sensitive beyond the exception itself reaches the logs.
                report($e);
            }
        });
    }

    /**
     * Award every newly reached achievement. Idempotent and safe under concurrency: the trainee
     * row is locked for the evaluation and the unique index backs it up.
     *
     * @return list<string> keys awarded by this call
     */
    public function evaluate(int $traineeId, ?CarbonImmutable $now = null): array
    {
        return DB::transaction(function () use ($traineeId, $now) {
            if (User::query()->whereKey($traineeId)->lockForUpdate()->first(['id']) === null) {
                return [];
            }

            $awarded = [];
            $stamp = ($now ?? CarbonImmutable::now())->setTimezone(config('app.timezone'));

            foreach ($this->pending($traineeId, $now) as $key => $award) {
                $inserted = DB::table('user_achievements')->insertOrIgnore([
                    'user_id' => $traineeId,
                    'achievement_key' => $key,
                    'earned_at' => $award['earned_at']->setTimezone(config('app.timezone')),
                    'source_type' => $award['source_type'],
                    'source_id' => $award['source_id'],
                    'meta' => $award['meta'] === null ? null : json_encode($award['meta']),
                    'created_at' => $stamp,
                    'updated_at' => $stamp,
                ]);

                if ($inserted > 0) {
                    $awarded[] = $key;
                }
            }

            return $awarded;
        }, 3);
    }

    /**
     * Achievements the data supports that the user has not been awarded yet. Writes nothing.
     *
     * @return array<string, array{earned_at: CarbonImmutable, source_type: string|null, source_id: int|null, meta: array<string, mixed>|null}>
     */
    public function pending(int $traineeId, ?CarbonImmutable $now = null): array
    {
        $earned = UserAchievement::query()->where('user_id', $traineeId)->pluck('achievement_key')
            ->map(fn ($key) => $key instanceof AchievementKey ? $key->value : (string) $key)->all();

        return array_diff_key($this->reached($this->facts($traineeId, $now)), array_flip($earned));
    }

    /**
     * Read model for the API: earned rows, locked rows with progress, weekly streak, warrior state.
     *
     * @return array<string, mixed>
     */
    public function overview(User $trainee, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $facts = $this->facts($trainee->id, $now);
        $rows = UserAchievement::query()->where('user_id', $trainee->id)->orderBy('earned_at')->orderBy('id')->get()
            ->keyBy(fn (UserAchievement $row) => $row->achievement_key->value);

        $earned = [];
        $locked = [];

        foreach (AchievementKey::cases() as $key) {
            $current = $this->progressValue($key, $facts);
            $base = ['key' => $key->value, 'type' => $key->type(), 'target' => $key->target()];

            if ($row = $rows->get($key->value)) {
                $earned[] = $base + [
                    'earned_at' => $row->earned_at->toIso8601String(),
                    'source_type' => $row->source_type,
                    'source_id' => $row->source_id,
                ];

                continue;
            }

            $locked[] = $base + ['progress' => ['current' => min($current, $key->target()), 'target' => $key->target()]];
        }

        return [
            'earned' => $earned,
            'locked' => $locked,
            'streak' => [
                'current_weeks' => $facts['streak']['current'],
                'best_weeks' => $facts['streak']['best'],
                'target_weeks' => self::STREAK_TARGET_WEEKS,
            ],
            'warrior_state' => $this->warriorState($trainee->id, $facts, $rows->all(), $now),
        ];
    }

    /**
     * Coach projection: badge ownership only (key, type, target, earned_at). No source references,
     * progress, streak or warrior state, which would expose data beyond the coach's own programs.
     *
     * @return array{earned: list<array<string, mixed>>}
     */
    public function overviewForCoach(User $trainee, User $coach): array
    {
        // Only badges sourced from a session (or record set in a session) of THIS coach's own programs, and
        // never all-training aggregates (workout counts, streaks). PR badges stay (accepted residual: a PR is
        // current across all training).
        // Badges without such a source (personal programs, streaks, unknown) are hidden from the coach.
        $sessionIds = WorkoutSession::query()->ofCoachPrograms($coach->id)->where('trainee_id', $trainee->id)->pluck('id');
        $recordIds = PersonalRecord::query()->ofCoachPrograms($coach->id)->where('trainee_id', $trainee->id)->pluck('id');

        $earned = UserAchievement::query()->where('user_id', $trainee->id)
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('source_type', 'workout_session')->whereIn('source_id', $sessionIds))
                ->orWhere(fn ($w) => $w->where('source_type', 'personal_record')->whereIn('source_id', $recordIds)))
            ->orderBy('earned_at')->orderBy('id')->get()
            ->reject(fn (UserAchievement $row) => $row->achievement_key->isAllTrainingAggregate())
            ->map(fn (UserAchievement $row) => [
                'key' => $row->achievement_key->value,
                'type' => $row->achievement_key->type(),
                'target' => $row->achievement_key->target(),
                'earned_at' => $row->earned_at->toIso8601String(),
            ])->all();

        return ['earned' => $earned];
    }

    /**
     * Deterministic hint for the Spartan companion, derived only from stored data. First match wins:
     * milestone_earned, personal_record, trained_today, rest_day, inactive, ready.
     *
     * @param  array<string, UserAchievement>  $rows
     * @return array<string, mixed>
     */
    private function warriorState(int $traineeId, array $facts, array $rows, CarbonImmutable $now): array
    {
        $tz = $facts['timezone'];
        $today = $now->setTimezone($tz)->toDateString();
        $since = $now->subHours(self::RECENT_HOURS);

        $lastDate = $facts['last_workout_date'];
        $daysSince = $lastDate === null ? null : (int) CarbonImmutable::parse($lastDate)->diffInDays(CarbonImmutable::parse($today), false);
        $trainedToday = $lastDate === $today;

        $recentMilestones = collect($rows)
            ->filter(fn (UserAchievement $row) => $row->earned_at->gt($since) && $row->earned_at->lte($now))
            ->keys()->values()->all();

        $recentPr = PersonalRecord::query()
            ->where('trainee_id', $traineeId)
            ->where('achieved_at', '>', $since)
            ->where('achieved_at', '<=', $now)
            ->exists();

        $restDay = ! $trainedToday && ScheduleEntry::query()
            ->where('trainee_id', $traineeId)
            ->where('scheduled_date', $today)
            ->where('status', ScheduleEntryStatus::REST_DAY->value)
            ->exists();

        $inactive = $daysSince !== null && $daysSince >= self::INACTIVE_AFTER_DAYS;

        $state = match (true) {
            $recentMilestones !== [] => 'milestone_earned',
            $recentPr => 'personal_record',
            $trainedToday => 'trained_today',
            $restDay => 'rest_day',
            $inactive => 'inactive',
            default => 'ready',
        };

        return [
            'state' => $state,
            'signals' => [
                'trained_today' => $trainedToday,
                'rest_day_today' => $restDay,
                'pr_last_24h' => $recentPr,
                'milestones_last_24h' => $recentMilestones,
                'days_since_last_workout' => $daysSince,
                'inactive_after_days' => self::INACTIVE_AFTER_DAYS,
            ],
            'timezone' => $tz,
            'today' => $today,
        ];
    }

    /** @param array<string, mixed> $facts */
    private function progressValue(AchievementKey $key, array $facts): int
    {
        return match ($key->type()) {
            AchievementKey::TYPE_WORKOUTS => $facts['sessions_count'],
            AchievementKey::TYPE_PRS => $facts['pr_count'],
            default => $facts['streak']['best'],
        };
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return array<string, array{earned_at: CarbonImmutable, source_type: string|null, source_id: int|null, meta: array<string, mixed>|null}>
     */
    private function reached(array $facts): array
    {
        $out = [];

        foreach (AchievementKey::cases() as $key) {
            $target = $key->target();

            switch ($key->type()) {
                case AchievementKey::TYPE_WORKOUTS:
                    $nth = $facts['session_milestones'][$target] ?? null;
                    if ($nth !== null) {
                        $out[$key->value] = ['earned_at' => $nth['at'], 'source_type' => 'workout_session', 'source_id' => $nth['id'], 'meta' => null];
                    }
                    break;
                case AchievementKey::TYPE_PRS:
                    $nth = $facts['pr_milestones'][$target] ?? null;
                    if ($nth !== null) {
                        $out[$key->value] = ['earned_at' => $nth['at'], 'source_type' => 'personal_record', 'source_id' => $nth['id'], 'meta' => null];
                    }
                    break;
                default:
                    if ($facts['streak']['reached'] !== null) {
                        $reached = $facts['streak']['reached'];
                        $out[$key->value] = [
                            'earned_at' => $reached['at'],
                            'source_type' => 'workout_session',
                            'source_id' => $reached['session_id'],
                            'meta' => ['week_start' => $reached['week_start'], 'weeks' => self::STREAK_TARGET_WEEKS],
                        ];
                    }
            }
        }

        return $out;
    }

    /** @return list<int> */
    private function targetsOf(string $type): array
    {
        return array_values(array_map(
            fn (AchievementKey $key) => $key->target(),
            array_filter(AchievementKey::cases(), fn (AchievementKey $key) => $key->type() === $type),
        ));
    }

    /**
     * @return array{
     *   timezone: string,
     *   sessions_count: int,
     *   session_milestones: array<int, array{id: int, at: CarbonImmutable}>,
     *   last_workout_date: string|null,
     *   pr_count: int,
     *   pr_milestones: array<int, array{id: int, at: CarbonImmutable}>,
     *   streak: array{current: int, best: int, reached: array{at: CarbonImmutable, session_id: int, week_start: string}|null}
     * }
     */
    private function facts(int $traineeId, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $tz = $this->schedule->timezoneFor($traineeId);

        // Q-M14: aggregate counts plus the nth-row lookups the milestones need; only the streak window is loaded.
        // Soft-deleted sessions are excluded by the model's global scope.
        $completed = fn () => WorkoutSession::query()->where('trainee_id', $traineeId)->whereNotNull('completed_at');

        $sessionsCount = $completed()->count();
        $sessionMilestones = [];
        foreach ($this->targetsOf(AchievementKey::TYPE_WORKOUTS) as $target) {
            if ($sessionsCount >= $target) {
                $nth = $completed()->orderBy('completed_at')->orderBy('id')->offset($target - 1)->limit(1)->first(['id', 'completed_at']);
                $sessionMilestones[$target] = ['id' => $nth->id, 'at' => CarbonImmutable::instance($nth->completed_at)];
            }
        }

        $lastCompleted = $completed()->max('completed_at');
        $last = $lastCompleted === null ? null : CarbonImmutable::parse($lastCompleted, 'UTC')->setTimezone($tz)->toDateString();

        // First (earliest) record per exercise: one exercise counts once however many record types it has.
        $prCount = PersonalRecord::query()->where('trainee_id', $traineeId)->distinct()->count('exercise_id');
        $prMilestones = [];
        $prLimit = max([0, ...$this->targetsOf(AchievementKey::TYPE_PRS)]);
        if ($prLimit > 0 && $prCount > 0) {
            $firstPerExercise = DB::select(
                'select id, achieved_at from (select id, achieved_at, row_number() over (partition by exercise_id order by achieved_at, id) as rn from personal_records where trainee_id = ?) t where rn = 1 order by achieved_at, id limit '.(int) $prLimit,
                [$traineeId],
            );
            foreach ($firstPerExercise as $index => $row) {
                $prMilestones[$index + 1] = ['id' => (int) $row->id, 'at' => CarbonImmutable::parse($row->achieved_at, 'UTC')];
            }
        }

        // Only the bounded streak horizon is read; older sessions never influenced the streak.
        $windowStart = CarbonImmutable::now($tz)->startOfWeek(CarbonInterface::MONDAY)->subWeeks(self::STREAK_HORIZON_WEEKS + 1)->utc();
        $sessions = $sessionsCount === 0 ? [] : $completed()
            ->where('completed_at', '>=', $windowStart)
            ->orderBy('completed_at')->orderBy('id')
            ->get(['id', 'workout_assignment_id', 'completed_at'])
            ->map(fn (WorkoutSession $s) => [
                'id' => $s->id,
                'assignment_id' => $s->workout_assignment_id,
                'at' => CarbonImmutable::instance($s->completed_at),
            ])->all();

        return [
            'timezone' => $tz,
            'sessions_count' => $sessionsCount,
            'session_milestones' => $sessionMilestones,
            'last_workout_date' => $last,
            'pr_count' => $prCount,
            'pr_milestones' => $prMilestones,
            'streak' => $this->weeklyStreak($traineeId, $sessions, $tz, $now),
        ];
    }

    /**
     * Weekly streak (PRODUCT_DECISIONS_R1 #17). Weeks are ISO weeks (Monday to Sunday) of local
     * calendar dates in the trainee's profile timezone.
     *
     * A week is evaluable only when exactly one assignment overlaps it and that assignment covers
     * all seven days; its target is the number of training days (program days) of its program. A
     * week with no program, a program change, overlapping assignments or a zero target is
     * ineligible and breaks the run (never silently treated as met or skipped). A week is met when
     * distinct local dates with a completed session of that assignment reach the target. A finished
     * week below target breaks the run; the still-running current week is pending until it is met.
     *
     * @param  list<array{id: int, assignment_id: int, at: CarbonImmutable}>  $sessions
     * @return array{current: int, best: int, reached: array{at: CarbonImmutable, session_id: int, week_start: string}|null}
     */
    private function weeklyStreak(int $traineeId, array $sessions, string $tz, CarbonImmutable $now): array
    {
        $empty = ['current' => 0, 'best' => 0, 'reached' => null];

        if ($sessions === []) {
            return $empty;
        }

        $assignments = WorkoutAssignment::query()
            ->where('trainee_id', $traineeId)
            ->get(['id', 'workout_program_id', 'starts_on', 'ends_on', 'status'])
            ->map(function (WorkoutAssignment $a) {
                $start = $a->starts_on->toDateString();
                // An ended assignment without an end date is malformed: treat it as ending on its start day.
                $end = $a->ends_on?->toDateString() ?? ($a->status->value === 'ended' ? $start : null);

                return ['id' => $a->id, 'program_id' => $a->workout_program_id, 'start' => $start, 'end' => $end];
            })->all();

        $dayCounts = DB::table('workout_program_days')
            ->whereIn('workout_program_id', array_column($assignments, 'program_id') ?: [0])
            ->selectRaw('workout_program_id, count(*) as total')
            ->groupBy('workout_program_id')
            ->pluck('total', 'workout_program_id');

        // Bucket sessions by local week and assignment.
        $weeks = [];
        foreach ($sessions as $session) {
            $local = $session['at']->setTimezone($tz);
            $weekStart = $local->startOfWeek(CarbonInterface::MONDAY)->toDateString();
            $weeks[$weekStart][$session['assignment_id']][] = ['date' => $local->toDateString(), 'id' => $session['id'], 'at' => $session['at']];
        }

        $currentWeek = $now->setTimezone($tz)->startOfWeek(CarbonInterface::MONDAY)->toDateString();
        // Bounded horizon: a very old session cannot make the loop unbounded (documented open product question).
        $horizon = CarbonImmutable::parse($currentWeek)->subWeeks(self::STREAK_HORIZON_WEEKS)->toDateString();
        $cursor = CarbonImmutable::parse(max(min(array_keys($weeks)), $horizon));
        // Filter the assignments once per pass: only those overlapping the evaluated range.
        $rangeStart = $cursor->toDateString();
        $rangeEnd = CarbonImmutable::parse($currentWeek)->addDays(6)->toDateString();
        $assignments = array_values(array_filter($assignments, fn ($a) => $a['start'] <= $rangeEnd && ($a['end'] === null || $a['end'] >= $rangeStart)));
        $run = $best = 0;
        $reached = null;

        for (; $cursor->toDateString() <= $currentWeek; $cursor = $cursor->addWeek()) {
            $weekStart = $cursor->toDateString();
            $weekEnd = $cursor->addDays(6)->toDateString();

            $overlapping = array_values(array_filter($assignments, fn ($a) => $a['start'] <= $weekEnd && ($a['end'] === null || $a['end'] >= $weekStart)));
            $applicable = count($overlapping) === 1 ? $overlapping[0] : null;
            $covers = $applicable !== null && $applicable['start'] <= $weekStart && ($applicable['end'] === null || $applicable['end'] >= $weekEnd);
            $target = $covers ? (int) ($dayCounts[$applicable['program_id']] ?? 0) : 0;

            if ($target < 1) {
                $run = 0; // ineligible week

                continue;
            }

            $metAt = null;
            $seen = [];
            foreach ($weeks[$weekStart][$applicable['id']] ?? [] as $entry) {
                $seen[$entry['date']] = true;
                if ($metAt === null && count($seen) >= $target) {
                    $metAt = $entry;
                }
            }

            if ($metAt !== null) {
                $run++;
                $best = max($best, $run);
                if ($reached === null && $run >= self::STREAK_TARGET_WEEKS) {
                    $reached = ['at' => $metAt['at'], 'session_id' => $metAt['id'], 'week_start' => $weekStart];
                }
            } elseif ($weekStart < $currentWeek) {
                $run = 0; // finished week below target
            }
            // else: current week still running, neither met nor broken.
        }

        return ['current' => $run, 'best' => $best, 'reached' => $reached];
    }
}
