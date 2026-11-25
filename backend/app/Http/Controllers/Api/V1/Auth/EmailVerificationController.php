<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /**
     * PUBLIC (no bearer): the link is opened from a mail client. Access is proven by the signed URL (route middleware
     * `signed`) AND by the hash of the user's email, compared in constant time. Unknown ids and wrong hashes get the
     * same 403 so the response is no account oracle.
     */
    public function verify(Request $request, AuditLogger $audit, int $id, string $hash): JsonResponse
    {
        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403, __('Invalid verification link.'));
        }

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => __('Email already verified.')]);
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
            $audit->log(null, AuditAction::USER_EMAIL_VERIFIED->value, $user, ['target_user_id' => $user->id]);
        }

        return response()->json(['message' => __('Email verified successfully.')]);
    }

    public function send(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => __('Email already verified.')]);
        }

        // Q-L9: deferred until after the response so mail latency is not on the request path.
        defer(fn () => $user->sendEmailVerificationNotification());

        return response()->json(['message' => __('Verification notification sent.')]);
    }
}
