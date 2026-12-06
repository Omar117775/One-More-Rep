<?php

namespace App\Services\Auth;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\AuthCodePurpose;
use App\Models\Role;
use App\Models\TraineeProfile;
use App\Models\User;
use App\Services\Accounts\AccountProvisioningService;
use App\Services\Audit\AuditLogger;
use App\Support\RequestMemo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Public trainee self-registration (owner decision G). Coaches and super admins stay admin-created.
 *
 * The account is created inactive for the gate (activated_at NULL) and with an unverified email. The role is
 * always trainee, whatever the client sent. The six-digit verification code is mailed synchronously.
 */
class RegistrationService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly AuthCodeService $authCodes,
    ) {}

    /** Keyed digest: the address itself never appears in a cache key. */
    public static function emailLimitKey(string $email): string
    {
        return 'register-email:'.hash_hmac('sha256', strtolower(trim($email)), (string) config('app.key'));
    }

    /** @param array{name: string, email: string, password: string, locale?: string, timezone?: string} $data */
    public function register(array $data): User
    {
        $email = strtolower(trim($data['email']));

        // Per-email budget (default 3 per day) counts successful registrations only.
        $limitKey = self::emailLimitKey($email);

        if (RateLimiter::tooManyAttempts($limitKey, (int) config('activation.register.per_email_per_day', 3))) {
            throw new ThrottleRequestsException('Too many registrations for this address.', null, ['Retry-After' => RateLimiter::availableIn($limitKey)]);
        }

        try {
            $user = DB::transaction(function () use ($data, $email): User {
                $user = new User([
                    'name' => trim($data['name']),
                    'email' => $email,
                    'password' => $data['password'], // the 'hashed' cast hashes it
                    'locale' => $data['locale'] ?? 'en',
                    'timezone' => $data['timezone'] ?? 'UTC',
                ]);
                $user->forceFill(['is_active' => true, 'email_verified_at' => null, 'activated_at' => null, 'activation_source' => null])->save();

                $user->roles()->sync([Role::firstOrCreate(['name' => 'trainee'])->id]);
                RequestMemo::flushAfterWrite('sub:');
                RequestMemo::flushAfterWrite('coach-access:');

                // Same zone as the account: the profile zone drives schedule day boundaries (QA D3).
                TraineeProfile::firstOrCreate(['user_id' => $user->id], ['timezone' => $user->timezone]);

                // Ids only: no email, password or token in the audit trail.
                $this->auditLogger->log(null, AuditAction::USER_REGISTERED->value, $user, [
                    'target_user_id' => $user->id,
                    'role' => 'trainee',
                    'channel' => 'api',
                    'terms_accepted' => true,
                ]);

                return $user->fresh(['roles', 'coachProfile', 'traineeProfile']);
            });
        } catch (QueryException $exception) {
            throw AccountProvisioningService::emailConflict($exception) ?? $exception;
        }

        RateLimiter::hit($limitKey, 86400);

        // Sent synchronously (a deferred task is lost on a scale-to-zero host). A mail problem never undoes the account:
        // issueAndSend logs the exception class only and the user can request a new code.
        $this->authCodes->issueAndSend($user, AuthCodePurpose::EMAIL_VERIFICATION);

        return $user;
    }
}
