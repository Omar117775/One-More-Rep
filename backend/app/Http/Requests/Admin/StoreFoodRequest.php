<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\FoodKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create a food (super admin). A non-recipe food must state its data quality, source and a source note (a label or
 * dataset citation). A recipe states none of the numbers: they are computed from its ingredients.
 */
class StoreFoodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    protected function isRecipe(): bool
    {
        return $this->input('kind') === FoodKind::RECIPE->value;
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
        $recipe = $this->isRecipe();
        $nutrient = fn (float $max) => $recipe ? ['prohibited'] : ['required', 'numeric', 'min:0', 'max:'.$max, 'decimal:0,2'];

        return [
            'name_en' => ['required', 'string', 'min:2', 'max:200'],
            'name_ar' => ['nullable', 'string', 'min:1', 'max:200'],
            'kind' => ['required', Rule::enum(FoodKind::class)],
            'category' => ['required', 'string', 'min:2', 'max:80'],
            'brand' => ['nullable', 'string', 'max:120'],
            'barcode' => ['nullable', 'string', 'regex:/^[0-9]{8,14}$/', Rule::unique('foods', 'barcode')],
            'kcal' => $nutrient(1000),
            'protein_g' => $nutrient(100),
            'carbs_g' => $nutrient(100),
            'fat_g' => $nutrient(100),
            'fiber_g' => $recipe ? ['prohibited'] : ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'sugars_g' => $recipe ? ['prohibited'] : ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'sat_fat_g' => $recipe ? ['prohibited'] : ['nullable', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'sodium_mg' => $recipe ? ['prohibited'] : ['nullable', 'numeric', 'min:0', 'max:40000', 'decimal:0,2'],
            'data_quality' => $recipe ? ['prohibited'] : ['required', Rule::in(['measured', 'estimate'])],
            'source' => $recipe ? ['prohibited'] : ['required', Rule::in(['usda_fdc', 'admin', 'owner_dataset'])],
            'source_ref' => $recipe ? ['prohibited'] : [
                Rule::requiredIf(fn () => $this->input('source') === 'usda_fdc'),
                'nullable', 'string', 'max:64',
                Rule::unique('foods', 'source_ref')->where(fn ($q) => $q->where('source', $this->input('source'))),
            ],
            'source_license' => ['nullable', 'string', 'max:120'],
            'source_note' => $recipe ? ['nullable', 'string', 'max:500'] : ['required', 'string', 'min:3', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
            'ingredients' => $recipe ? ['required', 'array', 'min:1', 'max:50'] : ['prohibited'],
            'ingredients.*.food_id' => ['required', 'integer', 'distinct', Rule::exists('foods', 'id')->where(fn ($q) => $q->whereNull('deleted_at')->where('kind', '!=', FoodKind::RECIPE->value))],
            'ingredients.*.grams' => ['required', 'numeric', 'gt:0', 'max:100000', 'decimal:0,2'],

            'id' => ['prohibited'],
            'created_by' => ['prohibited'],
            'reviewed_by' => ['prohibited'],
            'reviewed_at' => ['prohibited'],
        ];
    }
}
