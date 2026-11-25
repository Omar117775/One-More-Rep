<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AnalyticsOverviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->isTrainee() || $this->user()?->isCoach());
    }

    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            // "today" is the trainee's local calendar day: the window is bucketed in that timezone, not UTC.
            'to' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:'.$this->localToday()->toDateString()],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $to = $this->toDate();

            if ($this->filled('from') && CarbonImmutable::parse($this->input('from'))->gt($to)) {
                $validator->errors()->add('from', __('The start date must be before or equal to the end date.'));
            }

            if ($this->fromDate()->diffInDays($to) + 1 > 366) {
                $validator->errors()->add('from', __('The analytics range cannot exceed 366 days.'));
            }
        });
    }

    public function fromDate(): CarbonImmutable
    {
        if ($this->filled('from')) {
            return CarbonImmutable::parse($this->input('from'))->startOfDay();
        }

        return $this->toDate()->subDays(29)->startOfDay();
    }

    public function toDate(): CarbonImmutable
    {
        if ($this->filled('to')) {
            return CarbonImmutable::parse($this->input('to'))->startOfDay();
        }

        return $this->localToday();
    }

    /** Today's date in the subject trainee's timezone: the route trainee for coaches, the caller for trainees. */
    private function localToday(): CarbonImmutable
    {
        $subject = $this->route('trainee');
        $traineeId = $subject instanceof User ? $subject->id : $this->user()?->id;
        $timezone = $traineeId !== null
            ? app(ScheduleService::class)->timezoneFor((int) $traineeId)
            : (string) config('app.timezone');

        return CarbonImmutable::parse(CarbonImmutable::now($timezone)->toDateString())->startOfDay();
    }
}
