<?php

namespace App\Http\Requests\Trainee;

use App\Enums\Enums\MealType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Confirm lines of an AI parse: per line the food and EITHER grams OR portion_id + count. The server recomputes every
 * nutrient; the client can never send numbers, a source, a confidence or a user id (422).
 */
class ConfirmFoodParseRequest extends FormRequest
{
    private const FORBIDDEN = ['user_id', 'source', 'confidence', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'fiber_g', 'sodium_mg', 'data_quality'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->isTrainee();
    }

    public function rules(): array
    {
        $rules = [
            'parse_id' => ['required', 'uuid'],
            'meal' => ['sometimes', 'nullable', Rule::enum(MealType::class)],
            'date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*' => ['array'],
            'items.*.line_id' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
            'items.*.food_id' => ['required', 'integer', Rule::exists('foods', 'id')->whereNull('deleted_at')->where('is_active', true)],
            'items.*.grams' => ['required_without:items.*.portion_id', 'prohibits:items.*.portion_id', 'numeric', 'gt:0', 'max:20000', 'decimal:0,2'],
            'items.*.portion_id' => ['required_without:items.*.grams', 'integer', 'min:1'],
            'items.*.count' => ['required_with:items.*.portion_id', 'prohibits:items.*.grams', 'numeric', 'gt:0', 'max:1000', 'decimal:0,2'],
            'items.*.client_entry_id' => ['required', 'uuid'],
        ];

        foreach (self::FORBIDDEN as $field) {
            $rules[$field] = ['prohibited'];
            $rules['items.*.'.$field] = ['prohibited'];
        }

        return $rules;
    }
}
