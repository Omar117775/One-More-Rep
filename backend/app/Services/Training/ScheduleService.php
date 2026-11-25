<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\ScheduleEntryStatus;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Per-trainee schedule (PRODUCT_DECISIONS_R1 #1). scheduled_date is a calendar date in the
 * trainee's own profile timezone; the server timezone is never used for day boundaries.
 */
class ScheduleService
{
    public const MAX_RANGE_DAYS = 92;

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** IANA timezone of the trainee's profile, falling back to the configured default. */
    public function timezoneFor(int $traineeId): string
    {
        $timezone = DB::table('trainee_profiles')->where('user_id', $traineeId)->value('timezone');

        return $this->normalizeTimezone($timezone);
    }

    public function normalizeTimezone(?string $timezone): string
    {
        $default = (string) config('app.default_user_timezone', 'Africa/Cairo');

        if ($timezone === null || $timezone === '') {
            return $default;
        }

        try {
            new DateTimeZone($timezone);
        } catch (\Exception) {
            return $default;
        }

        return $timezone;
    }

    /** Today's calendar date (Y-m-d) in the trainee's timezone. */
    public function todayFor(int $traineeId, ?CarbonImmutable $now = null): string
    {
        return ($now ?? CarbonImmutable::now())->setTimezone($this->timezoneFor($traineeId))->toDateString();
    }

    /**
     * Create scheduled entries for the assignment's program days, plus explicit rest-day entries
     * for dates the program has no day for. Program day_number 1..7 maps to ISO weekday (Mon=1).
     * Idempotent: existing (and canceled) entries are never duplicated or resurrected.
     *
     * @return array{created: int, rest_days: int, skipped: int}
     */
    public function generate(User $actor, WorkoutAssignment $assignment, string $from, string $to): array
    {
        return DB::transaction(function () use ($actor, $assignment, $from, $to) {
            // Lock order (Q-H3): trainee row first (serialises schedule writes per trainee; rest-day uniqueness
            // spans assignments), then the assignment. trainee_id never changes, so the unlocked read is safe.
            User::query()->lockForUpdate()->findOrFail($assignment->trainee_id);

            $locked = WorkoutAssignment::query()->lockForUpdate()->with('program.days')->findOrFail($assignment->id);
            $this->assertCanManage($actor, $locked);

            if ($locked->status !== WorkoutAssignmentStatus::ACTIVE || ! $locked->program->is_active) {
                throw ValidationException::withMessages(['assignment_id' => __('Only active assignments of active programs can be scheduled.')]);
            }

            $start = CarbonImmutable::parse($from)->startOfDay();
            $end = CarbonImmutable::parse($to)->startOfDay();

            if ($end->lt($start) || $start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
                throw ValidationException::withMessages(['to' => __('The range must be between 1 and :max days.', ['max' => self::MAX_RANGE_DAYS])]);
            }

            if ($start->toDateString() < $this->todayFor($locked->trainee_id)) {
                throw ValidationException::withMessages(['from' => __('Schedule entries cannot be generated for past dates.')]);
            }

            $existing = ScheduleEntry::query()
                ->where('trainee_id', $locked->trainee_id)
                // Only this assignment: other assignments (e.g. private ones) must not influence the result.
                ->where('workout_assignment_id', $locked->id)
                ->where('scheduled_date', '>=', $start->toDateString())
                ->where('scheduled_date', '<=', $end->toDateString())
                ->get(['id', 'workout_assignment_id', 'workout_program_day_id', 'scheduled_date', 'status']);

            $days = $locked->program->days->keyBy('day_number');
            $created = $restDays = $skipped = 0;

            for ($date = $start; $date->lte($end); $date = $date->addDay()) {
                $dateString = $date->toDateString();

                if ($dateString < $locked->starts_on->toDateString()
                    || ($locked->ends_on !== null && $dateString > $locked->ends_on->toDateString())) {
                    continue;
                }

                $onDate = $existing->filter(fn ($entry) => substr((string) $entry->getRawOriginal('scheduled_date'), 0, 10) === $dateString);
                $day = $days->get($date->dayOfWeekIso);

                if ($day !== null) {
                    $blocked = $onDate->contains(fn ($entry) => $entry->status === ScheduleEntryStatus::REST_DAY
                        || (int) $entry->workout_program_day_id === $day->id);

                    if ($blocked) {
                        $skipped++;

                        continue;
                    }

                    ScheduleEntry::create([
                        'trainee_id' => $locked->trainee_id,
                        'workout_assignment_id' => $locked->id,
                        'workout_program_day_id' => $day->id,
                        'scheduled_date' => $dateString,
                        'status' => ScheduleEntryStatus::SCHEDULED,
                    ]);
                    $created++;

                    continue;
                }

                if ($onDate->contains(fn ($entry) => $entry->status !== ScheduleEntryStatus::CANCELED)) {
                    $skipped++;

                    continue;
                }

                ScheduleEntry::create([
                    'trainee_id' => $locked->trainee_id,
                    'workout_assignment_id' => $locked->id,
                    'workout_program_day_id' => null,
                    'scheduled_date' => $dateString,
                    'status' => ScheduleEntryStatus::REST_DAY,
                    'status_changed_at' => now(),
                ]);
                $restDays++;
            }

            $this->auditLogger->log($actor, AuditAction::SCHEDULE_GENERATED->value, $locked, [
                'trainee_id' => $locked->trainee_id,
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'created' => $created,
                'rest_days' => $restDays,
                'skipped' => $skipped,
            ]);

            return ['created' => $created, 'rest_days' => $restDays, 'skipped' => $skipped];
        }, 3);
    }

    public function cancel(User $actor, ScheduleEntry $entry): ScheduleEntry
    {
        return DB::transaction(function () use ($actor, $entry) {
            $locked = ScheduleEntry::query()->lockForUpdate()->with('assignment.program')->findOrFail($entry->id);

            if ($locked->assignment !== null) {
                $this->assertCanManage($actor, $locked->assignment);
            } elseif ($locked->trainee_id !== $actor->id) {
                throw new AuthorizationException(__('This schedule entry cannot be changed.'));
            }

            if (! in_array($locked->status, [ScheduleEntryStatus::SCHEDULED, ScheduleEntryStatus::REST_DAY], true)) {
                throw ValidationException::withMessages(['entry' => __('Only scheduled or rest-day entries can be canceled.')]);
            }

            $locked->forceFill([
                'status' => ScheduleEntryStatus::CANCELED,
                'status_changed_at' => now(),
            ])->save();

            $this->auditLogger->log($actor, AuditAction::SCHEDULE_ENTRY_CANCELED->value, $locked, [
                'trainee_id' => $locked->trainee_id,
                'workout_assignment_id' => $locked->workout_assignment_id,
            ]);

            return $locked;
        }, 3);
    }

    /**
     * @return Collection<int, ScheduleEntry>
     */
    public function range(int $traineeId, string $from, string $to, ?int $coachId = null, ?User $lapsedViewer = null): Collection
    {
        return ScheduleEntry::query()
            ->where('trainee_id', $traineeId)
            ->where('scheduled_date', '>=', $from)
            ->where('scheduled_date', '<=', $to)
            ->when($coachId !== null, fn ($query) => $query->whereHas('assignment.program', fn ($program) => $program->ownedByCoach($coachId)))
            // Trainee viewing their own schedule: hide post-lapse coach programs (SubscriptionService rule).
            ->when($lapsedViewer !== null, fn ($query) => $query->where(function ($visible) use ($lapsedViewer) {
                $visible->whereNull('workout_assignment_id')
                    ->orWhereHas('assignment', fn ($assignment) => app(SubscriptionService::class)->applyTraineeVisibility($assignment, $lapsedViewer));
            }))
            ->with('day.cardioItems')
            ->orderBy('scheduled_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * Attach a completed workout session to a schedule entry (same transaction as the session).
     */
    public function completeEntry(User $trainee, int $entryId, WorkoutSession $session): void
    {
        $entry = ScheduleEntry::query()->lockForUpdate()->find($entryId);

        $invalid = fn (string $message) => ValidationException::withMessages(['schedule_entry_id' => __($message)]);

        if (! $entry || $entry->trainee_id !== $trainee->id || $entry->workout_assignment_id !== $session->workout_assignment_id) {
            throw $invalid('The selected schedule entry is not available.');
        }

        if (! in_array($entry->status, [ScheduleEntryStatus::SCHEDULED, ScheduleEntryStatus::MISSED], true)) {
            throw $invalid('This schedule entry can no longer be completed.');
        }

        if ($session->completed_at === null) {
            throw $invalid('A schedule entry can only be linked to a completed session.');
        }

        // The session must be on the entry date (or one day either side) in the trainee timezone.
        $sessionDate = CarbonImmutable::parse($session->started_at)
            ->setTimezone($this->timezoneFor($trainee->id))
            ->startOfDay();
        $entryDate = CarbonImmutable::parse(substr((string) $entry->getRawOriginal('scheduled_date'), 0, 10), $sessionDate->getTimezone())->startOfDay();

        if (abs($sessionDate->diffInDays($entryDate)) > 1) {
            throw $invalid('The session date must be within one day of the scheduled date.');
        }

        $entry->forceFill([
            'status' => ScheduleEntryStatus::COMPLETED,
            'workout_session_id' => $session->id,
            'status_changed_at' => now(),
        ])->save();
    }

    /**
     * Undo completion when the linked session is soft-deleted or no longer completed: back to
     * scheduled, or missed when the date has already passed in the trainee's timezone.
     */
    public function releaseForSession(WorkoutSession $session): void
    {
        $entry = ScheduleEntry::query()->where('workout_session_id', $session->id)->lockForUpdate()->first();

        if (! $entry) {
            return;
        }

        $passed = substr((string) $entry->getRawOriginal('scheduled_date'), 0, 10) < $this->todayFor($entry->trainee_id);

        $entry->forceFill([
            'workout_session_id' => null,
            'status' => $passed ? ScheduleEntryStatus::MISSED : ScheduleEntryStatus::SCHEDULED,
            'status_changed_at' => now(),
        ])->save();
    }

    /** Cancel still-scheduled and rest-day entries after the assignment's end date. */
    public function cancelFutureEntries(WorkoutAssignment $assignment): int
    {
        $endsOn = $assignment->ends_on?->toDateString() ?? $this->todayFor($assignment->trainee_id);

        return ScheduleEntry::query()
            ->where('workout_assignment_id', $assignment->id)
            ->whereIn('status', [ScheduleEntryStatus::SCHEDULED->value, ScheduleEntryStatus::REST_DAY->value])
            ->where('scheduled_date', '>', $endsOn)
            ->update(['status' => ScheduleEntryStatus::CANCELED->value, 'status_changed_at' => now()]);
    }

    /**
     * Mark still-scheduled entries whose date is before "today" in the trainee's timezone as
     * missed. Idempotent; only rows currently 'scheduled' are ever written.
     */
    public function markMissed(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        // Local "today" is at most UTC date + 1 (UTC+14), so anything on/after that cannot be missed yet.
        $upperBound = $now->setTimezone('UTC')->addDay()->toDateString();
        $marked = 0;

        DB::table('schedule_entries')
            ->leftJoin('trainee_profiles', 'trainee_profiles.user_id', '=', 'schedule_entries.trainee_id')
            ->where('schedule_entries.status', ScheduleEntryStatus::SCHEDULED->value)
            ->where('schedule_entries.scheduled_date', '<', $upperBound)
            ->select(['schedule_entries.id', 'schedule_entries.scheduled_date', 'trainee_profiles.timezone'])
            ->chunkById(500, function ($rows) use ($now, &$marked) {
                $todayByTimezone = [];
                $ids = [];

                foreach ($rows as $row) {
                    $timezone = $this->normalizeTimezone($row->timezone);
                    $today = $todayByTimezone[$timezone] ??= $now->setTimezone($timezone)->toDateString();

                    if (substr((string) $row->scheduled_date, 0, 10) < $today) {
                        $ids[] = $row->id;
                    }
                }

                if ($ids !== []) {
                    $marked += DB::table('schedule_entries')
                        ->whereIn('id', $ids)
                        ->where('status', ScheduleEntryStatus::SCHEDULED->value)
                        ->update([
                            'status' => ScheduleEntryStatus::MISSED->value,
                            'status_changed_at' => $now,
                            'updated_at' => $now,
                        ]);
                }
            }, 'schedule_entries.id', 'id');

        Log::info('schedule.mark_missed', ['marked' => $marked]);

        return $marked;
    }

    public const ADHERENCE_WEEKS = 4;

    /**
     * Adherence over the last N weeks (default 4, ending today in the trainee timezone) from schedule
     * entries on this coach's own programs. Rest days and canceled entries are not counted.
     *
     * @return array{from: string, to: string, completed: int, missed: int, scheduled: int, percent: int|null}
     */
    public function adherenceSummary(int $traineeId, int $coachId, int $weeks = self::ADHERENCE_WEEKS, ?CarbonImmutable $now = null): array
    {
        $to = CarbonImmutable::parse($this->todayFor($traineeId, $now));
        $from = $to->subDays($weeks * 7 - 1);

        $counts = ScheduleEntry::query()
            ->where('trainee_id', $traineeId)
            ->whereBetween('scheduled_date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('status', [ScheduleEntryStatus::COMPLETED->value, ScheduleEntryStatus::MISSED->value, ScheduleEntryStatus::SCHEDULED->value])
            ->whereHas('assignment.program', fn ($program) => $program->ownedByCoach($coachId))
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->all();

        return ['from' => $from->toDateString(), 'to' => $to->toDateString()] + self::adherenceFromCounts($counts);
    }

    /**
     * Pure calculation. Percent = completed / (completed + missed), i.e. over entries already resolved;
     * entries still `scheduled` inside the window (today, or awaiting the missed sweep) are reported
     * separately. Null when nothing has been resolved yet.
     *
     * @param  array<string, int|string>  $counts  keyed by schedule status value
     * @return array{completed: int, missed: int, scheduled: int, percent: int|null}
     */
    public static function adherenceFromCounts(array $counts): array
    {
        $completed = (int) ($counts[ScheduleEntryStatus::COMPLETED->value] ?? 0);
        $missed = (int) ($counts[ScheduleEntryStatus::MISSED->value] ?? 0);
        $scheduled = (int) ($counts[ScheduleEntryStatus::SCHEDULED->value] ?? 0);
        $resolved = $completed + $missed;

        return [
            'completed' => $completed,
            'missed' => $missed,
            'scheduled' => $scheduled,
            'percent' => $resolved === 0 ? null : (int) round($completed / $resolved * 100),
        ];
    }

    /**
     * The actor must own the program: the assigning coach (with an active relationship to the
     * trainee) for coach programs, the trainee themself for trainee-owned programs.
     */
    private function assertCanManage(User $actor, WorkoutAssignment $assignment): void
    {
        $assignment->loadMissing('program', 'trainee');
        $program = $assignment->program;

        $allowed = match (true) {
            $program === null => false,
            $program->owner_type === WorkoutProgram::OWNER_TRAINEE => $actor->id === $assignment->trainee_id
                && $program->trainee_owner_id === $actor->id,
            default => $actor->isCoach()
                && $program->coach_id === $actor->id
                && $assignment->trainee !== null
                && $actor->isCoachingFor($assignment->trainee, CoachService::WORKOUT),
        };

        if (! $allowed) {
            throw new AuthorizationException(__('You cannot manage this schedule.'));
        }
    }
}
