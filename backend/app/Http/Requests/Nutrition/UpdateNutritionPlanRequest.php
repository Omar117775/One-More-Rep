<?php

namespace App\Http\Requests\Nutrition;

use Illuminate\Validation\Validator;

class UpdateNutritionPlanRequest extends StoreNutritionPlanRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [...$this->headerRules(false), ...$this->treeRules(false), ...$this->prohibitedRules()];
    }

    public function withValidator(Validator $validator): void
    {
        parent::withValidator($validator);

        $validator->after(function (Validator $validator) {
            $editable = ['title', 'notes', 'is_active', 'starts_on', 'ends_on', 'days'];

            if (array_intersect($editable, array_keys($this->all())) === []) {
                $validator->errors()->add('plan', __('At least one editable field is required.'));
            }
        });
    }
}
