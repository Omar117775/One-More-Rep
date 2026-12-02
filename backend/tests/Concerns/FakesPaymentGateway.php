<?php

namespace Tests\Concerns;

use App\Enums\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Mock\MockPaymentGateway;
use App\Services\Payments\UnavailablePaymentGateway;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\FakePaymentGateway;

/** Binds the configured FakePaymentGateway test double (the real binding is UnavailablePaymentGateway). */
trait FakesPaymentGateway
{
    protected function useUnavailableGateway(): void
    {
        $this->app->bind(PaymentGateway::class, UnavailablePaymentGateway::class);
    }

    protected function useFakeGateway(): void
    {
        FakePaymentGateway::reset();
        $this->app->bind(PaymentGateway::class, FakePaymentGateway::class);
    }

    /** Bind the real MockPaymentGateway (PAYMENTS_GATEWAY=mock) for the test. */
    protected function useMockGateway(): void
    {
        config(['payments.gateway' => 'mock']);
        $this->app->bind(PaymentGateway::class, fn () => new MockPaymentGateway);
    }

    /** A paid payment: mock checkout through the API, then the owner completes it with `success`. Needs useMockGateway(). */
    protected function paidMockCheckout(User $user, SubscriptionPlan $plan, array $extra = []): Payment
    {
        $payment = $this->checkoutFor($user, $plan, $extra);

        $this->postJson("/api/v1/payments/{$payment->id}/mock/complete", ['outcome' => 'success'])->assertOk();

        return $payment->refresh();
    }

    /** A pending checkout created through the API with the fake gateway. */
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

    /** Mark a pending fake checkout as paid directly (no confirmation path exists any more; history rendering only). */
    protected function markPaidForHistory(Payment $payment): Payment
    {
        $payment->status = PaymentStatus::PAID;
        $payment->paid_at = now();
        $payment->gateway_transaction_id = 'txn_'.$payment->id;
        $payment->checkout_url = null;
        $payment->save();

        return $payment->refresh();
    }
}
