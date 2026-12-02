<?php

namespace App\Services\Payments\Contracts;

use App\Models\Payment;
use App\Services\Payments\Gateway\GatewayCheckout;
use App\Services\Payments\Gateway\GatewayRefundResult;
use App\Services\Payments\Gateway\PaymentAttempt;

/** A hosted-checkout payment gateway: UnavailablePaymentGateway (none) or MockPaymentGateway (test environments). */
interface PaymentGateway
{
    /** Name stored in payments.gateway. */
    public function name(): string;

    /** True when the gateway can create a checkout. */
    public function isConfigured(): bool;

    /** @return list<string> payment methods (card, wallet) the gateway offers */
    public function availableMethods(): array;

    /** Create a hosted checkout for the attempt. Throws GatewayException when the gateway refuses or is unavailable. */
    public function createCheckout(PaymentAttempt $attempt): GatewayCheckout;

    /** Ask the provider to refund part (or all) of a paid payment. Throws GatewayException. */
    public function refund(Payment $payment, int $amountMinor): GatewayRefundResult;

    /** Ask the provider to void a paid payment. Same contract as refund(). */
    public function void(Payment $payment): GatewayRefundResult;
}
