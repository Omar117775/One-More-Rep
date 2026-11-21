<?php

namespace App\Services\Auth;

use App\Enums\Enums\AuditAction;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class LoginService
{
    /**
     * ONE precomputed bcrypt hash (cost 12 = BCRYPT_ROUNDS in .env.example) of a random string that was discarded.
     * The unknown-account path checks against it, so it costs exactly one Hash::check like a known account and
     * never a Hash::make. If production BCRYPT_ROUNDS changes, regenerate this constant at the same cost.
     */
    public const DUMMY_HASH = '$2y$12$MF23mdNsAS1lNZlxYpm94OG6vi1Ajl08UMeuU4pFlbenfRmYP.cSO';

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public static function dummyHash(): string
    {
        return self::DUMMY_HASH;
    }

    /** Bcrypt cost encoded in DUMMY_HASH (`$2y$<cost>$…`); `app:production-check` compares it with BCRYPT_ROUNDS. */
    public static function dummyHashCost(): int
    {
        return (int) substr(self::DUMMY_HASH, 4, 2);
    }

    /** S-M2: failed attempts allowed per account (all IPs together) per hour. */
    public const MAX_FAILED_PER_ACCOUNT = 20;

    private function accountKey(string $email): string
    {
        return 'login-failed:'.$this->emailDigest($email);
    }

    /** Keyed digest: a leaked audit row or cache key cannot be reversed with a dictionary of emails. */
    private function emailDigest(string $email): string
    {
        return hash_hmac('sha256', strtolower(trim($email)), (string) config('app.key'));
    }

    /**
     * Refuses (429) once the account has had too many FAILED attempts in the last hour. Successful logins are
     * never counted, so the legitimate user is not locked out by attempts that did not fail.
     */
    public function assertNotLockedOut(string $email): void
    {
        $key = $this->accountKey($email);

        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILED_PER_ACCOUNT)) {
            throw new ThrottleRequestsException('Too many login attempts.', null, ['Retry-After' => RateLimiter::availableIn($key)]);
        }
    }

    public function attempt(string $email, string $password, string $channel = 'api'): ?User
    {
        $email = strtolower(trim($email));
        $this->assertNotLockedOut($email);
        $user = User::where('email', $email)->first();

        if (! $user) {
            // Equalize timing with the found-user path so account existence is not revealed.
            Hash::check($password, self::dummyHash());
            $this->recordFailure($email, null, $channel);

            return null;
        }

        if (! Hash::check($password, $user->password)) {
            $this->recordFailure($email, $user, $channel);

            return null;
        }

        if (! $user->is_active) {
            $this->recordFailure($email, $user, $channel);

            return null;
        }

        $user->last_login_at = now();
        $user->save();

        return $user->fresh(['roles', 'coachProfile', 'traineeProfile']);
    }

    /**
     * S-M2: failed logins are audited with the user id when the account exists, otherwise with a SHA-256 of the
     * submitted email (an unknown address is never stored in clear). Passwords are never recorded.
     */
    public function recordFailure(string $email, ?User $user, string $channel = 'api'): void
    {
        $metadata = ['channel' => $channel];

        RateLimiter::hit($this->accountKey($email), 3600);

        if ($user === null) {
            $metadata['email_hmac'] = $this->emailDigest($email);
        }

        // An unsaved User gives the audit row entity_type 'user' with a null entity id.
        $this->auditLogger->log(null, AuditAction::AUTH_LOGIN_FAILED->value, $user ?? new User, $metadata + ($user !== null ? ['user_id' => $user->id] : []));
    }
}
