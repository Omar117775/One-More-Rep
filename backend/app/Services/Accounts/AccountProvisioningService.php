<?php

namespace App\Services\Accounts;

use App\Enums\Enums\AuditAction;
use App\Models\CoachProfile;
use App\Models\Role;
use App\Models\TraineeProfile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\RequestMemo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Super admins are the only actors that create coach and trainee accounts.
 * The new account gets an unusable random password; the owner sets their own
 * through an emailed set-password link, which also proves inbox control.
 */
class AccountProvisioningService
{
    private const ALLOWED_ROLES = ['coach', 'trainee'];

    private bool $resetLinkSent = false;

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{name: string, email: string, role: string, locale?: string, timezone?: string}  $data
     */
    public function create(User $admin, array $data): User
    {
        Gate::forUser($admin)->authorize('create', User::class);

        $role = (string) ($data['role'] ?? '');

        if (! in_array($role, self::ALLOWED_ROLES, true)) {
            throw ValidationException::withMessages([
                'role' => __('Only coach and trainee accounts can be created.'),
            ]);
        }

        $email = strtolower(trim((string) $data['email']));

        try {
            $user = $this->createInTransaction($admin, $data, $role, $email);
        } catch (QueryException $exception) {
            throw self::emailConflict($exception) ?? $exception;
        }

        $this->resetLinkSent = $this->sendSetPasswordLink($email);

        return $user;
    }

    /**
     * Maps a unique-constraint failure (lost race on the email column) to a 422 validation error.
     */
    public static function emailConflict(QueryException $exception): ?ValidationException
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'unique') || str_contains($message, 'duplicate key')) {
            return ValidationException::withMessages(['email' => __('The email has already been taken.')]);
        }

        return null;
    }

    private function createInTransaction(User $admin, array $data, string $role, string $email): User
    {
        return DB::transaction(function () use ($admin, $data, $role, $email) {
            $user = new User([
                'name' => $data['name'],
                'email' => $email,
                'password' => Hash::make(Str::password(64)),
                'locale' => $data['locale'] ?? 'en',
                'timezone' => $data['timezone'] ?? 'UTC',
            ]);
            $user->forceFill([
                'is_active' => true,
                'email_verified_at' => null,
            ])->save();

            $user->roles()->sync([Role::firstOrCreate(['name' => $role])->id]);
            RequestMemo::flushAfterWrite('sub:');
            RequestMemo::flushAfterWrite('coach-access:');

            if ($role === 'coach') {
                CoachProfile::firstOrCreate(['user_id' => $user->id], ['display_name' => $user->name, 'is_active' => true]);
            } else {
                // Same zone as the account: the profile zone drives schedule day boundaries (QA D3).
                TraineeProfile::firstOrCreate(['user_id' => $user->id], ['timezone' => $user->timezone]);
            }

            $this->auditLogger->log($admin, AuditAction::USER_CREATED->value, $user, [
                'created_by_user_id' => $admin->id,
                'target_user_id' => $user->id,
                'role' => $role,
            ]);

            return $user->fresh(['roles', 'coachProfile', 'traineeProfile']);
        });
    }

    /**
     * Whether the set-password email was handed off successfully for the last create() call.
     */
    public function resetLinkSent(): bool
    {
        return $this->resetLinkSent;
    }

    private function sendSetPasswordLink(string $email): bool
    {
        try {
            return Password::broker()->sendResetLink(['email' => $email]) === Password::RESET_LINK_SENT;
        } catch (Throwable $exception) {
            // The account is already committed; mail problems must not undo it. Never report() the exception:
            // transport errors embed the recipient address. Log the class only.
            Log::warning('Account invitation email could not be sent.', ['exception' => $exception::class]);

            return false;
        }
    }
}
