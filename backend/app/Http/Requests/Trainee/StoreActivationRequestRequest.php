<?php

namespace App\Http\Requests\Trainee;

use Illuminate\Foundation\Http\FormRequest;

class StoreActivationRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [
            'requested_plan_id' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:500'],

            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
            'reference' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }
}
