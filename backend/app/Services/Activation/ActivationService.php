<?php

namespace App\Services\Activation;

use App\Enums\Enums\ActivationRequestStatus;
use App\Enums\Enums\ActivationSource;
use App\Enums\Enums\AuditAction;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\ActivationCode;
use App\Models\ActivationRequest;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Strict activation gate (owner decision H; docs/architecture/ACTIVATION_AND_PROGRESS.md).
 *
 * Activation is a permanent "first unlock" flag on the user (users.activated_at / activation_source). It is
 * independent of subscription expiry. Coaches and super admins are exempt. Everything the gate decides is
 * computed here from server data; the client only ever displays the result.
 */
class ActivationService
{
    private const REFERENCE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function gateEnabled(): bool
    {
        return (bool) config('activation.gate_enabled', true);
    }

    /** True when this user is blocked from protected functionality until activated. */
    public function requiresActivation(User $user): bool
    {
        if (! $this->gateEnabled() || $user->isActivated()) {
            return false;
        }

        // Only trainee accounts are gated; coaches and super admins are exempt (also when multi-role).
        return $user->isTrainee() && ! $user->isCoach() && ! $user->isSuperAdmin();
    }

    /** 'active' (activated, exempt or gate off) | 'pending' (open request) | 'none'. */
    public function status(User $user): string
    {
        if (! $this->requiresActivation($user)) {
            return 'active';
        }

        return $this->pendingRequest($user) !== null ? 'pending' : 'none';
    }

    public function pendingRequest(User $user): ?ActivationRequest
    {
        return ActivationRequest::query()
            ->where('user_id', $user->id)
            ->where('status', ActivationRequestStatus::PENDING->value)
            ->first();
    }

    /**
     * The block shown by /auth/me and the activation endpoints.
     *
     * @return array{status: string, pending_request: ?array<string, mixed>}
     */
    public function payload(User $user): array
    {
        $status = $this->status($user);
        $pending = $status === 'pending' ? $this->pendingRequest($user) : null;

        return [
            'status' => $status,
            'pending_request' => $pending === null ? null : $this->requestPayload($pending),
        ];
    }

