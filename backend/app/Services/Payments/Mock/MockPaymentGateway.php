<?php

namespace App\Services\Payments\Mock;

use App\Models\Payment;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateway\GatewayCheckout;
use App\Services\Payments\Gateway\GatewayRefundResult;
use App\Services\Payments\Gateway\PaymentAttempt;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Test-environment gateway (PAYMENTS_GATEWAY=mock): no provider, no real money, no card data. A checkout is a signed
 * page of this application; MockPaymentService completes it. Refunds and voids are confirmed immediately.
 */
class MockPaymentGateway implements PaymentGateway
{
    public const NAME = 'mock';

    public function name(): string
    {
        return self::NAME;
    }

    public function isConfigured(): bool
    {
        return true;
    }

    /** The mock card maps to the stored `card` payment method (no new method value is stored). */
    public function availableMethods(): array
    {
        return ['card'];
    }

    public function createCheckout(PaymentAttempt $attempt): GatewayCheckout
    {
        $payment = Payment::query()->where('reference', $attempt->reference)->firstOrFail();

        $minutes = max(1, (int) config('payments.mock_signed_url_minutes', 30));
        $url = URL::temporarySignedRoute('payments.mock.show', now()->addMinutes($minutes), ['payment' => $payment->id]);

        return new GatewayCheckout('mock_int_'.$payment->id, 'mock_'.$payment->id, $url);
    }

    public function refund(Payment $payment, int $amountMinor): GatewayRefundResult
    {
        return new GatewayRefundResult('mock_refund_'.Str::lower(Str::random(16)), ['success' => true, 'mock' => true, 'amount_minor' => $amountMinor], true);
    }

    public function void(Payment $payment): GatewayRefundResult
    {
        return new GatewayRefundResult('mock_void_'.Str::lower(Str::random(16)), ['success' => true, 'mock' => true, 'void' => true], true);
    }
}
