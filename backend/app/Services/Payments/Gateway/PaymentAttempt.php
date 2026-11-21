<?php

namespace App\Services\Payments\Gateway;

/** What the gateway needs to open a checkout. Built by CheckoutService from server-side data only. */
final class PaymentAttempt
{
    public function __construct(
        public readonly string $reference,
        public readonly int $amountMinor,
        public readonly string $currency,
        public readonly string $method,
        public readonly string $itemName,
        public readonly string $customerName,
        public readonly string $customerEmail,
        public readonly int $ttlSeconds,
    ) {}
}
