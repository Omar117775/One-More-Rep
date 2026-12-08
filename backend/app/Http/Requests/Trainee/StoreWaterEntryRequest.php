<?php

namespace App\Http\Requests\Trainee;

use Illuminate\Foundation\Http\FormRequest;

class StoreWaterEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [
            'amount_ml' => ['required', 'integer', 'between:50,2000'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'client_entry_id' => ['nullable', 'uuid'],
        ];
    }
}
