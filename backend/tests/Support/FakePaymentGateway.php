<?php

namespace Tests\Support;

use App\Models\Payment;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateway\GatewayCheckout;
use App\Services\Payments\Gateway\GatewayException;
use App\Services\Payments\Gateway\GatewayRefundResult;
use App\Services\Payments\Gateway\PaymentAttempt;

/**
 * Test double that stands in for a configured gateway, so the pending-checkout lifecycle (voucher reservation, cancel,
 * expiry, history rendering) stays covered although the app binds UnavailablePaymentGateway. It can create checkouts
 * but nothing ever confirms a payment: tests that need a paid row create it directly. Refunds are configurable ($refundMode).
 */
class FakePaymentGateway implements PaymentGateway
{
    public static int $created = 0;

    public static bool $failCheckout = false;

    /** @var (\Closure(): void)|null runs while a checkout is being created (e.g. to close the payment mid-call) */
    public static ?\Closure $onCreate = null;

    /** @var string unsupported (throws) | pending (accepted, not confirmed) | confirmed */
    public static string $refundMode = 'unsupported';

    public static int $refunds = 0;

    /** @var list<string> */
    public static array $methods = ['card', 'wallet'];

    public static function reset(): void
    {
        self::$created = 0;
        self::$failCheckout = false;
        self::$onCreate = null;
        self::$methods = ['card', 'wallet'];
        self::$refundMode = 'unsupported';
        self::$refunds = 0;
    }

    public function name(): string
    {
        return 'fake';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function availableMethods(): array
    {
        return self::$methods;
    }

    public function createCheckout(PaymentAttempt $attempt): GatewayCheckout
    {
        if (self::$failCheckout) {
            throw new GatewayException('fake gateway failure');
        }

        self::$created++;

        if (self::$onCreate !== null) {
            (self::$onCreate)();
        }

        return new GatewayCheckout('int_'.self::$created, (string) (7000 + self::$created), 'https://checkout.example.test/pay/'.self::$created);
    }

    public function refund(Payment $payment, int $amountMinor): GatewayRefundResult
    {
        return $this->reversal(['amount_minor' => $amountMinor]);
    }

    public function void(Payment $payment): GatewayRefundResult
    {
        return $this->reversal(['void' => true]);
    }

    /** @param array<string, mixed> $summary */
    private function reversal(array $summary): GatewayRefundResult
    {
        if (self::$refundMode === 'unsupported') {
            throw new GatewayException('not supported by the fake gateway');
        }

        self::$refunds++;

        return new GatewayRefundResult('fake_refund_'.self::$refunds, ['success' => true] + $summary, self::$refundMode === 'confirmed');
    }
}
