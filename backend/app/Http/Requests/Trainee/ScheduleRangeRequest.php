<?php

namespace App\Http\Requests\Trainee;

use App\Services\Training\ScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ScheduleRangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->hasAny(['from', 'to'])) {
                return;
            }

            $from = CarbonImmutable::parse($this->input('from'));
            $to = CarbonImmutable::parse($this->input('to'));

            if ($from->diffInDays($to) + 1 > ScheduleService::MAX_RANGE_DAYS) {
                $validator->errors()->add('to', __('The range cannot exceed :days days.', ['days' => ScheduleService::MAX_RANGE_DAYS]));
            }
        });
    }
}
