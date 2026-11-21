<?php

namespace App\Http\Requests\Coach;

use App\Enums\Enums\CoachService;
use App\Http\Requests\Trainee\GenerateScheduleRequest;
use App\Services\Coaching\CoachTraineeAccess;

/**
 * Coach web form for schedule generation: same rules and 92-day horizon as the API request. The
 * `trainee` route parameter is resolved (and tenant-checked, 404 otherwise) before validation so the
 * horizon is computed in the trainee's timezone.
 */
class GenerateTraineeScheduleRequest extends GenerateScheduleRequest
{
    public function authorize(): bool
    {
        $coach = $this->user();

        if (! $coach?->isCoach()) {
            return false;
        }

        $trainee = app(CoachTraineeAccess::class)->resolveTrainee($coach, (int) $this->route('trainee'), CoachService::WORKOUT);
        $this->route()->setParameter('trainee', $trainee);

        return true;
    }
}
