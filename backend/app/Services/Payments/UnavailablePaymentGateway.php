<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateway\GatewayCheckout;
use App\Services\Payments\Gateway\GatewayException;
use App\Services\Payments\Gateway\GatewayRefundResult;
use App\Services\Payments\Gateway\PaymentAttempt;

/**
 * The only bound gateway: online payment is not implemented (the app shows a visual preview). It is never
 * configured, offers no method and never confirms or marks anything paid.
 */
class UnavailablePaymentGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'none';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function availableMethods(): array
    {
        return [];
    }

    public function createCheckout(PaymentAttempt $attempt): GatewayCheckout
    {
        throw new GatewayException('Online payments are not available.');
    }

    public function refund(Payment $payment, int $amountMinor): GatewayRefundResult
    {
        throw new GatewayException('Online payments are not available.');
    }

    public function void(Payment $payment): GatewayRefundResult
    {
        throw new GatewayException('Online payments are not available.');
    }
}
