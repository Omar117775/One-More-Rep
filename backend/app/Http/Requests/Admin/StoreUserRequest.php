<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email', 'confirmed'],
            'email_confirmation' => ['required', 'string'],
            'role' => ['required', 'in:coach,trainee'],
            'locale' => ['sometimes', 'in:en,ar'],
            'timezone' => ['sometimes', 'timezone'],

            'password' => ['prohibited'],
            'password_confirmation' => ['prohibited'],
            'is_active' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'roles' => ['prohibited'],
            'user_id' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['email', 'email_confirmation'] as $field) {
            if ($this->has($field)) {
                $this->merge([$field => strtolower(trim((string) $this->input($field)))]);
            }
        }
    }
}
