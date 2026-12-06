<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\AuthCodePurpose;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\AuthCodeService;
use App\Services\Auth\AuthCodeVerification;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class EmailVerificationController extends Controller
{
    public function __construct(private readonly AuthCodeService $codes) {}

    /**
     * PUBLIC (no bearer): the link is opened from a mail client. Access is proven by the signed URL (checked here, not
     * by the `signed` middleware, so an expired link can render a friendly page) AND by the hash of the user's email,
     * compared in constant time. Unknown ids and wrong hashes get the same answer so the response is no account oracle.
     * Browsers get an HTML page; API clients (expectsJson) keep the JSON contract.
     */
    public function verify(Request $request, AuditLogger $audit, int $id, string $hash): JsonResponse|Response
    {
        $state = $this->resolveState($request, $audit, $id, $hash);

        if ($request->expectsJson()) {
            return match ($state) {
                'verified' => response()->json(['message' => __('Email verified successfully.')]),
                'already' => response()->json(['message' => __('Email already verified.')]),
                default => abort(403, __('Invalid verification link.')),
            };
        }

        return response()
            ->view('auth.email-verified', ['state' => $state], match ($state) {
                'verified', 'already' => 200,
                'expired' => 410,
                default => 403,
            })
            ->header('Cache-Control', 'no-store');
    }

    /** @return 'verified'|'already'|'invalid'|'expired' */
    private function resolveState(Request $request, AuditLogger $audit, int $id, string $hash): string
    {
        if (! URL::hasCorrectSignature($request)) {
            return 'invalid';
        }

        if (! URL::signatureHasNotExpired($request)) {
            return 'expired';
        }

        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return 'invalid';
        }

        if ($user->hasVerifiedEmail()) {
            return 'already';
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
            $audit->log(null, AuditAction::USER_EMAIL_VERIFIED->value, $user, ['target_user_id' => $user->id]);
        }

        return 'verified';
    }

    /** Issues a new six-digit code (older unconsumed ones die) and mails it synchronously. */
    public function send(Request $request): JsonResponse
    {
        $user = $request->user();
        $cooldown = (int) config('auth_codes.resend_cooldown_seconds', 60);

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => __('Email already verified.'), 'data' => ['resend_available_in' => 0]]);
        }

        $result = $this->codes->issueAndSend($user, AuthCodePurpose::EMAIL_VERIFICATION);

        if (! $result->wasIssued()) {
            return response()->json([
                'message' => __('Please wait before requesting another code.'),
                'code' => 'code_resend_cooldown',
                'retry_after' => $result->retryAfter,
            ], 429, ['Retry-After' => $result->retryAfter]);
        }

        return response()->json([
            'message' => __('Verification notification sent.'),
            'data' => ['resend_available_in' => $cooldown],
        ]);
    }

    public function verifyCode(Request $request, AuditLogger $audit): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:32']]);

        /** @var User $user */
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => __('Email already verified.')]);
        }

        $code = trim((string) $request->input('code'));

        $outcome = preg_match('/^\d{6}$/', $code) === 1
            ? $this->codes->verify($user, AuthCodePurpose::EMAIL_VERIFICATION, $code)
            : AuthCodeVerification::Invalid;

        if ($outcome !== AuthCodeVerification::Valid) {
            throw ValidationException::withMessages(['code' => self::failureMessage($outcome)]);
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
            $audit->log(null, AuditAction::USER_EMAIL_VERIFIED->value, $user, ['target_user_id' => $user->id, 'channel' => 'code']);
        }

        return response()->json(['message' => __('Email verified successfully.')]);
    }

    public static function failureMessage(AuthCodeVerification $outcome): string
    {
        return match ($outcome) {
            AuthCodeVerification::Expired => __('This code has expired. Request a new one.'),
            AuthCodeVerification::TooManyAttempts => __('Too many attempts. Request a new code.'),
            default => __('The code is invalid.'),
        };
    }
}
