<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionStatus;
use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\PaymentRefund;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateway\GatewayException;
use App\Services\Payments\Mock\MockPaymentGateway;
use App\Services\Relationships\RelationshipService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refunds and voids of PAID gateway payments (super admin only; docs/architecture/PAYMENTS.md).
 *
 *  1. request(): under the payment row lock the amount cap is checked (SUM of requested + pending + succeeded refunds
 *     never exceeds payments.final_minor) and a `requested` row is written; the gateway is called OUTSIDE the lock.
 *  2. Gateway refused -> `failed` (no state change). Gateway accepted and CONFIRMED (the mock gateway settles
 *     synchronously) -> `succeeded`. Accepted but not confirmed (a real provider) -> `pending` until that provider's
 *     verified confirmation calls confirm(). A refund is never succeeded on the client's word.
 *  3. A confirmed FULL refund cancels the subscription / service entitlement delivered by the payment (reason
 *     "refunded"); a partial refund keeps access. Receipts are never touched.
 *  4. Only payments made through the currently bound gateway are refundable; anything else (including historical
 *     Paymob payments, and every payment while the gateway is `none`) answers 422 `payment_not_refundable` and changes
 *     nothing. Historical Paymob refunds left pending can only be closed with resolveStuck().
 */
class RefundService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly AuditLogger $auditLogger,
        private readonly SubscriptionService $subscriptions,
        private readonly RelationshipService $relationships,
    ) {}

    /**
     * @param  string  $kind  refund|void ("void" always reverses the whole payment; $amountMinor is ignored)
     */
    public function request(User $admin, Payment $payment, string $kind, ?int $amountMinor, string $reason, ?string $idempotencyKey = null): PaymentRefund
    {
        if (! $this->gateway->isConfigured()) {
            throw new ApiException(503, __('Online payments are not available right now.'), 'payments_unavailable');
        }

        $reason = trim($reason);
        $key = $idempotencyKey === null || $idempotencyKey === '' ? null : strtolower(substr($idempotencyKey, 0, 64));

        $created = DB::transaction(fn (): array => $this->open($admin, $payment->id, $kind, $amountMinor, $reason, $key), attempts: 3);

        if (! $created['call']) {
            return $created['refund'];
        }

        return $this->callProvider($created['refund']);
    }

    /**
     * Mark an open refund succeeded after the provider's VERIFIED confirmation (the hook a real provider integration
     * calls; the mock gateway reaches it synchronously). Idempotent: a refund that is not requested / pending is
     * returned unchanged.
     */
    public function confirm(PaymentRefund $refund, ?string $providerTransactionId = null): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $providerTransactionId): PaymentRefund {
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);
            $locked = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);

            if (in_array($locked->status, [PaymentRefund::REQUESTED, PaymentRefund::PENDING], true)) {
                $this->applyConfirmed($payment, $locked, $providerTransactionId);
            }

            return $locked->refresh();
        });
    }

    /**
     * Close a refund that is stuck `requested` / `pending` (crash, timeout, a confirmation that never came) as FAILED, so its
     * amount is free again and later refunds are not blocked forever. Super admin only, reason required, audited. It never
     * marks anything succeeded. If the provider did execute it after all, a later confirmation finds no open refund and is
     * flagged payment.refund_unmatched for manual follow-up.
     */
    public function resolveStuck(User $admin, Payment $payment, int $refundId, string $reason): PaymentRefund
    {
        return DB::transaction(function () use ($admin, $payment, $refundId, $reason): PaymentRefund {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);
            $refund = PaymentRefund::query()->where('payment_id', $locked->id)->lockForUpdate()->findOrFail($refundId);

            if (! in_array($refund->status, [PaymentRefund::REQUESTED, PaymentRefund::PENDING], true)) {
                throw new ApiException(409, __('Only a refund that is still requested or pending can be resolved.'), 'refund_not_resolvable');
            }

            // A refund the provider ACCEPTED may well have been executed (only its callback is missing): freeing its amount
            // could let a second refund return up to twice the payment. It is closed only after a much longer wait.
            $response = (array) $refund->provider_response;
            $accepted = $refund->gateway_refund_transaction_id !== null || (($response['success'] ?? false) === true && ! ($response['ambiguous'] ?? false));

            if ($accepted) {
                $hours = max(1, (int) config('payments.refund_accepted_resolve_grace_hours', 72));

                if ($refund->updated_at->gt(now()->subHours($hours))) {
                    throw new ApiException(409, __('The provider accepted this refund; it can only be closed :hours hours after its last update. Check the provider records.', ['hours' => $hours]), 'refund_not_resolvable');
                }
            }

            $grace = max(1, (int) config('payments.refund_resolve_grace_minutes', 15));

            if ($refund->updated_at->gt(now()->subMinutes($grace))) {
                throw new ApiException(422, __('A refund can be resolved :grace minutes after its last update.', ['grace' => $grace]), 'refund_resolve_too_early');
            }

            $refund->status = PaymentRefund::FAILED;
            $refund->failure_reason = 'resolved_by_admin';
            $refund->provider_response = array_merge((array) $refund->provider_response, ['resolved' => ['by' => $admin->id, 'reason' => trim($reason), 'at' => now()->toIso8601String()]]);
            $refund->save();

            $this->auditLogger->log($admin, AuditAction::PAYMENT_REFUND_FAILED->value, $locked, $this->meta($locked, $refund) + ['reason' => 'resolved_by_admin', 'resolution' => trim($reason)]);

            return $refund;
        });
    }

    // -------------------------------------------------------------- private

    /** @return array{refund: PaymentRefund, call: bool} */
    private function open(User $admin, int $paymentId, string $kind, ?int $amountMinor, string $reason, ?string $key): array
    {
        $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

        $void = $kind === PaymentRefund::KIND_VOID;
        $amount = $void ? $payment->final_minor : (int) $amountMinor;

        if ($key !== null && ($existing = PaymentRefund::query()->where('payment_id', $payment->id)->where('idempotency_key', $key)->first()) !== null) {
            if ($existing->kind !== $kind || $existing->amount_minor !== $amount) {
                throw new ApiException(409, __('This idempotency key was already used for a different refund.'), 'idempotency_key_reused');
            }

            return ['refund' => $existing, 'call' => false];
        }

        if ($payment->gateway === null || $payment->status !== PaymentStatus::PAID || $payment->final_minor <= 0 || $payment->gateway_transaction_id === null || $payment->gateway !== $this->gateway->name()) {
            throw new ApiException(422, __('Only paid online payments can be refunded. Zero-value and legacy manual payments cannot.'), 'payment_not_refundable');
        }

        if ($amount <= 0) {
            throw new ApiException(422, __('The refund amount must be greater than zero.'), 'refund_amount_invalid');
        }

        $active = PaymentRefund::query()->where('payment_id', $payment->id)->whereIn('status', PaymentRefund::ACTIVE)->get(['status', 'amount_minor']);

        if ($active->contains(fn (PaymentRefund $r) => $r->status === PaymentRefund::REQUESTED)) {
            throw new ApiException(409, __('Another refund of this payment is still being sent to the gateway.'), 'refund_in_progress');
        }

        if ($void && $active->isNotEmpty()) {
            throw new ApiException(422, __('A payment that already has a refund cannot be voided.'), 'refund_amount_exceeds_remaining');
        }

        $remaining = $payment->final_minor - (int) $active->sum('amount_minor');

        if ($amount > $remaining) {
            throw new ApiException(422, __('The refund exceeds the amount that can still be refunded.'), 'refund_amount_exceeds_remaining', ['remaining_minor' => max(0, $remaining)]);
        }

        $refund = new PaymentRefund;
        $refund->payment_id = $payment->id;
        $refund->amount_minor = $amount;
        $refund->currency = $payment->currency;
        $refund->kind = $kind;
        $refund->status = PaymentRefund::REQUESTED;
        $refund->gateway = $payment->gateway;
        $refund->idempotency_key = $key;
        $refund->reason = $reason;
        $refund->requested_by = $admin->id;
        $refund->save();

        $this->auditLogger->log($admin, AuditAction::PAYMENT_REFUND_REQUESTED->value, $payment, $this->meta($payment, $refund) + ['reason' => $reason]);

        return ['refund' => $refund, 'call' => true];
    }

    private function callProvider(PaymentRefund $refund): PaymentRefund
    {
        $payment = Payment::query()->findOrFail($refund->payment_id);

        try {
            $result = $refund->kind === PaymentRefund::KIND_VOID
                ? $this->gateway->void($payment)
                : $this->gateway->refund($payment, $refund->amount_minor);
        } catch (GatewayException) {
            $this->settle($refund, function (PaymentRefund $r, Payment $p): void {
                $r->status = PaymentRefund::FAILED;
                $r->failure_reason = 'provider_refused';
                $r->save();

                $this->auditLogger->log(null, AuditAction::PAYMENT_REFUND_PROVIDER_ERROR->value, $p, $this->meta($p, $r) + ['ambiguous' => false]);
            });

            throw new ApiException(502, __('The payment gateway refused the refund. Nothing was changed.'), 'gateway_error');
        }

        return $this->settle($refund, function (PaymentRefund $r, Payment $p) use ($result): void {
            $id = $result->refundTransactionId;
            $taken = $id !== null && PaymentRefund::query()->where('gateway', $r->gateway)->where('gateway_refund_transaction_id', $id)->whereKeyNot($r->id)->exists();

            $r->gateway_refund_transaction_id = $taken ? null : $id;
            $r->provider_response = $result->summary;

            // Only the mock gateway may settle synchronously; a real provider's synchronous answer is never proof of a
            // refund (its verified confirmation must call confirm()), even if it wrongly sets the flag.
            if ($result->confirmed && $this->gateway->name() === MockPaymentGateway::NAME) {
                $this->applyConfirmed($p, $r, $taken ? null : $id);

                return;
            }

            // Accepted, NOT confirmed: only the provider's verified confirmation (confirm()) marks it succeeded.
            $r->status = PaymentRefund::PENDING;
            $r->save();
        });
    }

    /** Refund succeeded: totals on the payment, audit, and (full refund) cancellation of the purchased access. Rows are locked by the caller. */
    private function applyConfirmed(Payment $payment, PaymentRefund $refund, ?string $providerTransactionId): void
    {
        $refund->status = PaymentRefund::SUCCEEDED;
        $refund->confirmed_at = now();
        $refund->failure_reason = null;

        if ($providerTransactionId !== null) {
            $refund->gateway_refund_transaction_id = $providerTransactionId;
        }

        $refund->save();

        $refunded = (int) PaymentRefund::query()->where('payment_id', $payment->id)->where('status', PaymentRefund::SUCCEEDED)->sum('amount_minor');
        // The column is CHECK-bounded to final_minor; the true sum is always recomputable from payment_refunds.
        $payment->refunded_minor = min($refunded, $payment->final_minor);
        $payment->refund_status = $refunded <= 0 ? 'none' : ($refunded >= $payment->final_minor ? 'full' : 'partial');
        $payment->save();

        if ($refunded > $payment->final_minor) {
            $this->auditLogger->log(null, AuditAction::PAYMENT_REFUND_OVER_REFUNDED->value, $payment, $this->meta($payment, $refund) + [
                'succeeded_total_minor' => $refunded,
                'final_minor' => $payment->final_minor,
            ]);
        }

        $this->auditLogger->log(null, AuditAction::PAYMENT_REFUND_CONFIRMED->value, $payment, $this->meta($payment, $refund) + [
            'refunded_minor' => $payment->refunded_minor,
            'refund_status' => $payment->refund_status,
        ]);

        if ($payment->refund_status === 'full') {
            $this->cancelDelivery($payment, $refund);
        }
    }

    /** Apply a provider answer to a refund that is still `requested`. */
    private function settle(PaymentRefund $refund, callable $apply): PaymentRefund
    {
        return DB::transaction(function () use ($refund, $apply): PaymentRefund {
            $payment = Payment::query()->lockForUpdate()->findOrFail($refund->payment_id);
            $locked = PaymentRefund::query()->lockForUpdate()->findOrFail($refund->id);

            if ($locked->status === PaymentRefund::REQUESTED) {
                $apply($locked, $payment);
            }

            return $locked->refresh();
        });
    }

    private function cancelDelivery(Payment $payment, PaymentRefund $refund): void
    {
        $admin = User::query()->find($refund->requested_by);
        $fallback = false;

        if ($admin === null) {
            // The requester no longer exists: a confirmed full refund must still cancel access, attributed to a system
            // actor (the oldest super admin, else the payer) and flagged in the audit trail.
            $fallback = true;
            $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))->orderBy('id')->first()
                ?? User::query()->find($payment->user_id);
        }

        try {
            // The confirmed refund is authoritative: the requesting admin may have been deactivated or de-identified since,
            // so the authorization of the entitlement revoke is not re-evaluated (it was checked when the refund was requested).
            $admin ?? throw new \RuntimeException('No actor is available to cancel the refunded purchase.');

            if ($fallback) {
                Log::warning('A refunded purchase was canceled by a system actor: the requesting admin no longer exists.', ['payment_id' => $payment->id, 'actor_id' => $admin->id]);
            }

            DB::transaction(function () use ($payment, $admin): void {
                if ($payment->isServicePayment()) {
                    $entitlement = ServiceEntitlement::query()->where('payment_id', $payment->id)->whereNull('revoked_at')->lockForUpdate()->first();

                    if ($entitlement !== null) {
                        $this->relationships->revokeService($admin, $entitlement, 'refunded', false);
                    }

                    return;
                }

                $subscription = Subscription::query()
                    ->where('payment_id', $payment->id)
                    ->whereIn('status', [SubscriptionStatus::ACTIVE->value, SubscriptionStatus::SCHEDULED->value])
                    ->first();

                if ($subscription !== null) {
                    $this->subscriptions->cancel($admin, $subscription, 'refunded');
                }
            });
        } catch (Throwable $e) {
            Log::error('A fully refunded purchase could not be canceled.', ['payment_id' => $payment->id, 'exception' => $e::class]);

            $this->auditLogger->log(null, AuditAction::PAYMENT_REFUND_ENTITLEMENT_CANCEL_FAILED->value, $payment, $this->meta($payment, $refund) + ['exception' => $e::class]);
        }
    }

    /** @return array<string, mixed> */
    private function meta(Payment $payment, PaymentRefund $refund): array
    {
        return [
            'payment_id' => $payment->id,
            'refund_id' => $refund->id,
            'target_user_id' => $payment->user_id,
            'kind' => $refund->kind,
            'amount_minor' => $refund->amount_minor,
            'status' => $refund->status,
        ];
    }
}
