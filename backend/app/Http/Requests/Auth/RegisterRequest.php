<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Public trainee registration (owner decision G). Everything privileged is prohibited: the role is forced to
 * trainee by the service and an account is never created activated, verified or with an elevated flag.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::defaults()],
            'locale' => ['sometimes', 'in:en,ar'],
            'timezone' => ['sometimes', 'timezone'],
            'accept_terms' => ['required', 'accepted'],
            'device_name' => ['sometimes', 'string', 'max:100'],

            'role' => ['prohibited'],
            'roles' => ['prohibited'],
            'is_active' => ['prohibited'],
            'activated_at' => ['prohibited'],
            'activation_source' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'coach_id' => ['prohibited'],
            'trainee_id' => ['prohibited'],
            'user_id' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => strtolower(trim((string) $this->input('email')))]);
        }
    }
}
