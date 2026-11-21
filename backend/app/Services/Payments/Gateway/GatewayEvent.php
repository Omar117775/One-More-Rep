<?php

namespace App\Services\Payments\Gateway;

/** A signature-verified transaction callback, normalised. Amounts are integer minor units. */
final class GatewayEvent
{
    /** @param array<string, mixed> $raw the callback body (no secrets) */
    public function __construct(
        public readonly string $type,
        public readonly string $transactionId,
        public readonly ?string $orderId,
        public readonly ?string $merchantOrderId,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly string $integrationId,
        public readonly bool $success,
        public readonly bool $pending,
        public readonly bool $voided,
        public readonly bool $refunded,
        public readonly bool $errorOccurred,
        public readonly bool $hasParentTransaction,
        public readonly bool $isAuth,
        public readonly bool $isCapture,
        public readonly ?string $sourceType,
        public readonly array $raw,
        public readonly ?string $parentTransactionId = null,
    ) {}

    /** A child transaction that reverses a parent one: a refund or a void callback (never proof of payment). */
    public function isReversal(): bool
    {
        return $this->hasParentTransaction && ($this->refunded || $this->voided);
    }

    /** The only combination that proves the money was taken. */
    public function isPaid(): bool
    {
        // A child transaction (capture, refund, void of another one) and an authorization that was not captured
        // never prove that the money was taken.
        return $this->success && ! $this->pending && ! $this->voided && ! $this->refunded && ! $this->errorOccurred
            && ! $this->hasParentTransaction && ! ($this->isAuth && ! $this->isCapture);
    }

    public function isFailed(): bool
    {
        return ! $this->success && ! $this->pending;
    }

    /** Payment method derived from the Paymob source type; null when it is neither card nor wallet. */
    public function method(): ?string
    {
        return match (strtolower((string) $this->sourceType)) {
            'card' => 'card',
            'wallet' => 'wallet',
            default => null,
        };
    }

    /** Idempotency discriminator: the transaction state, so the pending and the final callback are different events. */
    public function eventKey(): string
    {
        $state = match (true) {
            $this->pending => 'pending',
            $this->success && ! $this->errorOccurred => 'success',
            default => 'failed',
        };

        // A refund / void child has its own states (pending, then success or failed) under the same transaction id:
        // the state is part of the key, or the final callback would be dropped as a duplicate of the pending one.
        $reversal = $this->voided ? 'voided_' : ($this->refunded ? 'refunded_' : '');

        return substr($this->type.':'.$reversal.$state, 0, 40);
    }
}
