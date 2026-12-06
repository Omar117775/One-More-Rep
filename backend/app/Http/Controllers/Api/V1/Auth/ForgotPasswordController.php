<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Enums\AuthCodePurpose;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\AuthCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ForgotPasswordController extends Controller
{
    public function __construct(private readonly AuthCodeService $codes) {}

    public function store(Request $request): JsonResponse
    {
        $started = hrtime(true);
        $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = strtolower(trim((string) $request->input('email')));

        // The branch for a real account sends mail (slow); the other does nothing. A constant response-time floor hides
        // the difference. The response is always the same generic message to prevent enumeration; cooldown and cap
        // violations are silent for the same reason.
        $user = User::query()->where('email', $email)->where('is_active', true)->whereNull('account_deleted_at')->first();

        if ($user !== null) {
            $this->codes->issueAndSend($user, AuthCodePurpose::PASSWORD_RESET);
        }

        $floorMs = (int) config('auth_codes.forgot_password_min_response_ms', 1500);
        $elapsedMs = (int) ((hrtime(true) - $started) / 1_000_000);

        if ($floorMs > $elapsedMs) {
            usleep(($floorMs - $elapsedMs) * 1000);
        }

        return response()->json(['message' => __('If the account exists, a reset code has been sent.')]);
    }
}
