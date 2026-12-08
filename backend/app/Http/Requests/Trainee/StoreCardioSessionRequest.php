<?php

namespace App\Http\Requests\Trainee;

use App\Enums\Enums\CardioActivityType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCardioSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [
            'activity_type' => ['required', Rule::enum(CardioActivityType::class)],
            'duration_seconds' => ['required', 'integer', 'between:1,86400'],
            'distance_km' => ['nullable', 'numeric', 'between:0,1000'],
            'average_heart_rate' => ['nullable', 'integer', 'between:30,250'],
            'performed_at' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:now'],
            // Completing a planned item: both ids are required together and verified server-side.
            'workout_day_cardio_item_id' => ['nullable', 'integer', 'min:1', 'required_with:schedule_entry_id'],
            'schedule_entry_id' => ['nullable', 'integer', 'min:1', 'required_with:workout_day_cardio_item_id'],

            // Idempotency key: a retried POST with the same key returns the existing row.
            'client_entry_id' => ['nullable', 'uuid'],

            'trainee_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }
}
