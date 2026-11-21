<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\AliasLocale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFoodAliasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'alias' => ['required', 'string', 'min:1', 'max:200'],
            'locale' => ['required', Rule::enum(AliasLocale::class)],
        ];
    }
}
