<?php

namespace App\Http\Requests\Auth;

use App\Services\Auth\LoginService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Validator;

/**
 * Self-service account deletion: the signed-in user re-confirms their own password and explicitly confirms. A wrong
 * password counts toward the shared per-account failed-login lockout (LoginService), like a failed login, so a stolen
 * token cannot be used to guess the password; a locked-out account gets 429 before the password is even checked.
 */
class DeleteAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:255'],
            'confirm' => ['accepted'],
        ];
    }

    public function after(LoginService $login): array
    {
        return [
            function (Validator $validator) use ($login): void {
                $user = $this->user();
                $login->assertNotLockedOut((string) $user->email);

                if ($validator->errors()->has('password')) {
                    return;
                }

                if (! Hash::check((string) $this->input('password'), (string) $user->getAuthPassword())) {
                    $login->recordFailure((string) $user->email, $user, 'api_account_deletion');
                    $validator->errors()->add('password', __('The password is incorrect.'));
                }
            },
        ];
    }
}