    /** @return array<string, mixed> */
    public function requestPayload(ActivationRequest $request): array
    {
        return [
            'id' => $request->id,
            'reference' => $request->reference,
            'status' => $request->status->value,
            'requested_plan_id' => $request->requested_plan_id,
            'note' => $request->note,
            'created_at' => $request->created_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * Create the user's activation request, or return the open one (idempotent: one pending per user).
     *
     * @return array{0: ActivationRequest, 1: bool} the request and whether it was newly created
     */
    public function request(User $user, ?int $planId, ?string $note): array
    {
        if ($user->isActivated() || ! $this->requiresActivation($user)) {
            throw ValidationException::withMessages(['activation' => __('This account does not need activation.')]);
        }

        if ($planId !== null) {
            $plan = SubscriptionPlan::query()->find($planId);

            if ($plan === null || ! $plan->is_active || $plan->service !== null || $plan->account_type !== SubscriptionAccountType::TRAINEE) {
                throw ValidationException::withMessages(['requested_plan_id' => __('The selected plan is not available.')]);
            }
        }

        return DB::transaction(function () use ($user, $planId, $note): array {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $existing = $this->pendingRequest($user);

            if ($existing !== null) {
                return [$existing, false];
            }

            for ($attempt = 0; $attempt < 5; $attempt++) {
                try {
                    $request = new ActivationRequest;
                    $request->user_id = $user->id;
                    $request->reference = $this->newReference();
                    $request->requested_plan_id = $planId;
                    $request->note = $note;
                    $request->status = ActivationRequestStatus::PENDING;
                    DB::transaction(fn () => $request->save());   // savepoint: a reference collision must not abort the outer transaction

                    break;
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt === 4) {
                        throw $e;
                    }
                }
            }

            $this->auditLogger->log($user, AuditAction::ACTIVATION_REQUESTED->value, $request, [
                'activation_request_id' => $request->id,
                'user_id' => $user->id,
                'requested_plan_id' => $planId,
            ]);

            return [$request, true];
        }, attempts: 3);
    }

    /** Super admin: activate an account without a code. Idempotent-safe: an activated account is refused. */
    public function adminActivate(User $admin, User $target, string $reason): User
    {
        if (! $admin->isSuperAdmin()) {
            abort(403);
        }

        return DB::transaction(function () use ($admin, $target, $reason): User {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            // E2E 2026-12-03 (security review): a deleted (de-identified) account must not be activated.
            if ($locked->account_deleted_at !== null) {
                throw ValidationException::withMessages(['user' => __('A deleted account cannot be activated.')]);
            }

            if (! $locked->isTrainee() || $locked->isCoach() || $locked->isSuperAdmin()) {
                throw ValidationException::withMessages(['user' => __('Only trainee accounts are activated.')]);
            }

            if ($locked->isActivated()) {
                throw ValidationException::withMessages(['user' => __('This account is already activated.')]);
            }

            $this->activate($locked, ActivationSource::ADMIN_GRANT, $admin, ['reason' => $reason]);
            $this->fulfilPendingRequest($locked, null, $admin);

            return $locked->fresh();
        }, attempts: 3);
    }

    /** Super admin: cancel an open request (a note is required). */
    public function cancelRequest(User $admin, ActivationRequest $request, string $note): ActivationRequest
    {
        if (! $admin->isSuperAdmin()) {
            abort(403);
        }

        return DB::transaction(function () use ($admin, $request, $note): ActivationRequest {
            $locked = ActivationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ActivationRequestStatus::PENDING) {
                throw ValidationException::withMessages(['request' => __('Only pending requests can be canceled.')]);
            }

            // A live admin-issued code linked to the request must be revoked first so nothing dangles.
            if (ActivationCode::query()->where('activation_request_id', $locked->id)->whereNull('revoked_at')->whereNull('redeemed_at')->exists()) {
                throw ValidationException::withMessages(['request' => __('Revoke the activation code issued for this request first.')]);
            }

            $locked->status = ActivationRequestStatus::CANCELED;
            $locked->handled_by = $admin->id;
            $locked->handled_at = CarbonImmutable::now();
            $locked->resolution_note = $note;
            $locked->save();

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_REQUEST_CANCELED->value, $locked, [
                'activation_request_id' => $locked->id,
                'target_user_id' => $locked->user_id,
            ]);

            return $locked;
        }, attempts: 3);
    }

    /**
     * Mark the user activated by a redeemed code and fulfil the linked request. Call inside the redemption
     * transaction with the user row locked. An already-activated account keeps its original source.
     */
    public function activateByCode(User $lockedUser, ActivationCode $code): void
    {
        if (! $lockedUser->isActivated()) {
            $this->activate($lockedUser, ActivationSource::CODE, null, ['activation_code_id' => $code->id]);
        }

        $this->fulfilPendingRequest($lockedUser, $code, null);
    }

    /**
     * Mark the user activated by a verified payment (gateway or zero-value voucher). Call inside the payment
     * transaction with the user row locked. An already-activated account keeps its original source; an open
     * activation request is closed (canceled: the account was activated by payment).
     */
    public function activateByPayment(User $lockedUser, int $paymentId): void
    {
        if (! $lockedUser->isActivated()) {
            $this->activate($lockedUser, ActivationSource::PAYMENT, null, ['payment_id' => $paymentId]);
        }

        $this->fulfilPendingRequest($lockedUser, null, null, 'Account activated by a verified payment.');
    }

    /** Grandfather one user (command). Returns false when already activated or deleted. */
    public function grandfather(User $user): bool
    {
        return DB::transaction(function () use ($user): bool {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->isActivated() || $locked->account_deleted_at !== null) {
                return false;
            }

            $this->activate($locked, ActivationSource::GRANDFATHERED, null, []);

            return true;
        });
    }

    /** @param array<string, mixed> $context */
    private function activate(User $lockedUser, ActivationSource $source, ?User $actor, array $context): void
    {
        $now = CarbonImmutable::now();

        // whereNull makes the transition happen exactly once even under a race.
        $updated = DB::table('users')->where('id', $lockedUser->id)->whereNull('activated_at')
            ->update(['activated_at' => $now, 'activation_source' => $source->value, 'updated_at' => $now]);

        if ($updated === 1) {
            $lockedUser->forceFill(['activated_at' => $now, 'activation_source' => $source])->syncOriginal();

            $this->auditLogger->log($actor, AuditAction::USER_ACTIVATED->value, $lockedUser, [
                'target_user_id' => $lockedUser->id,
                'activation_source' => $source->value,
            ] + $context);
        }
    }

    private function fulfilPendingRequest(User $lockedUser, ?ActivationCode $code, ?User $admin, string $note = 'Account activated by a super admin.'): void
    {
        $request = ActivationRequest::query()
            ->where('user_id', $lockedUser->id)
            ->where('status', ActivationRequestStatus::PENDING->value)
            ->lockForUpdate()
            ->first();

        if ($request === null) {
            return;
        }

        // The status/code pair is one CHECK: fulfilled requires a code. An admin grant without a code cancels instead.
        if ($code === null) {
            $request->status = ActivationRequestStatus::CANCELED;
            $request->handled_by = $admin?->id;
            $request->handled_at = CarbonImmutable::now();
            $request->resolution_note = $note;
            $request->save();

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_REQUEST_CANCELED->value, $request, [
                'activation_request_id' => $request->id,
                'target_user_id' => $lockedUser->id,
                'reason' => 'admin_activation',
            ]);

            return;
        }

        $request->status = ActivationRequestStatus::FULFILLED;
        $request->handled_by = $code->issued_by;
        $request->handled_at = CarbonImmutable::now();
        $request->fulfilled_code_id = $code->id;
        $request->save();

        $this->auditLogger->log(null, AuditAction::ACTIVATION_REQUEST_FULFILLED->value, $request, [
            'activation_request_id' => $request->id,
            'activation_code_id' => $code->id,
            'target_user_id' => $lockedUser->id,
        ]);
    }

    private function newReference(): string
    {
        $body = '';
        for ($i = 0; $i < 6; $i++) {
            $body .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
        }

        return 'AR-'.$body;
    }
}
