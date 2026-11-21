<?php

namespace Tests\Unit;

use App\Services\Payments\Gateway\InvalidWebhookSignature;
use App\Services\Payments\Paymob\PaymobGateway;
use Tests\TestCase;

class PaymobHmacTest extends TestCase
{
    private const SECRET = 'unit_test_hmac_secret';

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return ['type' => 'TRANSACTION', 'obj' => [
            'amount_cents' => 40000,
            'created_at' => '2026-11-19T10:00:00.000000',
            'currency' => 'EGP',
            'error_occured' => false,
            'has_parent_transaction' => false,
            'id' => 123456,
            'integration_id' => 111111,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => ['id' => 7001, 'merchant_order_id' => 'PAY-ABCDEFGHIJKLMNOPQRSTUVWX'],
            'owner' => 99,
            'pending' => false,
            'source_data' => ['pan' => '2346', 'sub_type' => 'MasterCard', 'type' => 'card'],
            'success' => true,
        ]];
    }

    /** The documented field order, concatenated by hand: booleans true/false, no separators. */
    private function handBuilt(): string
    {
        return hash_hmac('sha512', '40000'.'2026-11-19T10:00:00.000000'.'EGP'.'false'.'false'.'123456'.'111111'.'true'.'false'.'false'.'false'.'true'.'false'.'7001'.'99'.'false'.'2346'.'MasterCard'.'card'.'true', self::SECRET);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['paymob.hmac_secret' => self::SECRET]);
    }

    public function test_computed_hmac_matches_the_hand_built_concatenation(): void
    {
        $this->assertSame($this->handBuilt(), PaymobGateway::computeHmac($this->payload(), self::SECRET));
    }

    public function test_valid_signature_is_accepted_and_parsed(): void
    {
        $event = (new PaymobGateway)->verifyWebhook($this->payload(), $this->handBuilt());

        $this->assertSame('123456', $event->transactionId);
        $this->assertSame('PAY-ABCDEFGHIJKLMNOPQRSTUVWX', $event->merchantOrderId);
        $this->assertSame(40000, $event->amountMinor);
        $this->assertSame('card', $event->method());
        $this->assertTrue($event->isPaid());
        $this->assertSame('TRANSACTION:success', $event->eventKey());
    }

    public function test_uppercase_hex_is_accepted_but_a_tampered_field_is_not(): void
    {
        $gateway = new PaymobGateway;
        $gateway->verifyWebhook($this->payload(), strtoupper($this->handBuilt()));

        $tampered = $this->payload();
        $tampered['obj']['amount_cents'] = 1;

        $this->expectException(InvalidWebhookSignature::class);
        $gateway->verifyWebhook($tampered, $this->handBuilt());
    }

    public function test_missing_signature_or_secret_or_body_is_rejected(): void
    {
        $gateway = new PaymobGateway;

        foreach ([[$this->payload(), ''], [['type' => 'TRANSACTION'], $this->handBuilt()]] as [$payload, $hmac]) {
            try {
                $gateway->verifyWebhook($payload, $hmac);
                $this->fail('Expected a rejection.');
            } catch (InvalidWebhookSignature) {
                $this->assertTrue(true);
            }
        }

        config(['paymob.hmac_secret' => '']);
        $this->expectException(InvalidWebhookSignature::class);
        $gateway->verifyWebhook($this->payload(), $this->handBuilt());
    }

    public function test_null_and_missing_fields_count_as_empty_strings(): void
    {
        $payload = $this->payload();
        unset($payload['obj']['source_data']['pan']);
        $payload['obj']['owner'] = null;

        $expected = hash_hmac('sha512', '40000'.'2026-11-19T10:00:00.000000'.'EGP'.'false'.'false'.'123456'.'111111'.'true'.'false'.'false'.'false'.'true'.'false'.'7001'.''.'false'.''.'MasterCard'.'card'.'true', self::SECRET);

        $this->assertSame($expected, PaymobGateway::computeHmac($payload, self::SECRET));
    }
}
