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
use App\Services\Payments\Gateway\GatewayAmbiguousException;
use App\Services\Payments\Gateway\GatewayEvent;
use App\Services\Payments\Gateway\GatewayException;
use App\Services\Relationships\RelationshipService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Refunds and voids of PAID gateway payments (super admin only; docs/architecture/PAYMENTS.md).
 *
 *  1. request(): under the payment row lock the amount cap is checked (SUM of requested + pending + succeeded refunds
 *     never exceeds payments.final_minor) and a `requested` row is written; the provider is called OUTSIDE the lock.
 *  2. Provider accepted -> `pending`. Provider refused -> `failed` (no state change). Unknown outcome (timeout) ->
 *     stays `pending` and holds its amount, so it can neither be repeated nor lost; payments:reconcile reports it.
 *  3. A refund is `succeeded` ONLY when a signature-verified child-transaction callback (has_parent_transaction and
 *     is_refunded / is_voided, same order and amount, success) confirms it (applyReversal, called by the webhook
 *     service with the payment row locked). The provider's synchronous answer never confirms anything.
 *  4. A confirmed FULL refund cancels the subscription / service entitlement delivered by the payment (reason
 *     "refunded"); a partial refund keeps access. Receipts are never touched.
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

        return $this->callProvider($admin, $created['refund']);
    }

    /**
     * Match a verified reversal callback against this payment's open refunds. Called before the event is claimed, so a
     * mismatching copy never burns the idempotency key of the genuine one.
     *
     * @return array{refund: ?PaymentRefund, rejection: ?string}
     */
    public function matchReversal(Payment $payment, GatewayEvent $event): array
    {
        // The parent id is not part of the signature: when present it must still agree with the payment.
        if ($event->parentTransactionId !== null && $payment->gateway_transaction_id !== null && $event->parentTransactionId !== $payment->gateway_transaction_id) {
            return ['refund' => null, 'rejection' => 'rejected_order'];
        }

        // A child whose flags say nothing (e.g. a declined refund) may be of either kind.
        $kind = $event->voided ? PaymentRefund::KIND_VOID : ($event->refunded ? PaymentRefund::KIND_REFUND : null);

        // Open refunds, plus refunds an admin closed as stuck (resolved_by_admin): the provider may have executed those after
        // all, so its callback can still reconcile them, but ONLY by their exact provider transaction id.
        $candidates = PaymentRefund::query()
            ->where('payment_id', $payment->id)
            ->when($kind !== null, fn ($q) => $q->where('kind', $kind))
            ->where(fn ($q) => $q
                ->whereIn('status', [PaymentRefund::REQUESTED, PaymentRefund::PENDING])
                ->orWhere(fn ($r) => $r->where('status', PaymentRefund::FAILED)->where('failure_reason', 'resolved_by_admin')))
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $open = $candidates->filter(fn (PaymentRefund $r) => in_array($r->status, [PaymentRefund::REQUESTED, PaymentRefund::PENDING], true));

        $match = $candidates->first(fn (PaymentRefund $r) => $r->gateway_refund_transaction_id !== null && $r->gateway_refund_transaction_id === $event->transactionId)
            // Fall back to order + kind + amount only for an OPEN refund whose provider id is not known yet, and only when
            // the child says it is a refund / void: a declined child without flags matches by exact id alone.
            ?? ($kind === null ? null : $open->first(fn (PaymentRefund $r) => $r->gateway_refund_transaction_id === null && $r->amount_minor === $event->amountMinor));

        if ($match === null && $open->isNotEmpty()) {
            return ['refund' => null, 'rejection' => 'rejected_amount'];
        }

        if ($match !== null && $match->amount_minor !== $event->amountMinor) {
            return ['refund' => null, 'rejection' => 'rejected_amount'];
        }

        return ['refund' => $match, 'rejection' => null];
    }

    /**
     * Apply a verified reversal callback. The payment row is locked by the caller (inside its transaction).
     *
     * @return string the event outcome: applied | pending | failed | ignored
     */
    public function applyReversal(Payment $payment, GatewayEvent $event, ?PaymentRefund $refund): string
    {
        if ($refund === null) {
            // A genuine reversal nobody asked for here (e.g. made in the Paymob dashboard): never change money state
            // silently, flag it for the operators.
            $this->auditLogger->log(null, AuditAction::PAYMENT_REFUND_UNMATCHED->value, $payment, [
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
                'gateway_transaction_id' => $event->transactionId,
                'amount_minor' => $event->amountMinor,
                'kind' => $event->voided ? 'void' : ($event->refunded ? 'refund' : 'unknown'),
            ]);

            return 'ignored';
        }

        if ($event->pending) {
            return 'pending';
        }

        $summary = ['callback_transaction_id' => $event->transactionId, 'success' => $event->success, 'is_refunded' => $event->refunded, 'is_voided' => $event->voided];

        $resolved = $refund->status === PaymentRefund::FAILED;

        if (! $event->success || $event->errorOccurred) {
            if ($resolved) {
                return 'ignored';
            }

            $refund->status = PaymentRefund::FAILED;
            $refund->failure_reason = 'provider_declined';
            $refund->provider_response = array_merge((array) $refund->provider_response, ['callback' => $summary]);
            $refund->save();

            $this->auditLogger->log(null, AuditAction::PAYMENT_REFUND_FAILED->value, $payment, $this->meta($payment, $refund) + ['reason' => 'provider_declined']);

            return 'failed';
        }

        if (! $event->refunded && ! $event->voided) {
            // A successful child that is neither a refund nor a void never confirms one.
            return 'ignored';
        }

        $refund->status = PaymentRefund::SUCCEEDED;
        $refund->confirmed_at = now();
        $refund->failure_reason = null;
        $refund->gateway_refund_transaction_id = $event->transactionId;
        $refund->provider_response = array_merge((array) $refund->provider_response, ['callback' => $summary]);
        $refund->save();

        $refunded = (int) PaymentRefund::query()->where('payment_id', $payment->id)->where('status', PaymentRefund::SUCCEEDED)->sum('amount_minor');
        // The column is CHECK-bounded to final_minor, so a (provider-side) over-refund cannot be stored: the true sum is
        // always recomputable from payment_refunds and is flagged below and by payments:reconcile.
        $payment->refunded_minor = min($refunded, $payment->final_minor);
        $payment->refund_status = $refunded <= 0 ? 'none' : ($refunded >= $payment->final_minor ? 'full' : 'partial');
        $payment->save();

        if ($resolved) {
            $this->auditLogger->log(null, AuditAction::PAYMENT_REFUND_RESOLVED_THEN_CONFIRMED->value, $payment, $this->meta($payment, $refund) + ['gateway_transaction_id' => $event->transactionId]);
        }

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

        return 'applied';
    }

    /**
     * Close a refund that is stuck `requested` / `pending` (crash, timeout, a callback that never came) as FAILED, so its
     * amount is free again and later refunds are not blocked forever. Super admin only, reason required, audited. It never
     * marks anything succeeded. If the provider did execute it after all, its late callback finds no open refund and is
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
                $hours = max(1, (int) config('paymob.refund_accepted_resolve_grace_hours', 72));

                if ($refund->updated_at->gt(now()->subHours($hours))) {
                    throw new ApiException(409, __('The provider accepted this refund; it can only be closed :hours hours after its last update. Check the Paymob dashboard.', ['hours' => $hours]), 'refund_not_resolvable');
                }
            }

            $grace = max(1, (int) config('paymob.refund_resolve_grace_minutes', 15));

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

        if ($payment->gateway === null || $payment->status !== PaymentStatus::PAID || $payment->final_minor <= 0 || $payment->gateway_transaction_id === null) {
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

    private function callProvider(User $admin, PaymentRefund $refund): PaymentRefund
    {
        $payment = Payment::query()->findOrFail($refund->payment_id);

        try {
            $result = $refund->kind === PaymentRefund::KIND_VOID
                ? $this->gateway->void($payment)
                : $this->gateway->refund($payment, $refund->amount_minor);
        } catch (GatewayAmbiguousException) {
            return $this->settle($refund, function (PaymentRefund $r, Payment $p): void {
                // The provider may have executed it: keep the amount reserved and let the callback / reconcile decide.
                $r->status = PaymentRefund::PENDING;
                $r->failure_reason = 'provider_unreachable';
                $r->provider_response = ['ambiguous' => true];
                $r->save();

                $this->auditLogger->log(null, AuditAction::PAYMENT_REFUND_PROVIDER_ERROR->value, $p, $this->meta($p, $r) + ['ambiguous' => true]);
            });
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

            // Accepted, NOT confirmed: only the signed callback marks it succeeded.
            $r->status = PaymentRefund::PENDING;
            $r->gateway_refund_transaction_id = $taken ? null : $id;
            $r->provider_response = $result->summary;
            $r->save();
        });
    }

    /** Apply a provider answer to a refund that is still `requested` (a callback may have settled it already). */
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
