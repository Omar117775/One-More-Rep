<?php

namespace App\Http\Requests\Coach;

use App\Http\Requests\Trainee\ScheduleRangeRequest;
use App\Services\Coaching\CoachTraineeAccess;
use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;

/** Agenda range on the coach trainee page; defaults to two weeks starting today (trainee timezone). */
class TraineeAgendaRequest extends ScheduleRangeRequest
{
    public const DEFAULT_DAYS = 14;

    public function authorize(): bool
    {
        $coach = $this->user();

        if (! $coach?->isCoach()) {
            return false;
        }

        $trainee = app(CoachTraineeAccess::class)->resolveTrainee($coach, (int) $this->route('trainee'));
        $this->route()->setParameter('trainee', $trainee);
        $this->applyDefaultRange($trainee->id);

        return true;
    }

    /** Runs only after the tenant check: the timezone of an arbitrary trainee id is never read. */
    private function applyDefaultRange(int $traineeId): void
    {
        if ($this->filled('from') && $this->filled('to')) {
            return;
        }

        $today = CarbonImmutable::parse(app(ScheduleService::class)->todayFor($traineeId));

        $from = (string) $this->input('from');
        $start = $today;

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) === 1) {
            try {
                $start = CarbonImmutable::parse($from);
            } catch (\Throwable) {
                // Invalid dates fall through to the normal validation error.
            }
        }

        $this->merge([
            'from' => $this->input('from') ?: $today->toDateString(),
            'to' => $this->input('to') ?: $start->addDays(self::DEFAULT_DAYS - 1)->toDateString(),
        ]);
    }
}
