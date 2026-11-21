<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST) or update (PATCH) a portion. A portion exists only when sourced, so a source note is required. */
class SaveFoodPortionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name_en' => [$required, 'string', 'min:1', 'max:120'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'min:1', 'max:120'],
            'grams' => [$required, 'numeric', 'gt:0', 'max:20000', 'decimal:0,2'],
            'is_default' => ['sometimes', 'boolean'],
            'source' => [$required, Rule::in(['usda_fdc', 'admin', 'owner_dataset'])],
            'source_ref' => ['sometimes', 'nullable', 'string', 'max:64'],
            'source_note' => [$required, 'string', 'min:3', 'max:500'],
        ];
    }
}
