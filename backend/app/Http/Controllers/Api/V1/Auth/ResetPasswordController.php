<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\AuthCodePurpose;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthCodeService;
use App\Services\Auth\AuthCodeVerification;
use App\Services\Auth\PasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class ResetPasswordController extends Controller
{
    public function __construct(
        private readonly PasswordResetService $passwordResets,
        private readonly AuthCodeService $codes,
        private readonly AuditLogger $audit,
    ) {}

    /** Accepts the legacy `token` (link) OR the six-digit `code`. */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required_without:code', 'nullable', 'string', 'max:255'],
            'code' => ['required_without:token', 'nullable', 'string', 'max:32'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255', 'confirmed', PasswordRule::defaults()],
        ]);

        if ($request->filled('code') && ! $request->filled('token')) {
            return $this->resetWithCode($request);
        }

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

    private function resetWithCode(Request $request): JsonResponse
    {
        $email = strtolower(trim((string) $request->input('email')));
        $code = trim((string) $request->input('code'));
        $user = User::query()->where('email', $email)->first();

        // Unknown, inactive and wrong-code all give the same message (no account oracle).
        if ($user === null || ! $user->is_active || $user->account_deleted_at !== null) {
            $this->codes->dummyVerify($code);

            throw ValidationException::withMessages(['code' => __('The code is invalid.')]);
        }

        $outcome = DB::transaction(function () use ($user, $code, $request): AuthCodeVerification {
            $outcome = preg_match('/^\d{6}$/', $code) === 1
                ? $this->codes->verify($user, AuthCodePurpose::PASSWORD_RESET, $code)
                : AuthCodeVerification::Invalid;

            if ($outcome === AuthCodeVerification::Valid) {
                $this->passwordResets->resetForUser($user, (string) $request->input('password'), 'api');
                $this->audit->log($user, AuditAction::AUTH_PASSWORD_RESET_BY_CODE->value, $user, ['target_user_id' => $user->id]);
            }

            return $outcome;
        });

        if ($outcome !== AuthCodeVerification::Valid) {
            // Public endpoint: one generic message for every failure (expired and locked-out would reveal a live code).
            throw ValidationException::withMessages(['code' => __('The code is invalid.')]);
        }

        return response()->json(['message' => __('Password has been reset.')]);
    }
}
