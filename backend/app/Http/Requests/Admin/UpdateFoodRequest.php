<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\FoodDataQuality;
use App\Enums\Enums\FoodKind;
use App\Models\Food;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Partial update of a food. The kind never changes; the numbers and provenance of a recipe are engine-owned. */
class UpdateFoodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    private function food(): ?Food
    {
        $id = $this->route('food') ?? $this->route('id');

        return Food::query()->find($id instanceof Food ? $id->id : $id);
    }

    public function rules(): array
    {
        $food = $this->food();
        $recipe = $food?->kind === FoodKind::RECIPE;
        $number = fn (float $max, bool $nullable = false) => $recipe ? ['prohibited'] : ['sometimes', $nullable ? 'nullable' : 'required', 'numeric', 'min:0', 'max:'.$max, 'decimal:0,2'];

        return [
            'name_en' => ['sometimes', 'required', 'string', 'min:2', 'max:200'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'min:1', 'max:200'],
            'category' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:120'],
            'barcode' => ['sometimes', 'nullable', 'string', 'regex:/^[0-9]{8,14}$/', Rule::unique('foods', 'barcode')->ignore($food?->id)],
            'kcal' => $number(1000),
            'protein_g' => $number(100),
            'carbs_g' => $number(100),
            'fat_g' => $number(100),
            'fiber_g' => $number(100, true),
            'sugars_g' => $number(100, true),
            'sat_fat_g' => $number(100, true),
            'sodium_mg' => $number(40000, true),
            // "calculated" is set only by an importer (USDA FNDDS survey dishes). It may be KEPT when editing such a food,
            // but never newly assigned by hand (admins enter measured or estimate values).
            'data_quality' => $recipe ? ['prohibited'] : ['sometimes', 'required', Rule::in($food?->data_quality === FoodDataQuality::CALCULATED ? ['measured', 'estimate', 'calculated'] : ['measured', 'estimate'])],
            'source' => $recipe ? ['prohibited'] : ['sometimes', 'required', Rule::in(['usda_fdc', 'admin', 'owner_dataset'])],
            'source_ref' => $recipe ? ['prohibited'] : [
                'sometimes', 'nullable', 'string', 'max:64',
                Rule::unique('foods', 'source_ref')->ignore($food?->id)->where(fn ($q) => $q->where('source', $this->input('source', $food?->source->value))),
            ],
            'source_license' => ['sometimes', 'nullable', 'string', 'max:120'],
            'source_note' => ['sometimes', 'required', 'string', 'min:3', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],

            'kind' => ['prohibited'],
            'ingredients' => ['prohibited'],
            'id' => ['prohibited'],
            'created_by' => ['prohibited'],
            'reviewed_by' => ['prohibited'],
            'reviewed_at' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $food = $this->food();
            if ($food === null || $food->kind === FoodKind::RECIPE) {
                return;
            }
            $source = $this->input('source', $food->source->value);
            $ref = $this->has('source_ref') ? $this->input('source_ref') : $food->source_ref;
            if ($source === 'usda_fdc' && ($ref === null || $ref === '')) {
                $validator->errors()->add('source_ref', __('A USDA FoodData Central food needs its FDC id as source_ref.'));
            }
        }];
    }
}
