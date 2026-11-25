<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

class ForgotPasswordController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:255']]);
        $email = strtolower(trim((string) $request->input('email')));

        // Deferred so the response time does not reveal whether the account exists (mail is slow only for real accounts).
        // The response is always the same generic message to prevent enumeration.
        defer(fn () => Password::sendResetLink(['email' => $email]));

        return response()->json(['message' => __('If the account exists, a reset link has been sent.')]);
    }
}
