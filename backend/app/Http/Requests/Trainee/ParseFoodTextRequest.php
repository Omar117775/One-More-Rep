<?php

namespace App\Http\Requests\Trainee;

use App\Enums\Enums\MealType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "Describe what you ate": free text plus an optional meal and date. Nothing is saved by this request. */
class ParseFoodTextRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'min:2', 'max:500'],
            'meal' => ['sometimes', 'nullable', Rule::enum(MealType::class)],
            'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }
}
