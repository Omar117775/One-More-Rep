<?php

namespace App\Services\Payments\Gateway;

final class GatewayCheckout
{
    public function __construct(
        public readonly string $intentionId,
        public readonly string $orderId,
        public readonly string $checkoutUrl,
    ) {}
}
