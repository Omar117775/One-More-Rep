<?php

namespace App\Services\Relationships;

use App\Enums\Enums\ActivationItemKind;
use App\Enums\Enums\AuditAction;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\EntitlementSource;
use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\RelationshipType;
use App\Models\ActivationCode;
use App\Models\ActivationCodeItem;
use App\Models\CoachTraineeRelationship;
use App\Models\Payment;
use App\Models\ServiceEntitlement;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionService;
use App\Services\Training\WorkoutProgramService;
use App\Support\RequestMemo;
use App\Support\Subscriptions\DurationCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Coach-trainee links and their service entitlements are managed exclusively by super admins.
 * A trainee may have several active coaches (one active link per coach+trainee pair); new links are
 * always primary. Lock order everywhere: trainee -> coach -> relationship -> entitlements.
 */
class RelationshipService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly WorkoutProgramService $programs,
        private readonly SubscriptionService $subscriptions,
        private readonly DurationCalculator $durations,
    ) {}

    /**
     * @param  list<CoachService>  $services  Entitlements granted together with the link (requires `$reason`).
     */
    public function assign(User $admin, int $coachId, int $traineeId, array $services = [], ?string $reason = null): CoachTraineeRelationship
    {
        Gate::forUser($admin)->authorize('create', CoachTraineeRelationship::class);

        if ($coachId === $admin->id) {
            throw ValidationException::withMessages([
                'coach_id' => __('You cannot assign yourself as a coach.'),
            ]);
        }

        if ($coachId === $traineeId) {
            throw ValidationException::withMessages([
                'coach_id' => __('A user cannot be assigned as their own coach.'),
            ]);
        }

        if ($services !== []) {
            $this->requireReason((string) $reason);
        }

        try {
            RequestMemo::flushAfterWrite('coach-access:');

            return DB::transaction(function () use ($admin, $coachId, $traineeId, $services, $reason) {
                $trainee = $this->lockTrainee($traineeId);

                if (! $trainee->is_active || ! $trainee->isTrainee()) {
                    throw ValidationException::withMessages([
                        'trainee_id' => __('The selected trainee is not available.'),
                    ]);
                }

                // Lock order: trainee -> coach -> relationships -> entitlements.
                $coach = User::query()->lockForUpdate()->find($coachId);

                if (! $coach || ! $coach->isCoach() || ! $coach->is_active || $coach->email_verified_at === null) {
                    throw ValidationException::withMessages([
                        'coach_id' => __('The selected coach is not available.'),
                    ]);
                }

                if ($this->activeExists($coachId, $traineeId)) {
                    throw ValidationException::withMessages([
                        'trainee_id' => __('This coach already has an active relationship with this trainee.'),
                    ]);
                }

                $this->cancelLegacyPending($admin, $coachId, $traineeId);

                $relationship = CoachTraineeRelationship::create([
                    'coach_id' => $coach->id,
                    'trainee_id' => $trainee->id,
                    'relationship_type' => RelationshipType::PRIMARY,
                    'status' => RelationshipStatus::ACTIVE,
                    'started_at' => now(),
                ]);

                $this->auditLogger->log($admin, AuditAction::COACH_RELATIONSHIP_ASSIGNED->value, $relationship, [
                    'coach_id' => $coach->id,
                    'trainee_id' => $trainee->id,
                    'relationship_type' => RelationshipType::PRIMARY->value,
                    'status' => RelationshipStatus::ACTIVE->value,
                ]);

                foreach (array_unique(array_map(fn (CoachService $s) => $s->value, $services)) as $value) {
                    $this->insertEntitlement($admin, $relationship, CoachService::from($value), now(), null, $reason, EntitlementSource::ADMIN_GRANT);
                }

                return $relationship->fresh();
            }, 3);
        } catch (QueryException $exception) {
            $this->rethrowUniqueViolation($exception);

            throw $exception;
        }
    }

    /**
     * Close a legacy pending request (admin only).
     */
    public function reject(User $admin, CoachTraineeRelationship $relationship): CoachTraineeRelationship
    {
        Gate::forUser($admin)->authorize('reject', $relationship);

        RequestMemo::flushAfterWrite('coach-access:');

        return DB::transaction(function () use ($admin, $relationship) {
            $this->lockTrainee($relationship->trainee_id);
            $locked = $this->lockRelationship($relationship);

            if (! $locked->isPending()) {
                throw ValidationException::withMessages([
                    'status' => __('Only pending requests can be rejected.'),
                ]);
            }

            $locked->update([
                'status' => RelationshipStatus::REJECTED,
                'responded_at' => now(),
                'ended_at' => now(),
            ]);

            $this->auditLogger->log($admin, AuditAction::COACH_RELATIONSHIP_REJECTED->value, $locked, [
                'coach_id' => $locked->coach_id,
                'trainee_id' => $locked->trainee_id,
                'relationship_type' => $locked->relationship_type?->value,
                'status' => RelationshipStatus::REJECTED->value,
            ]);

            return $locked->fresh();
        }, 3);
    }

    /**
     * Ending a relationship leaves its entitlement rows untouched: they are inert because every access
     * check requires an active relationship. Nothing is revoked or deleted.
     */
    public function end(User $admin, CoachTraineeRelationship $relationship): CoachTraineeRelationship
    {
        Gate::forUser($admin)->authorize('end', $relationship);

        RequestMemo::flushAfterWrite('coach-access:');

        return DB::transaction(function () use ($admin, $relationship) {
            $this->lockTrainee($relationship->trainee_id);
            $locked = $this->lockRelationship($relationship);

            if (! $locked->isActive()) {
                throw ValidationException::withMessages([
                    'status' => __('Only active assignments can be ended.'),
                ]);
            }

            $locked->update([
                'status' => RelationshipStatus::ENDED,
                'ended_at' => now(),
            ]);

            $this->programs->endActiveForRelationship($admin, $locked->coach_id, $locked->trainee_id);

            $this->auditLogger->log($admin, AuditAction::COACH_RELATIONSHIP_ENDED->value, $locked, [
                'coach_id' => $locked->coach_id,
                'trainee_id' => $locked->trainee_id,
                'relationship_type' => $locked->relationship_type?->value,
                'status' => RelationshipStatus::ENDED->value,
            ]);

            return $locked->fresh();
        }, 3);
    }

    /**
     * Grant a service entitlement on an active relationship. A reason is required. Overlapping periods
     * for the same relationship and service are rejected under the lock chain.
     */
    public function grantService(
        User $admin,
        CoachTraineeRelationship $relationship,
        CoachService $service,
        ?CarbonInterface $startsAt,
        ?CarbonInterface $endsAt,
        string $reason,
        EntitlementSource $source = EntitlementSource::ADMIN_GRANT,
    ): ServiceEntitlement {
        Gate::forUser($admin)->authorize('manageServices', $relationship);

        try {
            RequestMemo::flushAfterWrite('coach-access:');

            return DB::transaction(function () use ($admin, $relationship, $service, $startsAt, $endsAt, $reason, $source) {
                $locked = $this->lockChain($relationship);

                if (! $locked->isActive() || $locked->ended_at !== null) {
                    throw ValidationException::withMessages(['relationship' => __('Services can only be granted on an active relationship.')]);
                }

                return $this->insertEntitlement($admin, $locked, $service, $startsAt ?? now(), $endsAt, $reason, $source);
            }, 3);
        } catch (QueryException $exception) {
            $this->rethrowUniqueViolation($exception, 'service');

            throw $exception;
        }
    }

    /** Revoke an entitlement (rows are never deleted). A reason is required. */
    public function revokeService(User $admin, ServiceEntitlement $entitlement, string $reason, bool $authorize = true): ServiceEntitlement
    {
        $relationship = CoachTraineeRelationship::query()->findOrFail($entitlement->relationship_id);

        // $authorize = false only for a confirmed full refund (RefundService), whose requester was authorized earlier.
        if ($authorize) {
            Gate::forUser($admin)->authorize('manageServices', $relationship);
        }

        $reason = $this->requireReason($reason);

        RequestMemo::flushAfterWrite('coach-access:');

        return DB::transaction(function () use ($admin, $relationship, $entitlement, $reason) {
            $this->lockChain($relationship);
            $locked = ServiceEntitlement::query()->whereKey($entitlement->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->revoked_at !== null) {
                throw ValidationException::withMessages(['service' => __('This entitlement is already revoked.')]);
            }

            $locked->forceFill([
                'revoked_at' => now(),
                'revoked_by' => $admin->id,
                'revoke_reason' => $reason,
            ])->save();

            $this->auditLogger->log($admin, AuditAction::RELATIONSHIP_SERVICE_REVOKED->value, $locked, [
                'relationship_id' => $locked->relationship_id,
                'coach_id' => $relationship->coach_id,
                'trainee_id' => $relationship->trainee_id,
                'service' => $locked->service->value,
                'reason' => $reason,
            ]);

            return $locked->fresh();
        }, 3);
    }

    /**
     * Move the end of a non-revoked entitlement (null = open-ended). The new end must be in the future
     * and extend the current period; overlaps with other entitlements of the same service are rejected.
     */
    public function extendService(User $admin, ServiceEntitlement $entitlement, ?CarbonInterface $endsAt, ?string $reason = null): ServiceEntitlement
    {
        $relationship = CoachTraineeRelationship::query()->findOrFail($entitlement->relationship_id);
        Gate::forUser($admin)->authorize('manageServices', $relationship);

        $reason = $this->requireReason((string) $reason);

        try {
            RequestMemo::flushAfterWrite('coach-access:');

            return DB::transaction(function () use ($admin, $relationship, $entitlement, $endsAt, $reason) {
                $lockedRelationship = $this->lockChain($relationship);
                $locked = ServiceEntitlement::query()->whereKey($entitlement->getKey())->lockForUpdate()->firstOrFail();

                if ($locked->revoked_at !== null) {
                    throw ValidationException::withMessages(['service' => __('A revoked entitlement cannot be extended.')]);
                }

                if (! $lockedRelationship->isActive() || $lockedRelationship->ended_at !== null) {
                    throw ValidationException::withMessages(['relationship' => __('The relationship is not active.')]);
                }

                if ($endsAt !== null && ($endsAt <= now() || $endsAt <= $locked->starts_at)) {
                    throw ValidationException::withMessages(['ends_at' => __('The new end must be in the future and after the start.')]);
                }

                if ($locked->ends_at === null || ($endsAt !== null && $endsAt <= $locked->ends_at)) {
                    throw ValidationException::withMessages(['ends_at' => __('The new end must extend the current period.')]);
                }

                $this->assertNoOverlap($locked->relationship_id, $locked->service, $locked->starts_at, $endsAt, $locked->getKey());

                $previous = $locked->ends_at;
                $locked->forceFill(['ends_at' => $endsAt])->save();

                $this->auditLogger->log($admin, AuditAction::RELATIONSHIP_SERVICE_EXTENDED->value, $locked, [
                    'relationship_id' => $locked->relationship_id,
                    'coach_id' => $lockedRelationship->coach_id,
                    'trainee_id' => $lockedRelationship->trainee_id,
                    'service' => $locked->service->value,
                    'previous_ends_at' => $previous?->toIso8601String(),
                    'ends_at' => $endsAt?->toIso8601String(),
                    'reason' => $reason,
                ]);

                return $locked->fresh();
            }, 3);
        } catch (QueryException $exception) {
            $this->rethrowUniqueViolation($exception, 'service');

            throw $exception;
        }
    }

    /**
     * Purchased service entitlement (D-5): called from an approved payment's activation-code redemption
     * (or a direct approval). Takes the lock chain trainee -> coach -> relationship -> entitlements, stacks the
     * period after the latest unrevoked entitlement of that service (or starts now), and inserts the row
     * with the payment and plan ties. Refuses with a 409 when the relationship is not live or the
     * stack target is open-ended. A platform payment (no relationship) can never reach this method.
     */
    public function createPurchasedService(User $actor, Payment $payment, EntitlementSource $source): ServiceEntitlement
    {
        if (! in_array($source, [EntitlementSource::PAYMENT_APPROVAL, EntitlementSource::ACTIVATION_CODE, EntitlementSource::GATEWAY_PAYMENT, EntitlementSource::ZERO_VALUE_VOUCHER], true)) {
            throw new InvalidArgumentException('Purchased entitlements use a purchase source (payment_approval, activation_code, gateway_payment, zero_value_voucher).');
        }

        try {
            RequestMemo::flushAfterWrite('coach-access:');

            return DB::transaction(function () use ($actor, $payment, $source): ServiceEntitlement {
                [$relationship, $startsAt, $endsAt] = $this->preparePurchase($payment);

                $this->assertNoOverlap($relationship->id, $payment->service, $startsAt, $endsAt, null);

                $entitlement = new ServiceEntitlement;
                $entitlement->forceFill([
                    'relationship_id' => $relationship->id,
                    'service' => $payment->service,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'source' => $source,
                    'payment_id' => $payment->id,
                    'plan_id' => $payment->plan_id,
                ])->save();

                $this->auditLogger->log($actor, AuditAction::RELATIONSHIP_SERVICE_GRANTED->value, $entitlement, [
                    'relationship_id' => $relationship->id,
                    'coach_id' => $relationship->coach_id,
                    'trainee_id' => $relationship->trainee_id,
                    'service' => $payment->service->value,
                    'source' => $source->value,
                    'payment_id' => $payment->id,
                    'plan_id' => $payment->plan_id,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $endsAt->toIso8601String(),
                ]);

                return $entitlement->fresh();
            }, 3);
        } catch (QueryException $exception) {
            // A concurrent open-ended/duplicate-payment unique violation: treat as a conflict, never leak SQL.
            $this->rethrowUniqueViolation($exception, 'service');

            throw $exception;
        }
    }

    /**
     * Service entitlement delivered by one item of an admin-issued activation code (redeemed by the trainee).
     * Same lock chain as a purchase (trainee -> coach -> relationship -> entitlements). The relationship must be
     * the redeemer's own, live, with an active coach; the period stacks after the latest unrevoked entitlement of
     * that service; an open-ended entitlement refuses (409). Source admin_grant: granted_by is the issuing admin.
     */
    public function createServiceFromCodeItem(User $trainee, ActivationCodeItem $item, ActivationCode $code): ServiceEntitlement
    {
        if ($item->kind !== ActivationItemKind::SERVICE || $item->relationship_id === null || $item->service === null) {
            throw new InvalidArgumentException('Only a service item can create an entitlement.');
        }

        try {
            RequestMemo::flushAfterWrite('coach-access:');

            return DB::transaction(function () use ($trainee, $item, $code): ServiceEntitlement {
                $locked = $this->lockChain(CoachTraineeRelationship::query()->findOrFail($item->relationship_id));
                [$relationship, $startsAt, $endsAt] = $this->prepareStack($locked, $trainee->id, $item->service, $item->duration_unit, $item->duration_value);

                $this->assertNoOverlap($relationship->id, $item->service, $startsAt, $endsAt, null);

                $entitlement = new ServiceEntitlement;
                $entitlement->forceFill([
                    'relationship_id' => $relationship->id,
                    'service' => $item->service,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'source' => EntitlementSource::ADMIN_GRANT,
                    'plan_id' => $item->plan_id,
                    'granted_by' => $code->issued_by,
                    'grant_reason' => 'Activation code #'.$code->id,
                ])->save();

                $this->auditLogger->log($trainee, AuditAction::RELATIONSHIP_SERVICE_GRANTED->value, $entitlement, [
                    'relationship_id' => $relationship->id,
                    'coach_id' => $relationship->coach_id,
                    'trainee_id' => $relationship->trainee_id,
                    'service' => $item->service->value,
                    'source' => EntitlementSource::ADMIN_GRANT->value,
                    'activation_code_id' => $code->id,
                    'activation_code_item_id' => $item->id,
                    'plan_id' => $item->plan_id,
                    'starts_at' => $startsAt->toIso8601String(),
                    'ends_at' => $endsAt->toIso8601String(),
                ]);

                return $entitlement->fresh();
            }, 3);
        } catch (QueryException $exception) {
            $this->rethrowUniqueViolation($exception, 'service');

            throw $exception;
        }
    }

    /**
     * Approval-time guard for a service payment: under the lock chain, the relationship must still be the
     * payer's, active and not ended, and the stack target must not be open-ended. Writes nothing.
     */
    public function assertServicePurchasable(Payment $payment): void
    {
        RequestMemo::flushAfterWrite('coach-access:');
        DB::transaction(function () use ($payment): void {
            $this->preparePurchase($payment);
        });
    }

    /** @return array{0: CoachTraineeRelationship, 1: CarbonImmutable, 2: CarbonImmutable} */
    private function preparePurchase(Payment $payment): array
    {
        if ($payment->relationship_id === null || $payment->service === null) {
            throw new InvalidArgumentException('Only a service payment can create an entitlement.');
        }

        $locked = $this->lockChain(CoachTraineeRelationship::query()->findOrFail($payment->relationship_id));

        return $this->prepareStack($locked, $payment->user_id, $payment->service, $payment->duration_unit, $payment->duration_value);
    }

    /**
     * Shared by purchases and activation-code items. Under the lock chain the relationship must be the buyer's,
     * active and not ended, the coach an active coach, and the stack target must not be open-ended.
     *
     * @return array{0: CoachTraineeRelationship, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    private function prepareStack(CoachTraineeRelationship $locked, int $traineeId, CoachService $service, string $durationUnit, int $durationValue): array
    {
        if ($locked->trainee_id !== $traineeId || ! $locked->isActive() || $locked->ended_at !== null) {
            throw new ConflictHttpException(__('The coach relationship for this purchase is no longer active.'));
        }

        // The coach row is locked by lockChain: the coach must still be an active account with the coach role.
        $coach = User::query()->find($locked->coach_id);

        if ($coach === null || ! $coach->is_active || ! $coach->isCoach()) {
            throw new ConflictHttpException(__('The coach for this purchase is no longer available.'));
        }

        $open = ServiceEntitlement::query()
            ->where('relationship_id', $locked->id)
            ->where('service', $service->value)
            ->whereNull('revoked_at')
            ->whereNull('ends_at')
            ->lockForUpdate()
            ->exists();

        if ($open) {
            throw new ConflictHttpException(__('An open-ended entitlement already exists for this service. End or revoke it before approving this purchase.'));
        }

        $now = CarbonImmutable::now();
        $latestEnd = ServiceEntitlement::query()
            ->where('relationship_id', $locked->id)
            ->where('service', $service->value)
            ->whereNull('revoked_at')
            ->max('ends_at');

        $startsAt = $latestEnd !== null && CarbonImmutable::parse($latestEnd, 'UTC')->greaterThan($now)
            ? CarbonImmutable::parse($latestEnd, 'UTC')
            : $now;

        $trainee = User::query()->findOrFail($traineeId);
        $endsAt = $this->durations->endsAt($startsAt, $durationUnit, $durationValue, $this->subscriptions->timezoneFor($trainee));

        return [$locked, $startsAt, $endsAt];
    }

    /** Lock order: trainee -> coach -> relationship (entitlement rows are locked by the caller). */
    private function lockChain(CoachTraineeRelationship $relationship): CoachTraineeRelationship
    {
        $this->lockTrainee($relationship->trainee_id);
        User::query()->whereKey($relationship->coach_id)->lockForUpdate()->first();

        return $this->lockRelationship($relationship);
    }

    private function insertEntitlement(
        User $admin,
        CoachTraineeRelationship $relationship,
        CoachService $service,
        CarbonInterface $startsAt,
        ?CarbonInterface $endsAt,
        ?string $reason,
        EntitlementSource $source,
    ): ServiceEntitlement {
        $reason = $this->requireReason((string) $reason);

        if ($endsAt !== null && $endsAt <= $startsAt) {
            throw ValidationException::withMessages(['ends_at' => __('The end must be after the start.')]);
        }

        $this->assertNoOverlap($relationship->id, $service, $startsAt, $endsAt, null);

        $entitlement = new ServiceEntitlement;
        $entitlement->forceFill([
            'relationship_id' => $relationship->id,
            'service' => $service,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'source' => $source,
            'granted_by' => $admin->id,
            'grant_reason' => $reason,
        ])->save();

        $this->auditLogger->log($admin, AuditAction::RELATIONSHIP_SERVICE_GRANTED->value, $entitlement, [
            'relationship_id' => $relationship->id,
            'coach_id' => $relationship->coach_id,
            'trainee_id' => $relationship->trainee_id,
            'service' => $service->value,
            'source' => $source->value,
            'starts_at' => $startsAt->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'reason' => $reason,
        ]);

        return $entitlement->fresh();
    }

    /** Two non-revoked periods of the same relationship and service may never overlap. */
    private function assertNoOverlap(int $relationshipId, CoachService $service, CarbonInterface $startsAt, ?CarbonInterface $endsAt, ?int $ignoreId): void
    {
        $overlap = ServiceEntitlement::query()
            ->where('relationship_id', $relationshipId)
            ->where('service', $service->value)
            ->whereNull('revoked_at')
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->when($endsAt !== null, fn ($q) => $q->where('starts_at', '<', $endsAt))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', $startsAt))
            ->lockForUpdate()
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['service' => __('An entitlement for this service already covers part of that period.')]);
        }
    }

    private function requireReason(string $reason): string
    {
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages(['reason' => __('A reason (1 to 1000 characters) is required.')]);
        }

        return $reason;
    }

    private function lockTrainee(int $traineeId): User
    {
        // Lock ordering is trainee -> relationship so lifecycle races serialize.
        return User::query()
            ->whereKey($traineeId)
            ->lockForUpdate()
            ->first() ?? throw ValidationException::withMessages([
                'trainee_id' => __('The selected trainee is not available.'),
            ]);
    }

    private function lockRelationship(CoachTraineeRelationship $relationship): CoachTraineeRelationship
    {
        return CoachTraineeRelationship::query()
            ->whereKey($relationship->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    /** Only the same coach+trainee pair is blocked; other coaches never conflict. */
    private function activeExists(int $coachId, int $traineeId): bool
    {
        return CoachTraineeRelationship::query()
            ->where('coach_id', $coachId)
            ->where('trainee_id', $traineeId)
            ->where('status', RelationshipStatus::ACTIVE)
            ->whereNull('ended_at')
            ->exists();
    }

    /** Supersede a legacy pending request of exactly this pair; other coaches' requests are untouched. */
    private function cancelLegacyPending(User $admin, int $coachId, int $traineeId): void
    {
        $pending = CoachTraineeRelationship::query()
            ->where('coach_id', $coachId)
            ->where('trainee_id', $traineeId)
            ->where('status', RelationshipStatus::PENDING)
            ->lockForUpdate()
            ->get();

        foreach ($pending as $row) {
            $row->update([
                'status' => RelationshipStatus::CANCELLED,
                'responded_at' => null,
                'ended_at' => now(),
            ]);

            $this->auditLogger->log($admin, AuditAction::COACH_RELATIONSHIP_CANCELLED->value, $row, [
                'coach_id' => $row->coach_id,
                'trainee_id' => $row->trainee_id,
                'relationship_type' => $row->relationship_type?->value,
                'status' => RelationshipStatus::CANCELLED->value,
                'reason' => 'superseded_by_admin_assignment',
            ]);
        }
    }

    private function rethrowUniqueViolation(QueryException $exception, string $field = 'trainee_id'): void
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'unique') || str_contains($message, 'duplicate key')) {
            throw ValidationException::withMessages([
                $field => __('A conflicting assignment already exists.'),
            ]);
        }
    }
}
