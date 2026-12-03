<?php

namespace App\Services\Subscriptions;

use App\Enums\Enums\ActivationItemKind;
use App\Enums\Enums\AuditAction;
use App\Enums\Enums\SubscriptionAccountResolution;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionSource;
use App\Enums\Enums\SubscriptionStatus;
use App\Models\ActivationCode;
use App\Models\ActivationCodeBatch;
use App\Models\ActivationCodeItem;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\RequestMemo;
use App\Support\Subscriptions\DurationCalculator;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Subscription lifecycle (see docs/architecture/SUBSCRIPTIONS.md).
 *
 * Access is always computed from starts_at/ends_at, never from the status label alone, so a missed
 * hourly sync cannot extend or remove access. Writes that change a user's subscriptions run inside
 * a transaction holding a row lock on that user, which serialises grants, cancellations and syncs.
 */
class SubscriptionService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly DurationCalculator $durations,
        private readonly SubscriptionAccountTypeResolver $resolver,
    ) {}

    public function enforced(): bool
    {
        return (bool) config('subscriptions.enforce', true);
    }

    public function resolution(User $user): SubscriptionAccountResolution
    {
        return $this->resolver->resolve($user);
    }

    /**
     * Unambiguous account type implied by a user's roles (see SubscriptionAccountTypeResolver);
     * null for super admins, multi-role (ambiguous) and role-less users. Never picks one of two roles.
     */
    public function accountTypeFor(User $user): ?SubscriptionAccountType
    {
        return $this->resolver->accountTypeFor($user);
    }

    /**
     * The non-canceled subscription covering the instant: starts_at <= at < ends_at.
     */
    public function currentAccess(User $user, ?SubscriptionAccountType $accountType = null, ?CarbonInterface $at = null): ?Subscription
    {
        $compute = function () use ($user, $accountType, $at): ?Subscription {
            $at ??= CarbonImmutable::now();

            return $this->coveringQuery($user->id, $at)
                ->when($accountType !== null, fn (Builder $q) => $q->where('account_type', $accountType->value))
                ->orderByDesc('ends_at')
                ->first();
        };

        // Q-H1: memoised per request for the "now" case; flushed by every writer in this class.
        return $at === null
            ? RequestMemo::remember('sub:current:'.$user->id.':'.($accountType?->value ?? 'any'), $compute)
            : $compute();
    }

    /** Whether a protected action is allowed. Always true when enforcement is disabled by config. */
    public function hasAccess(User $user, SubscriptionAccountType $accountType): bool
    {
        if (! $this->enforced()) {
            return true;
        }

        return RequestMemo::remember('sub:has:'.$user->id.':'.$accountType->value, fn (): bool => $this->computeHasAccess($user, $accountType));
    }

    private function computeHasAccess(User $user, SubscriptionAccountType $accountType): bool
    {
        // Fail closed: only an unambiguous role matching the requested type can hold access.
        return match ($this->resolver->resolve($user)) {
            SubscriptionAccountResolution::SUPER_ADMIN => true,
            SubscriptionAccountResolution::COACH, SubscriptionAccountResolution::TRAINEE => $this->resolver->accountTypeFor($user) === $accountType
                && $this->currentAccess($user, $accountType) !== null,
            default => false,
        };
    }

    private function coveringQuery(int $userId, CarbonInterface $at): Builder
    {
        return Subscription::query()
            ->where('user_id', $userId)
            ->where('status', '!=', SubscriptionStatus::CANCELED->value)
            ->where('starts_at', '<=', $at)
            ->where('ends_at', '>', $at);
    }

    /**
     * Single reusable visibility rule for assignment-derived data (assignments, schedule entries,
     * program/day detail, exercises reachable through assignments). A trainee with current access
     * sees everything; a lapsed trainee only sees what is in restrictToHistoricalAccess().
     */
    public function applyTraineeVisibility(Builder|Relation $assignments, User $trainee): Builder|Relation
    {
        if ($this->hasAccess($trainee, SubscriptionAccountType::TRAINEE)) {
            return $assignments;
        }

        return $this->restrictToHistoricalAccess($assignments);
    }

    /**
     * Assignments a trainee without current access may still see: their own programs, coach
     * assignments created while a trainee subscription covered that instant (a canceled subscription
     * covers up to canceled_at), and any assignment they already logged sessions against.
     */
    public function restrictToHistoricalAccess(Builder|Relation $assignments): Builder|Relation
    {
        return $assignments->where(function (Builder $q): void {
            $q->whereExists(function ($program): void {
                $program->selectRaw('1')
                    ->from('workout_programs')
                    ->whereColumn('workout_programs.id', 'workout_assignments.workout_program_id')
                    ->where('workout_programs.owner_type', 'trainee');
            })->orWhereExists(function ($sub): void {
                $sub->selectRaw('1')
                    ->from('subscriptions')
                    ->whereColumn('subscriptions.user_id', 'workout_assignments.trainee_id')
                    ->where('subscriptions.account_type', SubscriptionAccountType::TRAINEE->value)
                    ->whereColumn('subscriptions.starts_at', '<=', 'workout_assignments.created_at')
                    ->whereColumn('subscriptions.ends_at', '>', 'workout_assignments.created_at')
                    ->where(function ($canceled): void {
                        $canceled->whereNull('subscriptions.canceled_at')
                            ->orWhereColumn('subscriptions.canceled_at', '>', 'workout_assignments.created_at');
                    });
            })->orWhereExists(function ($session): void {
                $session->selectRaw('1')
                    ->from('workout_sessions')
                    ->whereColumn('workout_sessions.workout_assignment_id', 'workout_assignments.id');
            });
        });
    }

    /**
     * Super-admin grant. Stacks after the user's latest active/scheduled subscription (I-5).
     */
    public function grant(User $actor, User $target, SubscriptionPlan $plan, string $reason): Subscription
    {
        RequestMemo::flushAfterWrite('sub:');
        if ($this->resolver->isAmbiguous($target)) {
            throw ValidationException::withMessages([
                'user' => __('Multi-role accounts cannot hold subscriptions.'),
            ]);
        }

        $accountType = $this->accountTypeFor($target);

        if ($accountType === null || $accountType !== $plan->account_type) {
            throw ValidationException::withMessages([
                'plan_id' => __('This plan is not available for the selected user\'s account type.'),
            ]);
        }

        return DB::transaction(function () use ($actor, $target, $plan, $reason): Subscription {
            $this->lockUser($target->id);

            // E2E 2026-12-03: a deleted (de-identified) account was still offered a grant. Checked under the lock.
            if (User::query()->whereKey($target->id)->value('account_deleted_at') !== null) {
                throw ValidationException::withMessages(['user' => __('A deleted account cannot receive a subscription.')]);
            }

            // Re-read the plan under the transaction: it may have been deactivated or edited.
            $freshPlan = SubscriptionPlan::query()->findOrFail($plan->id);

            // A coaching service plan can never become a platform subscription (D-5).
            if ($freshPlan->isServicePlan()) {
                throw ValidationException::withMessages(['plan_id' => __('A coaching service plan cannot be granted as a platform subscription.')]);
            }

            if (! $freshPlan->is_active) {
                throw ValidationException::withMessages(['plan_id' => __('This plan is not active.')]);
            }

            $this->syncUser($target->id);

            $now = CarbonImmutable::now();
            $startsAt = $this->stackedStart($target->id, $now);

            $endsAt = $this->durations->endsAt(
                $startsAt,
                $freshPlan->duration_unit,
                $freshPlan->duration_value,
                $this->timezoneFor($target),
            );

            $subscription = new Subscription;
            $subscription->user_id = $target->id;
            $subscription->account_type = $freshPlan->account_type;
            $subscription->plan_id = $freshPlan->id;
            $subscription->plan_name = $freshPlan->name;
            $subscription->plan_account_type = $freshPlan->account_type;
            $subscription->duration_unit = $freshPlan->duration_unit;
            $subscription->duration_value = $freshPlan->duration_value;
            $subscription->price_minor = $freshPlan->price_minor;
            $subscription->currency = $freshPlan->currency;
            $this->snapshotFeatures($subscription, $freshPlan);
            $subscription->status = $startsAt->lessThanOrEqualTo($now) ? SubscriptionStatus::ACTIVE : SubscriptionStatus::SCHEDULED;
            $subscription->starts_at = $startsAt;
            $subscription->ends_at = $endsAt;
            $subscription->source = SubscriptionSource::ADMIN_GRANT;
            $subscription->granted_by = $actor->id;
            $subscription->grant_reason = $reason;
            $subscription->save();

            $this->auditLogger->log($actor, AuditAction::SUBSCRIPTION_GRANTED->value, $subscription, [
                'subscription_id' => $subscription->id,
                'target_user_id' => $target->id,
                'plan_id' => $freshPlan->id,
                'account_type' => $subscription->account_type->value,
                'source' => $subscription->source->value,
                'status' => $subscription->status->value,
                'starts_at' => $startsAt->utc()->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'grant_reason' => $reason,
            ]);

            return $subscription;
        });
    }

    /**
     * Subscription created from a verified purchase: an approved payment (coach, source
     * payment_approval) or a redeemed activation code (trainee, source activation_code). It uses the
     * payment's plan snapshot, so later plan edits or deactivation never change what was paid for.
     * Stacks like a grant (I-5). Call inside a transaction; the user row is locked here.
     */
    public function createFromPayment(Payment $payment, SubscriptionSource $source): Subscription
    {
        RequestMemo::flushAfterWrite('sub:');
        if ($source === SubscriptionSource::ADMIN_GRANT) {
            throw new InvalidArgumentException('Use grant() for admin grants.');
        }

        if ($payment->relationship_id !== null || $payment->service !== null) {
            throw new InvalidArgumentException('A coaching service payment never creates a platform subscription.');
        }

        return DB::transaction(function () use ($payment, $source): Subscription {
            $this->lockUser($payment->user_id);
            $this->syncUser($payment->user_id);

            $target = User::query()->findOrFail($payment->user_id);

            // Defence in depth: the purchased account type must match the payer's unambiguous role.
            if ($this->accountTypeFor($target) !== $payment->account_type) {
                throw ValidationException::withMessages([
                    'user' => __('The account type of this purchase does not match the account role.'),
                ]);
            }

            $now = CarbonImmutable::now();
            $startsAt = $this->stackedStart($target->id, $now);
            $endsAt = $this->durations->endsAt(
                $startsAt,
                $payment->duration_unit,
                $payment->duration_value,
                $this->timezoneFor($target),
            );

            $subscription = new Subscription;
            $subscription->user_id = $target->id;
            $subscription->account_type = $payment->account_type;
            $subscription->plan_id = $payment->plan_id;
            $subscription->plan_name = $payment->plan_name;
            $subscription->plan_account_type = $payment->account_type;
            $subscription->duration_unit = $payment->duration_unit;
            $subscription->duration_value = $payment->duration_value;
            $subscription->price_minor = $payment->price_minor;
            $subscription->currency = $payment->currency;
            $this->snapshotFeatures($subscription, SubscriptionPlan::query()->find($payment->plan_id));
            $subscription->status = $startsAt->lessThanOrEqualTo($now) ? SubscriptionStatus::ACTIVE : SubscriptionStatus::SCHEDULED;
            $subscription->starts_at = $startsAt;
            $subscription->ends_at = $endsAt;
            $subscription->source = $source;
            $subscription->payment_id = $payment->id;
            $subscription->save();

            $this->auditLogger->log(null, AuditAction::SUBSCRIPTION_GRANTED->value, $subscription, [
                'subscription_id' => $subscription->id,
                'target_user_id' => $target->id,
                'plan_id' => $payment->plan_id,
                'payment_id' => $payment->id,
                'account_type' => $subscription->account_type->value,
                'source' => $source->value,
                'status' => $subscription->status->value,
                'starts_at' => $startsAt->utc()->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
            ]);

            return $subscription;
        });
    }

    /**
     * Platform subscription delivered by one item of an admin-issued activation code. Uses the item's issue-time
     * snapshot (plan name, duration, effective price), source admin_grant (granted_by = the issuing admin, reason
     * names the code), stacks like a grant (I-5). Call inside the redemption transaction; the user row is locked.
     */
    public function createFromCodeItem(ActivationCodeItem $item, ActivationCode $code, User $user): Subscription
    {
        RequestMemo::flushAfterWrite('sub:');

        if ($item->kind !== ActivationItemKind::PLATFORM) {
            throw new InvalidArgumentException('Only a platform item creates a platform subscription.');
        }

        return DB::transaction(function () use ($item, $code, $user): Subscription {
            $this->lockUser($user->id);
            $this->syncUser($user->id);

            $target = User::query()->findOrFail($user->id);

            if ($this->accountTypeFor($target) !== SubscriptionAccountType::TRAINEE) {
                throw ValidationException::withMessages(['user' => __('The account type of this purchase does not match the account role.')]);
            }

            $now = CarbonImmutable::now();
            $startsAt = $this->stackedStart($target->id, $now);
            $endsAt = $this->durations->endsAt($startsAt, $item->duration_unit, $item->duration_value, $this->timezoneFor($target));

            $subscription = new Subscription;
            $subscription->user_id = $target->id;
            $subscription->account_type = SubscriptionAccountType::TRAINEE;
            $subscription->plan_id = $item->plan_id;
            $subscription->plan_name = $item->plan_name;
            $subscription->plan_account_type = SubscriptionAccountType::TRAINEE;
            $subscription->duration_unit = $item->duration_unit;
            $subscription->duration_value = $item->duration_value;
            $subscription->price_minor = $item->price_minor;
            $subscription->currency = $item->currency;
            $this->snapshotFeatures($subscription, SubscriptionPlan::query()->find($item->plan_id));
            $subscription->status = $startsAt->lessThanOrEqualTo($now) ? SubscriptionStatus::ACTIVE : SubscriptionStatus::SCHEDULED;
            $subscription->starts_at = $startsAt;
            $subscription->ends_at = $endsAt;
            $subscription->source = SubscriptionSource::ADMIN_GRANT;
            $subscription->granted_by = $code->issued_by;
            $subscription->grant_reason = 'Activation code #'.$code->id;
            $subscription->save();

            $this->auditLogger->log(null, AuditAction::SUBSCRIPTION_GRANTED->value, $subscription, [
                'subscription_id' => $subscription->id,
                'target_user_id' => $target->id,
                'plan_id' => $item->plan_id,
                'activation_code_id' => $code->id,
                'activation_code_item_id' => $item->id,
                'account_type' => $subscription->account_type->value,
                'source' => $subscription->source->value,
                'status' => $subscription->status->value,
                'starts_at' => $startsAt->utc()->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
            ]);

            return $subscription;
        });
    }

    /**
     * Platform subscription delivered by a redeemed plan code (docs/architecture/PLAN_CODES.md decision 6). The
     * snapshot (name, duration, price, features) is read from the code's own plan under the redemption transaction;
     * nothing comes from the client. Starts at redemption, or stacks after the user's latest active/scheduled
     * subscription (I-5). Source admin_grant (granted_by = the generating admin, reason names the code), like the
     * items of an admin-issued code. Call inside the redemption transaction; the user row is locked here.
     */
    public function createFromPlanCode(ActivationCode $code, User $user): Subscription
    {
        RequestMemo::flushAfterWrite('sub:');

        return DB::transaction(function () use ($code, $user): Subscription {
            $this->lockUser($user->id);
            $this->syncUser($user->id);

            $target = User::query()->findOrFail($user->id);
            $plan = SubscriptionPlan::query()->findOrFail($code->plan_id);
            $batch = ActivationCodeBatch::query()->findOrFail($code->batch_id);

            if (! $plan->isPlatformTraineePlan() || $this->accountTypeFor($target) !== SubscriptionAccountType::TRAINEE) {
                throw ValidationException::withMessages(['plan_id' => __('This code cannot be applied to this account.')]);
            }

            $now = CarbonImmutable::now();
            $startsAt = $this->stackedStart($target->id, $now);
            // Duration, price and features come from the BATCH snapshot (taken when the codes were generated).
            $endsAt = $this->durations->endsAt($startsAt, (string) $batch->duration_unit, (int) $batch->duration_value, $this->timezoneFor($target));

            $subscription = new Subscription;
            $subscription->user_id = $target->id;
            $subscription->account_type = SubscriptionAccountType::TRAINEE;
            $subscription->plan_id = $plan->id;
            $subscription->plan_name = $plan->name;
            $subscription->plan_account_type = SubscriptionAccountType::TRAINEE;
            $subscription->duration_unit = $batch->duration_unit;
            $subscription->duration_value = $batch->duration_value;
            $subscription->price_minor = $batch->price_minor;
            $subscription->currency = $batch->currency;
            $subscription->features_workout = (bool) $batch->includes_workout;
            $subscription->features_nutrition = (bool) $batch->includes_nutrition;
            $subscription->status = $startsAt->lessThanOrEqualTo($now) ? SubscriptionStatus::ACTIVE : SubscriptionStatus::SCHEDULED;
            $subscription->starts_at = $startsAt;
            $subscription->ends_at = $endsAt;
            $subscription->source = SubscriptionSource::ADMIN_GRANT;
            $subscription->granted_by = $code->issued_by;
            $subscription->grant_reason = 'Plan activation code #'.$code->id;
            $subscription->save();

            $this->auditLogger->log(null, AuditAction::SUBSCRIPTION_GRANTED->value, $subscription, [
                'subscription_id' => $subscription->id,
                'target_user_id' => $target->id,
                'plan_id' => $plan->id,
                'activation_code_id' => $code->id,
                'account_type' => $subscription->account_type->value,
                'source' => $subscription->source->value,
                'status' => $subscription->status->value,
                'starts_at' => $startsAt->utc()->toIso8601String(),
                'ends_at' => $endsAt->toIso8601String(),
                'features_workout' => $subscription->features_workout,
                'features_nutrition' => $subscription->features_nutrition,
            ]);

            return $subscription;
        });
    }

    /** Copy the plan's feature flags onto a new subscription (a plan edited later never changes it). */
    private function snapshotFeatures(Subscription $subscription, ?SubscriptionPlan $plan): void
    {
        $subscription->features_workout = $plan?->includes_workout ?? true;
        $subscription->features_nutrition = $plan?->includes_nutrition ?? true;
    }

    /**
     * Whether a feature (`workout` | `nutrition`) is included in a subscription that covers now. Pure read of the
     * snapshot on the covering row(s); always true when enforcement is disabled. Fail closed without access.
     */
    public function hasFeature(User $user, string $feature, SubscriptionAccountType $accountType = SubscriptionAccountType::TRAINEE): bool
    {
        if (! $this->enforced()) {
            return true;
        }

        if (! in_array($feature, ['workout', 'nutrition'], true)) {
            return false;
        }

        return RequestMemo::remember('sub:feature:'.$user->id.':'.$accountType->value.':'.$feature, fn (): bool => $this->coveringQuery($user->id, CarbonImmutable::now())
            ->where('account_type', $accountType->value)
            ->where('features_'.$feature, true)
            ->exists());
    }

    /**
     * Features shown to the client: the SAME union rule as enforcement (a feature is on when any non-canceled
     * subscription covering now includes it), so what /subscription displays is exactly what the middleware allows.
     *
     * @return array{workout: bool, nutrition: bool}
     */
    public function featuresFor(User $user, SubscriptionAccountType $accountType = SubscriptionAccountType::TRAINEE): array
    {
        return [
            'workout' => $this->hasFeature($user, 'workout', $accountType),
            'nutrition' => $this->hasFeature($user, 'nutrition', $accountType),
        ];
    }

    /** Start of a new subscription: after the latest active/scheduled one (no overlap), else now. */
    private function stackedStart(int $userId, CarbonImmutable $now): CarbonImmutable
    {
        $latestEnd = Subscription::query()
            ->where('user_id', $userId)
            ->whereIn('status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::SCHEDULED->value])
            ->max('ends_at');

        return $latestEnd !== null && CarbonImmutable::parse($latestEnd, 'UTC')->greaterThan($now)
            ? CarbonImmutable::parse($latestEnd, 'UTC')
            : $now;
    }

    /**
     * Cancel a scheduled or active subscription. Later stacked subscriptions keep their own dates
     * (no re-stacking), so cancelling the active one leaves a gap until the next one starts.
     */
    public function cancel(User $actor, Subscription $subscription, string $reason): Subscription
    {
        RequestMemo::flushAfterWrite('sub:');

        return DB::transaction(function () use ($actor, $subscription, $reason): Subscription {
            $this->lockUser($subscription->user_id);
            $this->syncUser($subscription->user_id);

            $locked = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if (! in_array($locked->status, [SubscriptionStatus::ACTIVE, SubscriptionStatus::SCHEDULED], true)) {
                throw ValidationException::withMessages(['subscription' => __('Only active or scheduled subscriptions can be canceled.')]);
            }

            $previous = $locked->status;
            $locked->status = SubscriptionStatus::CANCELED;
            $locked->canceled_at = CarbonImmutable::now();
            $locked->canceled_by = $actor->id;
            $locked->cancel_reason = $reason;
            $locked->save();

            $this->auditLogger->log($actor, AuditAction::SUBSCRIPTION_CANCELED->value, $locked, [
                'subscription_id' => $locked->id,
                'target_user_id' => $locked->user_id,
                'previous_status' => $previous->value,
                'starts_at' => $locked->starts_at->utc()->toIso8601String(),
                'ends_at' => $locked->ends_at->utc()->toIso8601String(),
                'cancel_reason' => $reason,
            ]);

            return $locked;
        });
    }

    /**
     * Idempotent status maintenance for one user: expire active subscriptions that have ended, then
     * activate scheduled ones whose start has passed (and that have not themselves already ended).
     * Returns the number of rows changed.
     */
    public function syncUser(int $userId, ?CarbonInterface $at = null): int
    {
        RequestMemo::flushAfterWrite('sub:');
        $at ??= CarbonImmutable::now();
        $changed = 0;

        DB::transaction(function () use ($userId, $at, &$changed): void {
            $this->lockUser($userId);

            $ended = Subscription::query()
                ->where('user_id', $userId)
                ->whereIn('status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::SCHEDULED->value])
                ->where('ends_at', '<=', $at)
                ->orderBy('starts_at')
                ->get();

            foreach ($ended as $subscription) {
                $wasActive = $subscription->status === SubscriptionStatus::ACTIVE;
                $subscription->status = SubscriptionStatus::EXPIRED;
                $subscription->save();
                $changed++;

                // A scheduled row that expired without ever being active is still audited as expired.
                $this->auditLogger->log(null, AuditAction::SUBSCRIPTION_EXPIRED->value, $subscription, [
                    'subscription_id' => $subscription->id,
                    'target_user_id' => $userId,
                    'was_active' => $wasActive,
                ]);
            }

            $due = Subscription::query()
                ->where('user_id', $userId)
                ->where('status', SubscriptionStatus::SCHEDULED->value)
                ->where('starts_at', '<=', $at)
                ->where('ends_at', '>', $at)
                ->orderBy('starts_at')
                ->get();

            foreach ($due as $subscription) {
                $subscription->status = SubscriptionStatus::ACTIVE;
                $subscription->save();
                $changed++;

                $this->auditLogger->log(null, AuditAction::SUBSCRIPTION_ACTIVATED->value, $subscription, [
                    'subscription_id' => $subscription->id,
                    'target_user_id' => $userId,
                ]);
            }
        });

        return $changed;
    }

    /**
     * Sync every user with a due transition, in chunks of user ids. Returns rows changed.
     */
    public function syncAll(?CarbonInterface $at = null, int $chunk = 200): int
    {
        $at ??= CarbonImmutable::now();
        $total = 0;
        $lastUserId = 0;

        while (true) {
            $userIds = DB::table('subscriptions')
                ->where('user_id', '>', $lastUserId)
                ->where(function ($q) use ($at): void {
                    $q->where(fn ($a) => $a->where('status', SubscriptionStatus::ACTIVE->value)->where('ends_at', '<=', $at))
                        ->orWhere(fn ($s) => $s->where('status', SubscriptionStatus::SCHEDULED->value)->where('starts_at', '<=', $at));
                })
                ->distinct()
                ->orderBy('user_id')
                ->limit($chunk)
                ->pluck('user_id');

            if ($userIds->isEmpty()) {
                break;
            }

            foreach ($userIds as $userId) {
                $total += $this->syncUser((int) $userId, $at);
                $lastUserId = (int) $userId;
            }
        }

        return $total;
    }

    /** Trainees use their profile timezone; everyone else uses users.timezone; then the default. */
    public function timezoneFor(User $user): string
    {
        $timezone = $user->isTrainee()
            ? DB::table('trainee_profiles')->where('user_id', $user->id)->value('timezone')
            : $user->timezone;

        return $this->durations->validTimezone($timezone ?: $user->timezone);
    }

    private function lockUser(int $userId): void
    {
        User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();
    }
}
