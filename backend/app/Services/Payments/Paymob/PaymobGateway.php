<?php

namespace App\Services\Payments\Paymob;

use App\Models\Payment;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateway\GatewayAmbiguousException;
use App\Services\Payments\Gateway\GatewayCheckout;
use App\Services\Payments\Gateway\GatewayEvent;
use App\Services\Payments\Gateway\GatewayException;
use App\Services\Payments\Gateway\GatewayRefundResult;
use App\Services\Payments\Gateway\InvalidWebhookSignature;
use App\Services\Payments\Gateway\PaymentAttempt;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Paymob Intention API + Unified Checkout (docs/architecture/PAYMOB_PAYMENT_MIGRATION_PLAN.md section 10).
 * Items marked UNVERIFIED there (checkout URL shape, callback HMAC query parameter) are still to be confirmed against
 * the sandbox. Credentials come from config/paymob.php only; they are never logged, returned or sent to clients.
 */
class PaymobGateway implements PaymentGateway
{
    /** Callback fields, in the order Paymob signs them (dotted paths into the callback body). */
    public const HMAC_FIELDS = [
        'obj.amount_cents', 'obj.created_at', 'obj.currency', 'obj.error_occured', 'obj.has_parent_transaction',
        'obj.id', 'obj.integration_id', 'obj.is_3d_secure', 'obj.is_auth', 'obj.is_capture', 'obj.is_refunded',
        'obj.is_standalone_payment', 'obj.is_voided', 'obj.order.id', 'obj.owner', 'obj.pending',
        'obj.source_data.pan', 'obj.source_data.sub_type', 'obj.source_data.type', 'obj.success',
    ];

    public function name(): string
    {
        return 'paymob';
    }

    public function isConfigured(): bool
    {
        return $this->filled('secret_key') && $this->filled('public_key') && $this->filled('hmac_secret') && $this->availableMethods() !== [];
    }

    public function availableMethods(): array
    {
        $methods = [];

        if ($this->filled('card_integration_id')) {
            $methods[] = 'card';
        }

        if ($this->filled('wallet_integration_id')) {
            $methods[] = 'wallet';
        }

        return $methods;
    }

    public function integrationIds(): array
    {
        return array_values(array_filter([
            $this->filled('card_integration_id') ? (string) config('paymob.card_integration_id') : null,
            $this->filled('wallet_integration_id') ? (string) config('paymob.wallet_integration_id') : null,
        ]));
    }

    public function createCheckout(PaymentAttempt $attempt): GatewayCheckout
    {
        $integration = $attempt->method === 'wallet' ? config('paymob.wallet_integration_id') : config('paymob.card_integration_id');

        if (! $this->isConfigured() || ! is_numeric($integration)) {
            throw new GatewayException('The payment gateway is not configured for this method.');
        }

        $name = $this->clean($attempt->customerName);
        [$first, $last] = array_pad(explode(' ', $name, 2), 2, '');
        $item = mb_substr($this->clean($attempt->itemName), 0, 50) ?: 'Subscription';

        $body = [
            'amount' => $attempt->amountMinor,
            'currency' => $attempt->currency,
            'payment_methods' => [(int) $integration],
            'items' => [[
                'name' => $item,
                'amount' => $attempt->amountMinor,
                'description' => $item,
                'quantity' => 1,
            ]],
            'billing_data' => [
                'first_name' => $first !== '' ? $first : 'NA',
                'last_name' => $last !== '' ? $last : 'NA',
                'email' => $attempt->customerEmail,
                'phone_number' => 'NA',
            ],
            'special_reference' => $attempt->reference,
            'notification_url' => (string) (config('paymob.notification_url') ?: url('/api/v1/webhooks/paymob')),
            'redirection_url' => (string) (config('paymob.redirection_url') ?: url('/payments/paymob/return')),
            'expiration' => $attempt->ttlSeconds,
        ];

        try {
            $response = Http::withHeaders(['Authorization' => 'Token '.config('paymob.secret_key')])
                ->acceptJson()
                ->asJson()
                ->timeout((int) config('paymob.timeout', 15))
                ->post(config('paymob.base_url').'/v1/intention/', $body);
        } catch (ConnectionException) {
            throw new GatewayException('The payment gateway could not be reached.');
        } catch (Throwable) {
            throw new GatewayException('The payment gateway request failed.');
        }

        if (! $response->successful()) {
            // Status only: the response body can echo the request (customer data) and is never logged.
            Log::warning('Paymob intention was refused.', ['status' => $response->status(), 'reference' => $attempt->reference]);

            throw new GatewayException('The payment gateway refused the checkout.');
        }

        $intentionId = $response->json('id');
        $orderId = $response->json('intention_order_id');
        $clientSecret = $response->json('client_secret');

        if (! is_scalar($intentionId) || ! is_scalar($orderId) || ! is_string($clientSecret) || $clientSecret === '') {
            throw new GatewayException('The payment gateway returned an unexpected response.');
        }

        $url = config('paymob.base_url').'/unifiedcheckout/?'.http_build_query([
            'publicKey' => (string) config('paymob.public_key'),
            'clientSecret' => $clientSecret,
        ]);

        return new GatewayCheckout((string) $intentionId, (string) $orderId, $url);
    }

