<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentGatewayEvent;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateway\GatewayEvent;
use App\Services\Payments\Gateway\InvalidWebhookSignature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Gateway callbacks (docs/architecture/PAYMENTS.md). The ONLY place a paid checkout becomes paid and delivered.
 *
 *  1. The HMAC is verified first; a bad signature is recorded (without a transaction id, de-duplicated per IP hash and
 *     minute) and answered 403.
 *  2. After the order, amount, currency and integration checks pass (rejections are recorded without a transaction
 *     id, de-duplicated per (signed transaction id, outcome), so they can neither burn the key nor flood the table),
 *     the event is claimed through UNIQUE(gateway, gateway_transaction_id, event_type): a replay is a no-op (200).
 *  3. The payment is found by the SIGNED order id (obj.order.id = payments.gateway_order_id). merchant_order_id (our
 *     reference) is not part of the signature, so it is only a fallback while gateway_order_id is still NULL, and when
 *     both are present they must agree (else rejected_order). Amount, currency and integration id must match.
 *  4. Only a PENDING payment changes state; success -> paid + voucher redeemed + receipt + delivery + activation.
 *     A declined attempt is only recorded: the payment stays pending (Paymob lets the user retry in the same
 *     checkout) until it is paid or expires. A final state is never re-opened.
 *  5. A verified child transaction (has_parent_transaction + is_refunded / is_voided) is a refund / void
 *     confirmation and is handed to RefundService; its amount is the refund amount, not the payment amount.
 *  6. RETRY: a verified event whose payment is not found yet (the callback can beat the stored order id) or whose
 *     processing throws is PERSISTED (processing_status = retry, attempts, next_attempt_at with back-off) and
 *     acknowledged 200. processDueEvents() (payments:process-gateway-events, every minute) replays the stored body
 *     through the same idempotent code (same unique claim, same row lock) until it is processed or the attempts run
 *     out (processing_status = failed + audit payment.gateway_event_unresolved).
 *
 * Every received event leaves a payment_gateway_events row.
 */
class PaymentWebhookService
{
    private const GATEWAY = 'paymob';

