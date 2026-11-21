<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\FoodKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetRecipeIngredientsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        // Web forms post blank spare rows: drop rows where both fields are empty.
        if (is_array($this->input('ingredients'))) {
            $this->merge(['ingredients' => array_values(array_filter(
                $this->input('ingredients'),
                fn ($row) => ! is_array($row) || ($row['food_id'] ?? '') !== '' || ($row['grams'] ?? '') !== '',
            ))]);
        }
    }

    public function rules(): array
    {
        return [
            'ingredients' => ['required', 'array', 'min:1', 'max:50'],
            'ingredients.*.food_id' => ['required', 'integer', 'distinct', Rule::exists('foods', 'id')->where(fn ($q) => $q->whereNull('deleted_at')->where('kind', '!=', FoodKind::RECIPE->value))],
            'ingredients.*.grams' => ['required', 'numeric', 'gt:0', 'max:100000', 'decimal:0,2'],
        ];
    }
}
