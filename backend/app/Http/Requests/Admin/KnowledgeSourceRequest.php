<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create or update a knowledge source. License and the reason we may use the work are mandatory. */
class KnowledgeSourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'title' => [$required, 'string', 'min:2', 'max:255'],
            'publisher' => [$required, 'string', 'min:2', 'max:255'],
            'authors' => ['sometimes', 'nullable', 'string', 'max:500'],
            'url' => ['sometimes', 'nullable', 'url:http,https', 'max:500'],
            'license' => [$required, 'string', 'min:2', 'max:255'],
            'rights_note' => [$required, 'string', 'min:10', 'max:1000'],
            'language' => [$required, Rule::in(['en', 'ar'])],
        ];
    }
}
