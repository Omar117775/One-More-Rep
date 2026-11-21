<?php

namespace Tests\Concerns;

use App\Models\Payment;
use App\Services\Payments\Paymob\PaymobGateway;
use Illuminate\Support\Facades\Http;

/** Configures a fake Paymob account, fakes its HTTP API and builds HMAC-signed callbacks. Never touches the network. */
trait FakesPaymob
{
    protected function configurePaymob(array $overrides = []): void
    {
        config(['paymob' => array_replace(config('paymob'), [
            'base_url' => 'https://paymob.test',
            'secret_key' => 'sk_test_secret_value',
            'public_key' => 'pk_test_public_value',
            'hmac_secret' => 'hmac_test_secret_value',
            'card_integration_id' => '111111',
            'wallet_integration_id' => '222222',
            'notification_url' => 'https://api.example.test/api/v1/webhooks/paymob',
            'redirection_url' => 'https://api.example.test/payments/paymob/return',
            'checkout_ttl_minutes' => 30,
            'timeout' => 5,
        ], $overrides)]);
    }

    /** Fake the intention endpoint; every call returns a fresh id triple. */
    protected function fakePaymobIntentions(): void
    {
        $n = 0;

        Http::fake([
            'paymob.test/v1/intention/*' => function () use (&$n) {
                $n++;

                return Http::response([
                    'id' => 'int_'.$n,
                    'intention_order_id' => 7000 + $n,
                    'client_secret' => 'cs_test_'.$n,
                ], 201);
            },
        ]);
    }

    /** A Paymob "transaction processed" callback body for a payment created by checkout. */
    protected function paymobPayload(Payment $payment, array $overrides = []): array
    {
        $obj = array_replace_recursive([
            'id' => 900000 + $payment->id,
            'pending' => false,
            'amount_cents' => $payment->final_minor,
            'success' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'is_refunded' => false,
            'is_3d_secure' => true,
            'integration_id' => (int) config('paymob.card_integration_id'),
            'has_parent_transaction' => false,
            'order' => ['id' => (int) $payment->gateway_order_id, 'merchant_order_id' => $payment->reference],
            'created_at' => '2026-11-19T10:00:00.000000',
            'currency' => $payment->currency,
            'error_occured' => false,
            'owner' => 4321,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
        ], $overrides);

        return ['type' => 'TRANSACTION', 'obj' => $obj];
    }

    protected function signPaymob(array $payload): string
    {
        return PaymobGateway::computeHmac($payload, (string) config('paymob.hmac_secret'));
    }

    protected function postPaymobWebhook(array $payload, ?string $hmac = null)
    {
        $hmac ??= $this->signPaymob($payload);

        return $this->postJson('/api/v1/webhooks/paymob?hmac='.$hmac, $payload);
    }
}
