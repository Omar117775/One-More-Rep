<?php

namespace App\Services\Payments\Gateway;

/**
 * Provider answer to a refund/void request. `summary` holds status/ids/flags only (no secrets, no personal data).
 * `confirmed` is true only for a gateway that settles the reversal synchronously and authoritatively (the mock gateway);
 * a real provider returns false and its verified confirmation completes the refund later (RefundService::confirm).
 */
final class GatewayRefundResult
{
    /** @param array<string, mixed> $summary */
    public function __construct(
        public readonly ?string $refundTransactionId,
        public readonly array $summary,
        public readonly bool $confirmed = false,
    ) {}
}
