<?php

namespace App\Services\Payments;

use App\Enums\Enums\ActivationCodeSource;
use App\Enums\Enums\ActivationCodeState;
use App\Enums\Enums\ActivationItemKind;
use App\Enums\Enums\ActivationRequestStatus;
use App\Enums\Enums\AuditAction;
use App\Enums\Enums\EntitlementSource;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionSource;
use App\Exceptions\ApiException;
use App\Models\ActivationCode;
use App\Models\ActivationCodeItem;
use App\Models\ActivationRequest;
use App\Models\CoachTraineeRelationship;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Activation\ActivationService;
use App\Services\Audit\AuditLogger;
use App\Services\Relationships\RelationshipService;
use App\Services\Subscriptions\PlanPriceResolver;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Payments\ActivationCodeFormat;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Activation codes (PRODUCT_DECISIONS_R1 #13, I-1). A code is issued only when a trainee payment is
 * approved and is tied to that trainee, plan and payment. It does not pay for anything and cannot be
 * combined with a discount: the discount was already applied to the payment the code stems from.
 *
 * Only an HMAC-SHA256 of the canonical code and a 4-character prefix are stored. The plaintext is
 * returned once to the issuing admin and never persisted or logged.
 */
class ActivationCodeService
{
    public const INVALID_MESSAGE = 'The activation code is invalid or expired.';

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SubscriptionService $subscriptions,
        private readonly RelationshipService $relationships,
        private readonly ActivationService $activation,
        private readonly PlanPriceResolver $prices,
    ) {}

    /**
     * Issue a code for an approved trainee payment. Call inside a transaction.
     *
     * @return array{0: ActivationCode, 1: string} the stored row and the one-time plaintext
     */
    public function issue(User $admin, Payment $payment): array
    {
        $plain = ActivationCodeFormat::generate();

        $code = new ActivationCode;
        $code->payment_id = $payment->id;
        $code->user_id = $payment->user_id;
        $code->plan_id = $payment->plan_id;
        $code->code_hash = ActivationCodeFormat::hash($plain);
        $code->prefix = ActivationCodeFormat::prefix($plain);
        $code->issued_by = $admin->id;
        $code->expires_at = CarbonImmutable::now()->addDays((int) config('activation_codes.expiry_days', 30));
        $code->save();

        $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODE_ISSUED->value, $code, [
            'activation_code_id' => $code->id,
            'payment_id' => $payment->id,
            'target_user_id' => $payment->user_id,
            'plan_id' => $payment->plan_id,
            'expires_at' => $code->expires_at->toIso8601String(),
        ]);

        return [$code, $plain];
    }

    /**
     * Admin-issued, user-bound, single-use code with one or more items (owner decision H). The plaintext is returned
     * once. Prices are never taken from the client: service items snapshot the effective (coach-specific) price.
     * The code is bound to `$target`, expires in 1..90 days, and optionally closes the user's pending request.
     *
     * @param  array{items: list<array{type: string, plan_id: int, relationship_id?: int|null}>, expires_in_days: int, note: string, activation_request_id?: int|null}  $data
     * @return array{0: ActivationCode, 1: string}
     */
    public function issueForAdmin(User $admin, User $target, array $data): array
    {
        if (! $admin->isSuperAdmin()) {
            abort(403);
        }

        $min = (int) config('activation.admin_code_min_days', 1);
        $max = (int) config('activation.admin_code_max_days', 90);
        $days = (int) $data['expires_in_days'];

        if ($days < $min || $days > $max) {
            throw ValidationException::withMessages(['expires_in_days' => __('Expiry must be between :min and :max days.', ['min' => $min, 'max' => $max])]);
        }

        $items = array_values($data['items']);

        if ($items === [] || count($items) > 10) {
            throw ValidationException::withMessages(['items' => __('Between 1 and 10 items are required.')]);
        }

        return DB::transaction(function () use ($admin, $target, $data, $items, $days): array {
            $locked = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_active || $this->subscriptions->accountTypeFor($locked) !== SubscriptionAccountType::TRAINEE) {
                throw ValidationException::withMessages(['user_id' => __('The selected user is not an active trainee.')]);
            }

            $request = null;
            if (! empty($data['activation_request_id'])) {
                $request = ActivationRequest::query()->whereKey((int) $data['activation_request_id'])->lockForUpdate()->first();

                if ($request === null || $request->user_id !== $locked->id || $request->status !== ActivationRequestStatus::PENDING) {
                    throw ValidationException::withMessages(['activation_request_id' => __('The activation request is not available.')]);
                }

                if (ActivationCode::query()->where('activation_request_id', $request->id)->whereNull('revoked_at')->exists()) {
                    throw ValidationException::withMessages(['activation_request_id' => __('A code was already issued for this request.')]);
                }
            }

            $rows = $this->buildItems($locked, $items);

            $plain = ActivationCodeFormat::generate();
            $code = new ActivationCode;
            $code->source = ActivationCodeSource::ADMIN_ISSUE;
            $code->user_id = $locked->id;
            $code->code_hash = ActivationCodeFormat::hash($plain);
            $code->prefix = ActivationCodeFormat::prefix($plain);
            $code->issued_by = $admin->id;
            $code->note = (string) $data['note'];
            $code->activation_request_id = $request?->id;
            $code->expires_at = CarbonImmutable::now()->addDays($days);
            $code->save();

            foreach ($rows as $row) {
                $item = new ActivationCodeItem;
                $item->forceFill($row + ['activation_code_id' => $code->id])->save();
            }

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODE_ISSUED->value, $code, [
                'activation_code_id' => $code->id,
                'source' => ActivationCodeSource::ADMIN_ISSUE->value,
                'target_user_id' => $locked->id,
                'activation_request_id' => $request?->id,
                'items' => array_map(fn (array $row) => ['kind' => $row['kind'], 'plan_id' => $row['plan_id'], 'relationship_id' => $row['relationship_id'], 'price_minor' => $row['price_minor']], $rows),
                'expires_at' => $code->expires_at->toIso8601String(),
            ]);

            return [$code->load('items'), $plain];
        }, attempts: 3);
    }

    /**
     * Validate every requested item against the live data and snapshot plan and effective price.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function buildItems(User $trainee, array $items): array
    {
        $rows = [];
        $seen = [];
        $platform = false;

        foreach ($items as $index => $input) {
            $plan = SubscriptionPlan::query()->find($input['plan_id'] ?? null);
            $type = (string) ($input['type'] ?? '');

            if ($plan === null || ! $plan->is_active || $plan->account_type !== SubscriptionAccountType::TRAINEE) {
                throw ValidationException::withMessages(["items.{$index}.plan_id" => __('This plan is not available.')]);
            }

            if ($type === ActivationItemKind::PLATFORM->value) {
                if ($plan->isServicePlan() || $platform) {
                    throw ValidationException::withMessages(["items.{$index}.plan_id" => $platform ? __('Only one platform item is allowed.') : __('A platform item needs a platform plan.')]);
                }

                $platform = true;
                $rows[] = $this->itemRow(ActivationItemKind::PLATFORM, $plan, null, $plan->price_minor);

                continue;
            }

            if ($type !== ActivationItemKind::SERVICE->value || ! $plan->isServicePlan()) {
                throw ValidationException::withMessages(["items.{$index}.type" => __('A service item needs a coaching service plan.')]);
            }

            $relationship = CoachTraineeRelationship::query()
                ->whereKey((int) ($input['relationship_id'] ?? 0))
                ->where('trainee_id', $trainee->id)
                ->active()
                ->whereHas('coach', fn (Builder $q) => $q->where('is_active', true))
                ->first();

            if ($relationship === null) {
                throw ValidationException::withMessages(["items.{$index}.relationship_id" => __('The selected coach relationship is not available.')]);
            }

            $key = $relationship->id.':'.$plan->service->value;
            if (isset($seen[$key])) {
                throw ValidationException::withMessages(["items.{$index}.plan_id" => __('This service is already part of the code.')]);
            }
            $seen[$key] = true;

            $resolved = $this->prices->resolve($plan, $relationship->coach_id);

            if (! $resolved['is_available']) {
                throw ValidationException::withMessages(["items.{$index}.plan_id" => __('This plan is not available for the selected coach.')]);
            }

            if (ServiceEntitlement::query()->where('relationship_id', $relationship->id)->where('service', $plan->service->value)->whereNull('revoked_at')->whereNull('ends_at')->exists()) {
                throw ValidationException::withMessages(["items.{$index}.plan_id" => __('An open-ended entitlement already exists for this service.')]);
            }

            $rows[] = $this->itemRow(ActivationItemKind::SERVICE, $plan, $relationship->id, $resolved['price_minor']);
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    private function itemRow(ActivationItemKind $kind, SubscriptionPlan $plan, ?int $relationshipId, int $priceMinor): array
    {
        return [
            'kind' => $kind->value,
            'plan_id' => $plan->id,
            'relationship_id' => $relationshipId,
            'service' => $kind === ActivationItemKind::SERVICE ? $plan->service->value : null,
            'plan_name' => $plan->name,
            'duration_unit' => $plan->duration_unit->value,
            'duration_value' => $plan->duration_value,
            'price_minor' => $priceMinor,
            'currency' => $plan->currency,
        ];
    }

    /**
     * Redeem a code for the calling trainee. Every failure (unknown, malformed, other user's, used,
     * expired, revoked, caller not a trainee) yields the same generic 422.
     */
    public function redeem(User $user, string $input, ?int $planId = null): Subscription|ServiceEntitlement|ActivationCode
    {
        // Failed-attempt limiter (10 per hour per user by default): a guesser is stopped by 429, a legitimate user is
        // never counted for successes.
        $failKey = self::failureKey($user);

        if (RateLimiter::tooManyAttempts($failKey, (int) config('activation.max_failed_redeems_per_hour', 10))) {
            throw new ThrottleRequestsException('Too many failed attempts.', null, ['Retry-After' => RateLimiter::availableIn($failKey)]);
        }

        $canonical = ActivationCodeFormat::normalize($input);
        $subscription = null;

        // Redeeming needs a verified email (the activation request does not).
        if ($canonical !== null && $user->hasVerifiedEmail() && $this->subscriptions->accountTypeFor($user) === SubscriptionAccountType::TRAINEE) {
            $hash = ActivationCodeFormat::hash($canonical);

            // A ValidationException from createFromPayment (role changed meanwhile) propagates out of the
            // closure, which rolls the claim back (code stays unredeemed); it is mapped to the generic failure.
            try {
                $subscription = DB::transaction(function () use ($user, $hash, $planId): Subscription|ServiceEntitlement|ActivationCode|null {
                    $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

                    // A deleted or disabled account can no longer redeem (generic failure, nothing claimed).
                    if (! $locked->is_active || $locked->account_deleted_at !== null) {
                        return null;
                    }

                    // Re-check the role under the row lock: it may have changed since the first check.
                    if ($this->subscriptions->accountTypeFor($locked) !== SubscriptionAccountType::TRAINEE) {
                        return null;
                    }

                    // Plan-based batch code (unowned until now): its own claim, see redeemPlanCode().
                    $batchCode = ActivationCode::query()
                        ->where('code_hash', $hash)
                        ->where('source', ActivationCodeSource::BATCH->value)
                        ->lockForUpdate()
                        ->first();

                    if ($batchCode !== null) {
                        return $this->redeemPlanCode($locked, $batchCode, $planId);
                    }

                    // Claim by locking the live row (no state is written yet): the PostgreSQL CHECK
                    // activation_codes_redeemed_target_check needs redeemed_at and the target set in ONE update.
                    $code = ActivationCode::query()
                        ->where('code_hash', $hash)
                        ->where('user_id', $user->id)
                        ->whereNull('redeemed_at')
                        ->whereNull('revoked_at')
                        ->where('expires_at', '>', CarbonImmutable::now())
                        ->lockForUpdate()
                        ->first();

                    if ($code === null) {
                        return null;
                    }

                    if ($code->source === ActivationCodeSource::ADMIN_ISSUE) {
                        return $this->redeemAdminCode($locked, $code);
                    }

                    $payment = Payment::query()->findOrFail($code->payment_id);

                    // A refund voids the receipt: a code issued for it can no longer be redeemed (platform or service).
                    if (Receipt::query()->where('payment_id', $payment->id)->whereHas('void')->exists()) {
                        return null;
                    }

                    // A service payment delivers an entitlement and never a platform subscription (D-5);
                    // a platform payment delivers a subscription and never an entitlement.
                    if ($payment->isServicePayment()) {
                        $entitlement = $this->relationships->createPurchasedService($user, $payment, EntitlementSource::ACTIVATION_CODE);

                        $this->markRedeemed($code, ['redeemed_relationship_service_id' => $entitlement->id]);

                        $this->auditLogger->log($user, AuditAction::ACTIVATION_CODE_REDEEMED->value, $code, [
                            'activation_code_id' => $code->id,
                            'payment_id' => $payment->id,
                            'relationship_service_id' => $entitlement->id,
                            'relationship_id' => $payment->relationship_id,
                            'service' => $payment->service->value,
                            'plan_id' => $payment->plan_id,
                        ]);

                        $this->activation->activateByCode($locked, $code);

                        return $entitlement;
                    }

                    $subscription = $this->subscriptions->createFromPayment($payment, SubscriptionSource::ACTIVATION_CODE);

                    $this->markRedeemed($code, ['redeemed_subscription_id' => $subscription->id]);

                    $this->auditLogger->log($user, AuditAction::ACTIVATION_CODE_REDEEMED->value, $code, [
                        'activation_code_id' => $code->id,
                        'payment_id' => $payment->id,
                        'subscription_id' => $subscription->id,
                        'plan_id' => $payment->plan_id,
                    ]);

                    $this->activation->activateByCode($locked, $code);

                    return $subscription;
                }, attempts: 3);
            } catch (PlanCodeMismatch) {
                // The rolled-back transaction left the code unredeemed. It still counts as a failed attempt (anti-guessing).
                RateLimiter::hit($failKey, 3600);

                $this->auditLogger->log($user, AuditAction::ACTIVATION_CODE_REDEEM_FAILED->value, $user, [
                    'user_id' => $user->id,
                    'reason' => 'code_plan_mismatch',
                    'requested_plan_id' => $planId,
                ]);

                throw new ApiException(422, __('This activation code belongs to a different plan.'), 'code_plan_mismatch');
            } catch (ValidationException|ConflictHttpException|InvalidArgumentException) {
                // Includes a relationship that is no longer live: the claim rolls back, the code stays unredeemed.
                $subscription = null;
            } catch (QueryException $e) {
                // Never log the exception: its message carries SQL bindings. The claim rolled back.
                Log::error('Activation code redemption failed with a database error.', ['user_id' => $user->id]);
                $subscription = null;
            }
        }

        if ($subscription === null) {
            RateLimiter::hit($failKey, 3600);

            $this->auditLogger->log($user, AuditAction::ACTIVATION_CODE_REDEEM_FAILED->value, $user, [
                'user_id' => $user->id,
            ]);

            throw ValidationException::withMessages(['code' => __(self::INVALID_MESSAGE)]);
        }

        return $subscription;
    }

    /**
     * Plan-based code (docs/architecture/PLAN_CODES.md decision 6). The caller holds the user row lock and a
     * FOR UPDATE lock on the code row. Order matters: state first (any unusable code is the generic failure), then
     * the optional client plan check (before anything is consumed), then ONE conditional UPDATE that only the first
     * redeemer can win, then the subscription from the code's own plan snapshot.
     *
     * @throws PlanCodeMismatch when the client named a different plan (the surrounding transaction rolls back)
     */
    private function redeemPlanCode(User $locked, ActivationCode $code, ?int $planId): ?ActivationCode
    {
        if ($code->state() !== ActivationCodeState::UNUSED || $code->user_id !== null) {
            return null;
        }

        if ($planId !== null && $planId !== (int) $code->plan_id) {
            throw new PlanCodeMismatch;
        }

        $now = CarbonImmutable::now();

        $claimed = DB::table('activation_codes')
            ->where('id', $code->id)
            ->where('source', ActivationCodeSource::BATCH->value)
            ->whereNull('user_id')
            ->whereNull('redeemed_at')
            ->whereNull('revoked_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->update(['user_id' => $locked->id, 'redeemed_at' => $now, 'code_encrypted' => null, 'updated_at' => $now]);

        if ($claimed !== 1) {
            return null;
        }

        $code->forceFill(['user_id' => $locked->id, 'redeemed_at' => $now, 'code_encrypted' => null])->syncOriginal();

        $subscription = $this->subscriptions->createFromPlanCode($code, $locked);

        $linked = DB::table('activation_codes')->where('id', $code->id)->where('user_id', $locked->id)->whereNull('redeemed_subscription_id')->update(['redeemed_subscription_id' => $subscription->id]);

        if ($linked !== 1) {
            // Never leave a claimed code without its subscription: roll the whole redemption back (generic 422).
            throw new ConflictHttpException(__('The activation code could not be linked to its subscription.'));
        }

        $code->forceFill(['redeemed_subscription_id' => $subscription->id])->syncOriginal();

        $this->auditLogger->log($locked, AuditAction::ACTIVATION_CODE_REDEEMED->value, $code, [
            'activation_code_id' => $code->id,
            'source' => ActivationCodeSource::BATCH->value,
            'batch_id' => $code->batch_id,
            'plan_id' => $code->plan_id,
            'subscription_id' => $subscription->id,
        ]);

        $this->activation->activateByCode($locked, $code);

        return $code;
    }

    public static function failureKey(User $user): string
    {
        return 'activation-redeem-failed:'.$user->id;
    }

    /**
     * Admin-issued code (docs/architecture/ACTIVATION_AND_PROGRESS.md "Redemption"): every item is delivered in this
     * one transaction, in id order, each with its own guarded UPDATE; any failure rolls the whole redemption back
     * and the caller returns the generic 422. The header is stamped last. The user row is already locked.
     */
    private function redeemAdminCode(User $locked, ActivationCode $code): ?ActivationCode
    {
        $items = ActivationCodeItem::query()->where('activation_code_id', $code->id)->orderBy('id')->lockForUpdate()->get();

        if ($items->isEmpty()) {
            return null;
        }

        foreach ($items as $item) {
            if ($item->redeemed_at !== null) {
                return null;
            }

            if ($item->kind === ActivationItemKind::PLATFORM) {
                $subscription = $this->subscriptions->createFromCodeItem($item, $code, $locked);
                $this->markItemRedeemed($item, ['redeemed_subscription_id' => $subscription->id]);
                $delivered = ['subscription_id' => $subscription->id];
            } else {
                $entitlement = $this->relationships->createServiceFromCodeItem($locked, $item, $code);
                $this->markItemRedeemed($item, ['redeemed_relationship_service_id' => $entitlement->id]);
                $delivered = ['relationship_service_id' => $entitlement->id, 'relationship_id' => $item->relationship_id, 'service' => $item->service->value];
            }

            $this->auditLogger->log($locked, AuditAction::ACTIVATION_CODE_REDEEMED->value, $code, [
                'activation_code_id' => $code->id,
                'activation_code_item_id' => $item->id,
                'plan_id' => $item->plan_id,
            ] + $delivered);
        }

        $this->markRedeemed($code, []);
        $this->activation->activateByCode($locked, $code);

        return $code->fresh(['items']);
    }

    /**
     * @param  array<string, int>  $target
     */
    private function markItemRedeemed(ActivationCodeItem $item, array $target): void
    {
        $now = CarbonImmutable::now();

        $updated = DB::table('activation_code_items')
            ->where('id', $item->id)
            ->whereNull('redeemed_at')
            ->update($target + ['redeemed_at' => $now, 'updated_at' => $now]);

        if ($updated !== 1) {
            throw new ConflictHttpException(__('The activation code item was already redeemed.'));
        }
    }

    /**
     * One UPDATE sets redeemed_at together with the target; whereNull('redeemed_at') plus the affected-row
     * assertion makes a concurrent second redemption fail (the surrounding transaction rolls back).
     *
     * @param  array<string, int>  $target
     */
    private function markRedeemed(ActivationCode $code, array $target): void
    {
        $now = CarbonImmutable::now();

        $updated = DB::table('activation_codes')
            ->where('id', $code->id)
            ->whereNull('redeemed_at')
            ->whereNull('revoked_at')
            ->update($target + ['redeemed_at' => $now, 'updated_at' => $now]);

        if ($updated !== 1) {
            throw new ConflictHttpException(__('The activation code was already redeemed.'));
        }
    }

    /** Revoke an unredeemed code (admin). The payment and receipt are unaffected. */
    public function revoke(User $admin, ActivationCode $code, string $reason): ActivationCode
    {
        return DB::transaction(function () use ($admin, $code, $reason): ActivationCode {
            $locked = ActivationCode::query()->lockForUpdate()->findOrFail($code->id);
            $this->assertRevocable($locked);
            $this->markRevoked($admin, $locked, $reason);

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODE_REVOKED->value, $locked, [
                'activation_code_id' => $locked->id,
                'payment_id' => $locked->payment_id,
                'batch_id' => $locked->batch_id,
                'target_user_id' => $locked->user_id,
                'revoke_reason' => $reason,
            ]);

            return $locked;
        }, attempts: 3);
    }

    /**
     * Replace an unredeemed code: revoke it (if still live) and issue a new one for the same payment.
     *
     * @return array{0: ActivationCode, 1: string} the replacement and its one-time plaintext
     */
    public function reissue(User $admin, ActivationCode $code, string $reason, ?string $overrideReason = null): array
    {
        return DB::transaction(function () use ($admin, $code, $reason, $overrideReason): array {
            $locked = ActivationCode::query()->lockForUpdate()->findOrFail($code->id);

            if ($locked->replaced_by_id !== null) {
                throw ValidationException::withMessages(['code' => __('This code was already replaced.')]);
            }

            if ($locked->source === ActivationCodeSource::ADMIN_ISSUE) {
                throw ValidationException::withMessages(['code' => __('An admin-issued code is replaced by issuing a new code.')]);
            }

            if ($locked->source === ActivationCodeSource::BATCH) {
                throw ValidationException::withMessages(['code' => __('A plan code cannot be reissued. Revoke it and generate a new batch.')]);
            }

            $payment = Payment::query()->lockForUpdate()->findOrFail($locked->payment_id);

            if ($payment->status !== PaymentStatus::APPROVED) {
                throw ValidationException::withMessages(['code' => __('Only approved payments can have codes.')]);
            }

            // S-L5: a payment whose receipt was voided (refund/cancellation) gets no new code unless an admin
            // gives an explicit, audited override reason.
            $voided = Receipt::query()->where('payment_id', $payment->id)->whereHas('void')->exists();
            $override = trim((string) $overrideReason);

            if ($voided && $override === '') {
                throw ValidationException::withMessages(['override_reason' => __('The receipt for this payment is voided. Give an override_reason to reissue a code.')]);
            }

            if ($locked->revoked_at === null) {
                $this->assertRevocable($locked);
                $this->markRevoked($admin, $locked, $reason);
            } elseif ($locked->redeemed_at !== null) {
                throw ValidationException::withMessages(['code' => __('A redeemed code cannot be replaced.')]);
            }

            [$replacement, $plain] = $this->issue($admin, $payment);

            DB::table('activation_codes')->where('id', $locked->id)->update(['replaced_by_id' => $replacement->id]);

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODE_REISSUED->value, $replacement, [
                'activation_code_id' => $replacement->id,
                'replaced_code_id' => $locked->id,
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
                'reason' => $reason,
                'receipt_voided' => $voided,
                'override_reason' => $voided ? $override : null,
            ]);

            return [$replacement, $plain];
        }, attempts: 3);
    }

    private function assertRevocable(ActivationCode $code): void
    {
        if ($code->redeemed_at !== null) {
            throw ValidationException::withMessages(['code' => __('A redeemed code cannot be revoked.')]);
        }

        if ($code->revoked_at !== null) {
            throw ValidationException::withMessages(['code' => __('This code is already revoked.')]);
        }
    }

    private function markRevoked(User $admin, ActivationCode $code, string $reason): void
    {
        $code->revoked_at = now();
        $code->revoked_by = $admin->id;
        $code->revoke_reason = $reason;
        $code->code_encrypted = null; // a revoked code can no longer be viewed (CHECK activation_codes_encrypted_check)
        $code->save();
    }

    /**
     * Admin listing of every code source. Filters: status (unused|active|redeemed|expired|revoked; `active` is the
     * legacy name of `unused`), source, user_id, plan_id, batch_id and `q` (prefix search, case-insensitive).
     *
     * @param  array{status?: string, user_id?: int, source?: string, plan_id?: int|string, batch_id?: int|string, q?: string}  $filters
     */
    public function adminQuery(array $filters = []): Builder
    {
        $state = match ($filters['status'] ?? null) {
            'redeemed' => ActivationCodeState::REDEEMED,
            'revoked' => ActivationCodeState::REVOKED,
            'expired' => ActivationCodeState::EXPIRED,
            'active', 'unused' => ActivationCodeState::UNUSED,
            default => null,
        };

        $prefix = isset($filters['q']) ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $filters['q']) ?? '') : '';

        return ActivationCode::query()
            ->with(['user:id,name', 'plan:id,name', 'payment.relationship.coach.coachProfile', 'items', 'batch:id,note'])
            ->when(isset($filters['source']), fn (Builder $q) => $q->where('source', $filters['source']))
            ->when(isset($filters['user_id']), fn (Builder $q) => $q->where('user_id', $filters['user_id']))
            ->when(isset($filters['plan_id']), fn (Builder $q) => $q->where('plan_id', (int) $filters['plan_id']))
            ->when(isset($filters['batch_id']), fn (Builder $q) => $q->where('batch_id', (int) $filters['batch_id']))
            ->when($prefix !== '', fn (Builder $q) => $q->where('prefix', 'like', $prefix.'%'))
            ->when($state !== null, fn (Builder $q) => $q->inState($state))
            ->orderByDesc('id');
    }
}
