<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\Auth\PasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class ResetPasswordController extends Controller
{
    public function __construct(private readonly PasswordResetService $passwordResets) {}

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = $this->passwordResets->reset(
            (string) $request->email,
            (string) $request->token,
            (string) $request->password,
            (string) $request->password_confirmation,
            'api',
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json(['message' => __('Password has been reset.')]);
        }

        throw ValidationException::withMessages(['email' => __('Invalid or expired reset token.')]);
    }
}
