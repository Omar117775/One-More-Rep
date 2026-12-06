<?php

namespace App\Services\Auth;

use App\Enums\Enums\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Single implementation of "complete a password reset", shared by the API and web flows.
 */
class PasswordResetService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @return string A Password::* status constant; Password::PASSWORD_RESET means success.
     */
    public function reset(string $email, string $token, string $password, string $passwordConfirmation, string $channel = 'web'): string
    {
        // Inactive accounts cannot complete a reset; the token is left untouched and the failure is generic.
        $existing = User::query()->where('email', strtolower(trim($email)))->first();

        if ($existing !== null && ! $existing->is_active) {
            return Password::INVALID_TOKEN;
        }

        return Password::reset(
            [
                'email' => strtolower(trim($email)),
                'password' => $password,
                'password_confirmation' => $passwordConfirmation,
                'token' => $token,
            ],
            fn (User $user, string $password) => $this->applyReset($user, $password, $channel)
        );
    }

    /**
     * Completes a reset for an already-verified user (the email-code flow proved mailbox control).
     */
    public function resetForUser(User $user, string $password, string $channel = 'api'): void
    {
        $this->applyReset($user, $password, $channel);
        Password::broker()->deleteToken($user);
    }

    private function applyReset(User $user, string $password, string $channel): void
    {
        $user->forceFill([
            'password' => Hash::make($password),
        ])->setRememberToken(Str::random(60));

        // A valid reset token proves control of the inbox, so it also verifies the email.
        // This does NOT verify the identity of the person; it is only evidence of mailbox control.
        // The email column is deliberately never written by this workflow.
        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()]);
        }

        $isFirstPasswordSet = $this->isFirstPasswordSet($user);

        $user->save();
        $user->tokens()->delete();
        $this->revokeWebSessions($user);

        if ($isFirstPasswordSet) {
            $this->logFirstPasswordSet($user, $channel);
        } else {
            $this->auditLogger->log($user, AuditAction::AUTH_PASSWORD_RESET->value, $user, [
                'target_user_id' => $user->id,
            ]);
        }

        event(new PasswordReset($user));
    }

    private function userAudits(User $user)
    {
        return AuditLog::query()->where('entity_type', $user->getMorphClass())->where('entity_id', $user->id);
    }

    private function isFirstPasswordSet(User $user): bool
    {
        // Only accounts provisioned by an admin (user.created exists) have a "first password set";
        // legacy accounts without that row log an ordinary reset.
        if (! $this->userAudits($user)->where('action', AuditAction::USER_CREATED->value)->exists()) {
            return false;
        }

        return ! $this->userAudits($user)
            ->whereIn('action', [AuditAction::USER_FIRST_PASSWORD_SET->value, AuditAction::AUTH_PASSWORD_RESET->value])
            ->exists();
    }

    private function logFirstPasswordSet(User $user, string $channel): void
    {
        $created = $this->userAudits($user)->where('action', AuditAction::USER_CREATED->value)->oldest('created_at')->first();
        $createdBy = $created?->actor_user_id;

        $this->auditLogger->log($user, AuditAction::USER_FIRST_PASSWORD_SET->value, $user, [
            'target_user_id' => $user->id,
            'created_by_user_id' => $createdBy,
            'account_created_at' => $created?->created_at?->toIso8601String(),
            'invited_by' => $createdBy,
            'channel' => $channel,
            'set_at' => now()->toIso8601String(),
        ]);
    }

    /**
     * Existing browser sessions must not survive a password reset (database session driver only).
     */
    private function revokeWebSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