    public function verifyWebhook(array $payload, string $hmac): GatewayEvent
    {
        $secret = (string) config('paymob.hmac_secret');
        $obj = $payload['obj'] ?? null;

        if ($secret === '' || $hmac === '' || ! is_array($obj)) {
            throw new InvalidWebhookSignature('Missing signature or body.');
        }

        if (! hash_equals(self::computeHmac($payload, $secret), strtolower($hmac))) {
            throw new InvalidWebhookSignature('Signature mismatch.');
        }

        return $this->parseWebhook($payload);
    }

    public function parseWebhook(array $payload): GatewayEvent
    {
        $obj = is_array($payload['obj'] ?? null) ? $payload['obj'] : [];
        $source = is_array($obj['source_data'] ?? null) ? $obj['source_data'] : [];
        $order = is_array($obj['order'] ?? null) ? $obj['order'] : [];

        return new GatewayEvent(
            type: strtoupper((string) ($payload['type'] ?? 'TRANSACTION')),
            transactionId: (string) ($obj['id'] ?? ''),
            orderId: isset($order['id']) ? (string) $order['id'] : null,
            merchantOrderId: isset($order['merchant_order_id']) && $order['merchant_order_id'] !== '' ? (string) $order['merchant_order_id'] : null,
            amountMinor: (int) ($obj['amount_cents'] ?? 0),
            currency: strtoupper((string) ($obj['currency'] ?? '')),
            integrationId: (string) ($obj['integration_id'] ?? ''),
            success: self::bool($obj['success'] ?? false),
            pending: self::bool($obj['pending'] ?? false),
            voided: self::bool($obj['is_voided'] ?? false),
            refunded: self::bool($obj['is_refunded'] ?? false),
            errorOccurred: self::bool($obj['error_occured'] ?? false),
            hasParentTransaction: self::bool($obj['has_parent_transaction'] ?? false),
            isAuth: self::bool($obj['is_auth'] ?? false),
            isCapture: self::bool($obj['is_capture'] ?? false),
            sourceType: isset($source['type']) ? (string) $source['type'] : null,
            raw: $payload,
            parentTransactionId: isset($obj['parent_transaction']) && is_scalar($obj['parent_transaction']) && (string) $obj['parent_transaction'] !== '' ? (string) $obj['parent_transaction'] : null,
        );
    }

    public function refund(Payment $payment, int $amountMinor): GatewayRefundResult
    {
        return $this->reverse(config('paymob.refund_path'), ['transaction_id' => $this->parentTransaction($payment), 'amount_cents' => $amountMinor], $payment);
    }