    /** Largest callback body stored; a larger (forged) body is kept as keys only. */
    private const MAX_STORED_PAYLOAD_BYTES = 20000;

    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly DiscountVoucherService $vouchers,
        private readonly PaymentFulfilmentService $fulfilment,
        private readonly RefundService $refunds,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: int, outcome: string}
     */
    public function handle(array $payload, string $hmac, ?string $ip = null): array
    {
        try {
            $event = $this->gateway->verifyWebhook($payload, $hmac);
        } catch (InvalidWebhookSignature) {
            // Unauthenticated input: store only bounded minimal facts, never the attacker's body.
            $json = json_encode($payload) ?: '';
            $ipHash = $ip === null ? 'none' : substr(hash_hmac('sha256', $ip, (string) config('app.key')), 0, 16);
            $this->recordDeduped('UNSIGNED', 'sig:'.substr(hash('sha256', $ipHash.'|'.intdiv(now()->timestamp, 60)), 0, 40), null, 'rejected_signature', [
                'keys' => array_slice(array_map(fn ($k) => substr((string) $k, 0, 40), array_keys($payload)), 0, 10),
                'size' => strlen($json),
                'ip_hash' => $ipHash === 'none' ? null : $ipHash,
            ]);

            return ['status' => 403, 'outcome' => 'rejected_signature'];
        }

        if ($event->type !== 'TRANSACTION' || $event->transactionId === '') {
            $this->record(substr($event->type, 0, 32), null, null, true, 'ignored', $this->redact($payload));

            return ['status' => 200, 'outcome' => 'ignored'];
        }

        try {
            return DB::transaction(fn (): array => $this->apply($event, $payload), attempts: 3);
        } catch (Throwable $e) {
            // The event is authentic, so it must not be lost: store it for a retry and acknowledge it. If even this
            // fails the exception propagates (500) and Paymob re-sends the callback itself.
            Log::error('A verified gateway event could not be processed and was queued for retry.', ['exception' => $e::class]);
            $this->claim($event, $payload, 'received', 'retry', $e::class);

            return ['status' => 200, 'outcome' => 'queued_for_retry'];
        }
    }

    /**
     * Re-run stored events that are due. Returns how many were attempted.
     */
    public function processDueEvents(int $limit = 50): int
    {
        $ids = DB::table('payment_gateway_events')
            ->where('processing_status', 'retry')
            ->where('next_attempt_at', '<=', now())
            ->orderBy('next_attempt_at')
            ->limit($limit)
            ->pluck('id');

        foreach ($ids as $id) {
            $this->retryOne((int) $id);
        }

        return $ids->count();
    }

    private function retryOne(int $id): void
    {
        try {
            DB::transaction(function () use ($id): void {
                $row = DB::table('payment_gateway_events')->where('id', $id)->lockForUpdate()->first();

                if ($row === null || $row->processing_status !== 'retry' || $row->next_attempt_at === null || now()->lt($row->next_attempt_at)) {
                    return;
                }

                $payload = json_decode((string) $row->payload, true);

                if (! is_array($payload)) {
                    $this->reschedule($id, 'unreadable_payload');

                    return;
                }

                $result = $this->apply($this->gateway->parseWebhook($payload), $payload, $id);

                if ($result['outcome'] === 'unknown_order') {
                    $this->reschedule($id, 'unknown_order');
                }
            }, attempts: 3);
        } catch (Throwable $e) {
            Log::error('A stored gateway event could not be processed.', ['event_id' => $id, 'exception' => $e::class]);
            $this->reschedule($id, $e::class);
        }
    }

    /** One more failed attempt: back off, or give up and flag it for the operators. */
    private function reschedule(int $id, string $error): void
    {
        $row = DB::table('payment_gateway_events')->where('id', $id)->where('processing_status', 'retry')->first();

        if ($row === null) {
            return;
        }

        $attempts = (int) $row->attempts + 1;

        if ($attempts >= max(1, (int) config('paymob.retry_max_attempts', 12))) {
            DB::table('payment_gateway_events')->where('id', $id)->update([
                'processing_status' => 'failed', 'attempts' => $attempts, 'next_attempt_at' => null,
                'last_error' => substr($error, 0, 200), 'updated_at' => now(),
            ]);

            $this->auditLogger->log(null, AuditAction::PAYMENT_GATEWAY_EVENT_UNRESOLVED->value, PaymentGatewayEvent::query()->findOrFail($id), [
                'event_id' => $id,
                'payment_id' => $row->payment_id,
                'gateway_transaction_id' => $row->gateway_transaction_id,
                'event_type' => $row->event_type,
                'attempts' => $attempts,
                'last_error' => substr($error, 0, 200),
            ]);

            return;
        }

        DB::table('payment_gateway_events')->where('id', $id)->update([
            'attempts' => $attempts,
            'next_attempt_at' => now()->addMinutes($this->delayMinutes($attempts)),
            'last_error' => substr($error, 0, 200),
            'updated_at' => now(),
        ]);
    }

    private function delayMinutes(int $attempt): int
    {
        $steps = array_values((array) config('paymob.retry_backoff_minutes', [1]));

        return max(1, (int) ($steps[min($attempt - 1, count($steps) - 1)] ?? 1));
    }

    /**
     * Insert the idempotency claim of a verified event. Returns false when the key is already taken.
     *
     * @param  array<string, mixed>  $payload
     */
    private function claim(GatewayEvent $event, array $payload, string $outcome, string $processing, ?string $error = null): bool
    {
        return DB::table('payment_gateway_events')->insertOrIgnore([
            'gateway' => self::GATEWAY,
            'event_type' => $event->eventKey(),
            'gateway_transaction_id' => $event->transactionId,
            'payment_id' => null,
            'hmac_valid' => true,
            'outcome' => $outcome,
            'processing_status' => $processing,
            'attempts' => $processing === 'retry' ? 1 : 0,
            'next_attempt_at' => $processing === 'retry' ? now()->addMinutes($this->delayMinutes(1)) : null,
            'last_error' => $error === null ? null : substr($error, 0, 200),
            'payload' => $this->storable($this->redact($payload)),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    /**
     * Keep a verified event whose payment is not known yet. It is stored WITHOUT the transaction id (de-duplicated by
     * its own key), so it cannot occupy the idempotency key of a genuine callback; the key is taken when it is processed.
     *
     * @param  array<string, mixed>  $payload
     */
    private function storeForRetry(GatewayEvent $event, array $payload): void
    {
        DB::table('payment_gateway_events')->insertOrIgnore([
            'gateway' => self::GATEWAY,
            'event_type' => $event->eventKey(),
            'gateway_transaction_id' => null,
            'payment_id' => null,
            'hmac_valid' => true,
            'outcome' => 'unknown_order',
            'processing_status' => 'retry',
            'attempts' => 1,
            'next_attempt_at' => now()->addMinutes($this->delayMinutes(1)),
            'dedupe_key' => 'retry:'.substr(hash('sha256', $event->transactionId.'|'.$event->eventKey()), 0, 40),
            'payload' => $this->storable($this->redact($payload)),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{status: int, outcome: string}
     */
    private function apply(GatewayEvent $event, array $payload, ?int $retryId = null): array
    {
        $payment = $this->findPayment($event);
        $reversal = $event->isReversal();
        $match = null;

        // A child transaction whose flags say neither refunded nor voided (a declined refund) still belongs to a refund
        // when it matches one that is open for this payment.
        if (! $reversal && $payment !== null && $event->hasParentTransaction && ! $event->isCapture) {
            $probe = $this->refunds->matchReversal($payment, $event);

            if ($probe['refund'] !== null) {
                $reversal = true;
                $match = $probe;
            }
        }

        // Rejections are validated BEFORE the idempotency key is claimed and are recorded without the transaction id,
        // so a tampered copy (valid signature, altered order/amount/currency) can never burn the key of the genuine
        // callback of the same transaction.
        $rejection = match (true) {
            $payment === null => ['unknown_order', 200],
            // Both identifiers present: the signed order id decides, the unsigned reference must agree with it.
            $event->merchantOrderId !== null && $event->merchantOrderId !== $payment->reference => ['rejected_order', 422],
            $payment->gateway_order_id !== null && $event->orderId !== null && $payment->gateway_order_id !== $event->orderId => ['rejected_order', 422],
            ! $reversal && $event->amountMinor !== $payment->final_minor => ['rejected_amount', 422],
            $event->currency !== strtoupper($payment->currency) => ['rejected_currency', 422],
            ! in_array($event->integrationId, $this->gateway->integrationIds(), true) => ['rejected_integration', 422],
            default => null,
        };

        if ($rejection === null && $reversal && $match === null) {
            $match = $this->refunds->matchReversal($payment, $event);
            $rejection = $match['rejection'] === null ? null : [$match['rejection'], 422];
        }

        if ($rejection !== null) {
            [$outcome, $status] = $rejection;

            if ($outcome === 'unknown_order') {
                // The payment may simply not be stored yet: keep the verified event for a retry (200 so it is not re-sent).
                if ($retryId === null) {
                    $this->storeForRetry($event, $payload);
                }

                return ['status' => 200, 'outcome' => 'unknown_order'];
            }

            if ($retryId !== null) {
                DB::table('payment_gateway_events')->where('id', $retryId)->update([
                    // dedupe_key cleared: a later genuine copy of this event must still be stored and processed.
                    'outcome' => $outcome, 'processing_status' => 'ignored', 'payment_id' => $payment?->id, 'next_attempt_at' => null, 'dedupe_key' => null, 'updated_at' => now(),
                ]);
            } else {
                $this->recordDeduped($event->eventKey(), 'rej:'.substr(hash('sha256', $event->transactionId.'|'.$outcome), 0, 40), $payment?->id, $outcome, $this->redact($payload));
            }

            return ['status' => $status, 'outcome' => $outcome];
        }

        if ($retryId === null) {
            if (! $this->claim($event, $payload, 'received', 'received')) {
                // Replay of an event already processed (or already stored for retry): keep a trace without the transaction id.
                $this->recordDeduped($event->eventKey(), 'dup:'.substr(hash('sha256', $event->transactionId.'|'.$event->eventKey()), 0, 40), $payment->id, 'duplicate', $this->redact($payload));

                return ['status' => 200, 'outcome' => 'duplicate'];
            }

            $eventId = (int) DB::table('payment_gateway_events')
                ->where('gateway', self::GATEWAY)
                ->where('gateway_transaction_id', $event->transactionId)
                ->where('event_type', $event->eventKey())
                ->value('id');
        } else {
            $eventId = $retryId;

            // Take the idempotency key now. If the same transaction was processed meanwhile (the provider re-sent it),
            // this stored copy is a duplicate. Serialized by the payment row lock held here.
            $taken = DB::table('payment_gateway_events')->where('gateway', self::GATEWAY)->where('gateway_transaction_id', $event->transactionId)
                ->where('event_type', $event->eventKey())->where('id', '!=', $retryId)->exists();

            if ($taken) {
                return $this->finish($eventId, $payment, 'duplicate', 200);
            }

            DB::table('payment_gateway_events')->where('id', $retryId)->update(['gateway_transaction_id' => $event->transactionId, 'dedupe_key' => null]);
        }

        if ($reversal) {
            return $this->finish($eventId, $payment, $this->refunds->applyReversal($payment, $event, $match['refund']), 200);
        }

        if ($payment->status !== PaymentStatus::PENDING) {
            // Never re-open a final state. Money taken after the checkout closed, or a second successful transaction
            // on an already paid payment (a possible double charge), needs a manual refund: flag it.
            if ($event->isPaid() && ($payment->status !== PaymentStatus::PAID || $payment->gateway_transaction_id !== $event->transactionId)) {
                $this->auditLogger->log(null, AuditAction::PAYMENT_GATEWAY_LATE_SUCCESS->value, $payment, [
                    'payment_id' => $payment->id,
                    'target_user_id' => $payment->user_id,
                    'status' => $payment->status->value,
                    'gateway_transaction_id' => $event->transactionId,
                ]);
            }

            return $this->finish($eventId, $payment, 'ignored', 200);
        }

        if ($event->isPaid()) {
            $this->markPaid($payment, $event);

            return $this->finish($eventId, $payment, 'applied', 200);
        }

        if ($event->pending) {
            return $this->finish($eventId, $payment, 'pending', 200);
        }

        if ($event->isFailed()) {
            // A decline does not finalize the checkout: the user may retry inside the same Paymob session. The payment
            // stays pending with its voucher reserved until it is paid or the expiry command closes it.
            $payment->failure_reason = 'last_attempt_declined';
            $payment->save();

            $this->auditLogger->log(null, AuditAction::PAYMENT_GATEWAY_FAILED->value, $payment, [
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
                'gateway_transaction_id' => $event->transactionId,
                'finalized' => false,
            ]);

            return $this->finish($eventId, $payment, 'failed', 200);
        }

        return $this->finish($eventId, $payment, 'ignored', 200);
    }

    private function markPaid(Payment $payment, GatewayEvent $event): void
    {
        $payment->status = PaymentStatus::PAID;
        $payment->paid_at = now();
        $payment->gateway_transaction_id = $event->transactionId;
        $payment->gateway_order_id ??= $event->orderId;
        $payment->failure_reason = null;
        $payment->checkout_url = null;
        $payment->method = PaymentMethod::tryFrom((string) $event->method()) ?? $payment->method;
        $payment->save();

        // A lost reservation must never undo a payment that was already taken: deliver, then flag it for review.
        if (! $this->vouchers->redeemReserved($payment)) {
            $this->auditLogger->log(null, AuditAction::PAYMENT_VOUCHER_RESERVATION_LOST->value, $payment, [
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
                'voucher_id' => $payment->voucher_id,
            ]);
        }

        $receipt = $this->fulfilment->fulfil($payment, false);

        $this->auditLogger->log(null, AuditAction::PAYMENT_GATEWAY_PAID->value, $payment, [
            'payment_id' => $payment->id,
            'target_user_id' => $payment->user_id,
            'plan_id' => $payment->plan_id,
            'final_minor' => $payment->final_minor,
            'method' => $payment->method?->value,
            'receipt_id' => $receipt->id,
            'gateway_transaction_id' => $event->transactionId,
        ]);
    }

    private function findPayment(GatewayEvent $event): ?Payment
    {
        if ($event->orderId !== null) {
            $payment = Payment::query()->where('gateway', self::GATEWAY)->where('gateway_order_id', $event->orderId)->lockForUpdate()->first();

            if ($payment !== null) {
                return $payment;
            }
        }

        // Fallback for the short window before the order id was stored: the unsigned reference may only select a
        // payment that has no order id yet.
        if ($event->merchantOrderId !== null) {
            return Payment::query()->where('gateway', self::GATEWAY)->where('reference', $event->merchantOrderId)->whereNull('gateway_order_id')->lockForUpdate()->first();
        }

        return null;
    }

    /** @return array{status: int, outcome: string} */
    private function finish(int $eventId, ?Payment $payment, string $outcome, int $status): array
    {
        DB::table('payment_gateway_events')->where('id', $eventId)->update([
            'outcome' => $outcome,
            'processing_status' => 'processed',
            'next_attempt_at' => null,
            'payment_id' => $payment?->id,
            'updated_at' => now(),
        ]);

        return ['status' => $status, 'outcome' => $outcome];
    }

    /** @param array<string, mixed> $payload */
    private function record(string $type, ?string $transactionId, ?int $paymentId, bool $hmacValid, string $outcome, array $payload): void
    {
        DB::table('payment_gateway_events')->insert([
            'gateway' => self::GATEWAY,
            'event_type' => substr($type, 0, 40),
            'gateway_transaction_id' => $transactionId,
            'payment_id' => $paymentId,
            'hmac_valid' => $hmacValid,
            'outcome' => $outcome,
            'processing_status' => 'ignored',
            'payload' => $this->storable($payload),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Store the first occurrence of a rejected / duplicate / bad-signature callback; repeats of the same
     * (key) only increment `occurrences`, so the table cannot be flooded by replays (PM-04).
     *
     * @param  array<string, mixed>  $payload
     */
    private function recordDeduped(string $type, string $key, ?int $paymentId, string $outcome, array $payload): void
    {
        $inserted = DB::table('payment_gateway_events')->insertOrIgnore([
            'gateway' => self::GATEWAY,
            'event_type' => substr($type, 0, 40),
            'gateway_transaction_id' => null,
            'payment_id' => $paymentId,
            'hmac_valid' => $outcome !== 'rejected_signature',
            'outcome' => $outcome,
            'processing_status' => 'ignored',
            'dedupe_key' => $key,
            'occurrences' => 1,
            'payload' => $this->storable($payload),
            'received_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 0) {
            DB::table('payment_gateway_events')->where('dedupe_key', $key)->update([
                'occurrences' => DB::raw('occurrences + 1'),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Keep ids, flags, amounts and the (already masked) card number; drop everything else, in particular the billing
     * name, email and phone and any other personal data Paymob puts in the callback.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function redact(array $payload): array
    {
        $obj = is_array($payload['obj'] ?? null) ? $payload['obj'] : [];
        $keep = ['id', 'pending', 'amount_cents', 'success', 'is_auth', 'is_capture', 'is_standalone_payment', 'is_voided', 'is_refunded', 'is_3d_secure', 'integration_id', 'has_parent_transaction', 'parent_transaction', 'created_at', 'currency', 'error_occured', 'owner'];
        $order = is_array($obj['order'] ?? null) ? $obj['order'] : [];
        $source = is_array($obj['source_data'] ?? null) ? $obj['source_data'] : [];

        return [
            'type' => is_string($payload['type'] ?? null) ? substr($payload['type'], 0, 32) : null,
            'obj' => array_intersect_key($obj, array_flip($keep)) + [
                'order' => array_intersect_key($order, array_flip(['id', 'merchant_order_id'])),
                'source_data' => array_intersect_key($source, array_flip(['pan', 'sub_type', 'type'])),
            ],
        ];
    }

    /** @param array<string, mixed> $payload */
    private function storable(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';

        return strlen($json) <= self::MAX_STORED_PAYLOAD_BYTES
            ? $json
            : (string) json_encode(['truncated' => true, 'keys' => array_slice(array_keys($payload), 0, 20)]);
    }
}
