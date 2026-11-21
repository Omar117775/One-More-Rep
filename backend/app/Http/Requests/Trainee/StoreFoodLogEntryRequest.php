<?php

namespace App\Http\Requests\Trainee;

use App\Enums\Enums\MealType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Manual add: a food plus EITHER grams OR portion_id + count. The server computes every nutrient; the client can
 * never send numbers, a source, a confidence or a user id (422).
 */
class StoreFoodLogEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        return [
            'food_id' => ['required', 'integer', Rule::exists('foods', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'meal' => ['required', Rule::enum(MealType::class)],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'grams' => ['required_without:portion_id', 'prohibits:portion_id', 'numeric', 'gt:0', 'max:20000', 'decimal:0,2'],
            'portion_id' => ['required_without:grams', 'integer', 'min:1'],
            'count' => ['required_with:portion_id', 'prohibits:grams', 'numeric', 'gt:0', 'max:1000', 'decimal:0,2'],
            'client_entry_id' => ['nullable', 'uuid'],

            'user_id' => ['prohibited'],
            'source' => ['prohibited'],
            'confidence' => ['prohibited'],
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
