<?php

namespace App\Http\Requests\Trainee;

use App\Enums\Enums\MealType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The food of an entry never changes (delete and re-add instead); amount, meal and date can. */
class UpdateFoodLogEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [
            'meal' => ['sometimes', Rule::enum(MealType::class)],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'grams' => ['sometimes', 'prohibits:portion_id,count', 'numeric', 'gt:0', 'max:20000', 'decimal:0,2'],
            'portion_id' => ['sometimes', 'integer', 'min:1'],
            'count' => ['required_with:portion_id', 'prohibits:grams', 'numeric', 'gt:0', 'max:1000', 'decimal:0,2'],

            'food_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'source' => ['prohibited'],
            'confidence' => ['prohibited'],
            'client_entry_id' => ['prohibited'],
            'kcal' => ['prohibited'],
            'protein_g' => ['prohibited'],
            'carbs_g' => ['prohibited'],
            'fat_g' => ['prohibited'],
            'fiber_g' => ['prohibited'],
            'sodium_mg' => ['prohibited'],
            'data_quality' => ['prohibited'],
        ];
    }
}
