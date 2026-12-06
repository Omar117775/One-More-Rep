<?php

namespace App\Services\Auth;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\AuthCodePurpose;
use App\Models\AuthCode;
use App\Models\User;
use App\Notifications\PasswordResetCodeNotification;
use App\Notifications\VerificationCodeNotification;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Six-digit email codes. Cooldown, hourly cap and attempt limits are DB-backed (auth_codes rows), because the
 * cache store is per-container on the hosted test environment. Only an HMAC of the code is stored.
 * The code itself is never logged or audited.
 */
class AuthCodeService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function issue(User $user, AuthCodePurpose $purpose): AuthCodeIssueResult
    {
        return DB::transaction(function () use ($user, $purpose): AuthCodeIssueResult {
            // Serialise concurrent issues for one user (no-op on SQLite) so the cooldown and the cap cannot be raced.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            $now = now();
            AuthCode::query()->where('user_id', $user->id)->where('created_at', '<', $now->copy()->subDay())->delete();

            $day = AuthCode::query()
                ->where('user_id', $user->id)->where('purpose', $purpose->value)
                ->where('created_at', '>', $now->copy()->subDay())
                ->orderBy('created_at')->get(['created_at', 'attempts']);

            // Rolling 24 h caps (silent for the caller: same outward shape as a cooldown). Rows are kept at least 24 h.
            if ($day->isNotEmpty()
                && ($day->sum('attempts') >= (int) config('auth_codes.max_failed_per_day', 10)
                    || $day->count() >= (int) config('auth_codes.max_issues_per_day', 10))) {
                return AuthCodeIssueResult::throttled((int) ceil($now->floatDiffInSeconds($day->first()->created_at->copy()->addDay())));
            }

            $recent = AuthCode::query()
                ->where('user_id', $user->id)->where('purpose', $purpose->value)
                ->where('created_at', '>', $now->copy()->subHour())
                ->orderBy('created_at')->pluck('created_at');

            $cooldown = (int) config('auth_codes.resend_cooldown_seconds', 60);
            $last = $recent->last();

            if ($last !== null && $last->copy()->addSeconds($cooldown)->gt($now)) {
                return AuthCodeIssueResult::throttled((int) ceil($now->floatDiffInSeconds($last->copy()->addSeconds($cooldown))));
            }

            $cap = (int) config('auth_codes.max_per_hour', 5);

            if ($recent->count() >= $cap) {
                $oldestCounted = $recent->get($recent->count() - $cap);

                return AuthCodeIssueResult::throttled((int) ceil($now->floatDiffInSeconds($oldestCounted->copy()->addHour())));
            }

            AuthCode::query()->where('user_id', $user->id)->where('purpose', $purpose->value)
                ->whereNull('consumed_at')->update(['consumed_at' => $now]);

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

            AuthCode::query()->create([
                'user_id' => $user->id,
                'purpose' => $purpose->value,
                'code_hash' => $this->hash($user, $purpose, $code),
                'attempts' => 0,
                'expires_at' => $now->copy()->addMinutes((int) config('auth_codes.ttl_minutes', 15)),
            ]);

            $this->audit->log(null, AuditAction::AUTH_CODE_ISSUED->value, $user, [
                'target_user_id' => $user->id,
                'purpose' => $purpose->value,
            ]);

            return AuthCodeIssueResult::issued($code);
        });
    }

    /**
     * Issues a code and mails it synchronously. A mail failure is logged (exception class only) and never thrown.
     */
    public function issueAndSend(User $user, AuthCodePurpose $purpose): AuthCodeIssueResult
    {
        $result = $this->issue($user, $purpose);

        if (! $result->wasIssued()) {
            return $result;
        }

        try {
            $user->notify($purpose === AuthCodePurpose::PASSWORD_RESET
                ? new PasswordResetCodeNotification((string) $result->code)
                : new VerificationCodeNotification((string) $result->code));
        } catch (Throwable $e) {
            Log::warning('Auth code email could not be sent.', ['purpose' => $purpose->value, 'exception' => $e::class]);
        }

        return $result;
    }

    public function verify(User $user, AuthCodePurpose $purpose, string $code): AuthCodeVerification
    {
        return DB::transaction(function () use ($user, $purpose, $code): AuthCodeVerification {
            // Same user-row lock as issue(), so parallel guesses cannot all read the daily sum before it grows.
            User::query()->whereKey($user->getKey())->lockForUpdate()->first();

            // Per-account cap: failed attempts over all codes of this purpose in the last 24 h.
            $failedToday = (int) AuthCode::query()
                ->where('user_id', $user->id)->where('purpose', $purpose->value)
                ->where('created_at', '>', now()->subDay())->sum('attempts');

            if ($failedToday >= (int) config('auth_codes.max_failed_per_day', 10)) {
                return AuthCodeVerification::TooManyAttempts;
            }

            $row = AuthCode::query()
                ->where('user_id', $user->id)->where('purpose', $purpose->value)
                ->whereNull('consumed_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if ($row === null) {
                return AuthCodeVerification::Invalid;
            }

            if ($row->expires_at->lte(now())) {
                return AuthCodeVerification::Expired;
            }

            $max = (int) config('auth_codes.max_attempts', 5);

            if ($row->attempts >= $max) {
                return AuthCodeVerification::TooManyAttempts;
            }

            if (hash_equals($row->code_hash, $this->hash($user, $purpose, $code))) {
                $row->forceFill(['consumed_at' => now()])->save();

                return AuthCodeVerification::Valid;
            }

            $row->forceFill(['attempts' => $row->attempts + 1])->save();

            $this->audit->log(null, AuditAction::AUTH_CODE_VERIFICATION_FAILED->value, $user, [
                'target_user_id' => $user->id,
                'purpose' => $purpose->value,
                'attempts' => $row->attempts,
            ]);

            return AuthCodeVerification::Invalid;
        });
    }

    /** Burns the same work as a real check so an unknown account costs about the same (no timing oracle). */
    public function dummyVerify(string $code): void
    {
        hash_equals($this->hash(null, AuthCodePurpose::PASSWORD_RESET, '000000'), $this->hash(null, AuthCodePurpose::PASSWORD_RESET, $code));
    }

    private function hash(?User $user, AuthCodePurpose $purpose, string $code): string
    {
        $key = (string) config('app.key');
        $key = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7), true) : $key;

        return hash_hmac('sha256', ($user?->id ?? 0).'|'.$purpose->value.'|'.$code, $key);
    }
}
