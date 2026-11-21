<?php

namespace App\Services\Payments\Gateway;

/** Provider acceptance of a refund/void request. `summary` holds status/ids/flags only (no secrets, no personal data). */
final class GatewayRefundResult
{
    /** @param array<string, mixed> $summary */
    public function __construct(
        public readonly ?string $refundTransactionId,
        public readonly array $summary,
    ) {}
}
