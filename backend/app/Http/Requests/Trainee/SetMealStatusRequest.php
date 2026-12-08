<?php

namespace App\Http\Requests\Trainee;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Mark a plan meal eaten or skipped on a date (within one day of today; checked by the service). */
class SetMealStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'status' => ['required', Rule::in(['eaten', 'skipped'])],
            'client_entry_id' => ['nullable', 'uuid'],
        ];
    }
}
