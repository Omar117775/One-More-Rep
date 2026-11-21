<?php

namespace Tests\Concerns;

use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

/** Checkout + signed-callback helpers shared by the Paymob retry, refund and cancel tests. Requires FakesPaymob. */
trait PaymobPaymentFlows
{
    protected function checkoutFor(User $user, SubscriptionPlan $plan, array $extra = []): Payment
    {
        Sanctum::actingAs($user);

        $id = $this->postJson('/api/v1/checkout', $extra + [
            'plan_id' => $plan->id,
            'method' => 'card',
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->json('data.payment_id');

        return Payment::query()->findOrFail($id);
    }

    /** A pending checkout paid through the signed callback. */
    protected function paidCheckout(User $user, SubscriptionPlan $plan, array $extra = []): Payment
    {
        $payment = $this->checkoutFor($user, $plan, $extra);
        $this->postPaymobWebhook($this->paymobPayload($payment))->assertOk()->assertJsonPath('outcome', 'applied');

        return $payment->refresh();
    }

    /** The child-transaction callback Paymob sends once a refund / void was executed. */
    protected function reversalPayload(Payment $payment, int $amountMinor, int $id, string $kind = 'refund', array $overrides = []): array
    {
        return $this->paymobPayload($payment, array_replace_recursive([
            'id' => $id,
            'amount_cents' => $amountMinor,
            'is_refunded' => $kind === 'refund',
            'is_voided' => $kind === 'void',
            'has_parent_transaction' => true,
            'parent_transaction' => $payment->gateway_transaction_id,
            'is_standalone_payment' => false,
        ], $overrides));
    }

    /** @var (callable(): mixed)|null swap it in a test to change the provider answer (a response or a thrown exception) */
    protected $reversalResponder = null;

    private bool $reversalRegistered = false;

    /** Fake the provider refund / void endpoints (accepted, with the given transaction id). */
    protected function fakePaymobReversal(?string $id = null, array $extra = []): void
    {
        $this->reversalResponder = fn () => Http::response(array_filter(['id' => $id], fn ($v) => $v !== null) + ['success' => true, 'pending' => false] + $extra, 200);

        if (! $this->reversalRegistered) {
            $this->reversalRegistered = true;
            Http::fake(['paymob.test/api/acceptance/void_refund/*' => fn () => ($this->reversalResponder)()]);
        }
    }
}
