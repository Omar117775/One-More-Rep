<?php

namespace App\Services\Payments\Contracts;

use App\Models\Payment;
use App\Services\Payments\Gateway\GatewayCheckout;
use App\Services\Payments\Gateway\GatewayEvent;
use App\Services\Payments\Gateway\GatewayRefundResult;
use App\Services\Payments\Gateway\PaymentAttempt;

/** A hosted-checkout payment gateway. Only the Paymob implementation exists; tests fake its HTTP client. */
interface PaymentGateway
{
    /** Name stored in payments.gateway. */
    public function name(): string;

    /** True when every credential needed to create a checkout and verify callbacks is configured. */
    public function isConfigured(): bool;

    /** @return list<string> methods (card, wallet) that have an integration id configured */
    public function availableMethods(): array;

    /** Create a hosted checkout for the attempt. Throws GatewayException when the gateway refuses or is unreachable. */
    public function createCheckout(PaymentAttempt $attempt): GatewayCheckout;

    /**
     * Verify the callback signature and parse it. Throws InvalidWebhookSignature when the HMAC does not match.
     *
     * @param  array<string, mixed>  $payload
     */
    public function verifyWebhook(array $payload, string $hmac): GatewayEvent;

    /**
     * Normalise an already verified callback body (re-processing of a stored event). Never verifies a signature.
     *
     * @param  array<string, mixed>  $payload
     */
    public function parseWebhook(array $payload): GatewayEvent;

    /**
     * Ask the provider to refund part (or all) of a paid payment. Success means "request accepted", NOT "money
     * returned": only a verified callback confirms. Throws GatewayException (definite refusal) or
     * GatewayAmbiguousException (outcome unknown, e.g. timeout).
     */
    public function refund(Payment $payment, int $amountMinor): GatewayRefundResult;

    /** Ask the provider to void (cancel before settlement) a paid payment. Same contract as refund(). */
    public function void(Payment $payment): GatewayRefundResult;

    /** @return list<string> integration ids this gateway accepts callbacks for */
    public function integrationIds(): array;
}