    public function void(Payment $payment): GatewayRefundResult
    {
        return $this->reverse(config('paymob.void_path'), ['transaction_id' => $this->parentTransaction($payment)], $payment);
    }

    private function parentTransaction(Payment $payment): string
    {
        $id = (string) $payment->gateway_transaction_id;

        if ($id === '') {
            throw new GatewayException('The payment has no gateway transaction to reverse.');
        }

        return $id;
    }

    /**
     * POST to the refund/void endpoint. UNVERIFIED against the Paymob sandbox: the path, the auth header scheme and the
     * response shape come from config/paymob.php and the public docs (see docs/architecture/PAYMENTS.md). A 2xx answer
     * only means the request was accepted; the refund is confirmed solely by the signed child-transaction callback.
     *
     * @param  array<string, mixed>  $body
     */
    private function reverse(mixed $path, array $body, Payment $payment): GatewayRefundResult
    {
        if (! $this->isConfigured() || ! is_string($path) || $path === '') {
            throw new GatewayException('The payment gateway is not configured for refunds.');
        }

        $scheme = trim((string) config('paymob.refund_auth_scheme', 'Token'));
        $key = (string) config('paymob.refund_auth_key') !== '' ? (string) config('paymob.refund_auth_key') : (string) config('paymob.secret_key');
        $headers = ['Authorization' => ($scheme === '' ? '' : $scheme.' ').$key];

        try {
            $response = Http::withHeaders($headers)->acceptJson()->asJson()
                ->timeout((int) config('paymob.timeout', 15))
                ->post(config('paymob.base_url').'/'.ltrim($path, '/'), $body);
        } catch (Throwable) {
            throw new GatewayAmbiguousException('The payment gateway could not be reached.');
        }

        if ($response->serverError()) {
            // The provider may have processed it before failing: unknown outcome.
            Log::warning('Paymob reversal answered with a server error.', ['status' => $response->status(), 'payment_id' => $payment->id]);

            throw new GatewayAmbiguousException('The payment gateway failed while processing the request.');
        }

        $json = $response->json();
        $success = is_array($json) ? ($json['success'] ?? true) : false;

        if (! $response->successful() || ! is_array($json) || $success === false || $success === 'false') {
            Log::warning('Paymob reversal was refused.', ['status' => $response->status(), 'payment_id' => $payment->id]);

            throw new GatewayException('The payment gateway refused the request.');
        }

        $id = $json['id'] ?? null;

        return new GatewayRefundResult(is_scalar($id) && (string) $id !== '' ? substr((string) $id, 0, 64) : null, [
            'http_status' => $response->status(),
            'transaction_id' => is_scalar($id) ? substr((string) $id, 0, 64) : null,
            'success' => true,
            'pending' => self::bool($json['pending'] ?? false),
            'is_refunded' => self::bool($json['is_refunded'] ?? false),
            'is_voided' => self::bool($json['is_voided'] ?? false),
        ]);
    }

    /**
     * HMAC-SHA512 (lower-case hex) over the concatenated callback fields. Booleans are "true"/"false", null or missing
     * fields are empty strings. Public so tests can sign fixtures.
     *
     * @param  array<string, mixed>  $payload
     */
    public static function computeHmac(array $payload, string $secret): string
    {
        $concatenated = '';

        foreach (self::HMAC_FIELDS as $path) {
            $concatenated .= self::stringify(data_get($payload, $path));
        }

        return hash_hmac('sha512', $concatenated, $secret);
    }

    private static function stringify(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value === null, is_array($value) => '',
            default => (string) $value,
        };
    }

    private static function bool(mixed $value): bool
    {
        return $value === true || $value === 'true' || $value === 1 || $value === '1';
    }

    private function filled(string $key): bool
    {
        $value = config('paymob.'.$key);

        return is_string($value) ? trim($value) !== '' : ($value !== null && $value !== '');
    }

    private function clean(string $value): string
    {
        return trim((string) preg_replace('/[\p{Cc}\p{Cf}\s]+/u', ' ', $value));
    }
}
