<?php

namespace App\Http\Requests\Trainee;

use App\Models\User;
use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Used by both the trainee and the coach schedule-generation endpoints; ownership is checked in the service. */
class GenerateScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'assignment_id' => ['required', 'integer', 'min:1'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],

            'trainee_id' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['from', 'to'])) {
                return;
            }

            // Bound the window to [today, today + 92 days] in the target trainee timezone.
            $routeTrainee = $this->route('trainee');
            $traineeId = $routeTrainee instanceof User ? $routeTrainee->id : $this->user()->id;
            $schedule = app(ScheduleService::class);
            $horizon = CarbonImmutable::parse($schedule->todayFor($traineeId))->addDays(ScheduleService::MAX_RANGE_DAYS);

            if (CarbonImmutable::parse($this->input('to'))->gt($horizon)) {
                $validator->errors()->add('to', __('Schedules can be generated at most :days days ahead.', ['days' => ScheduleService::MAX_RANGE_DAYS]));
            }
        });
    }
}
