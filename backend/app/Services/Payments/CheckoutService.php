<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\DiscountVoucher;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateway\GatewayException;
use App\Services\Payments\Gateway\PaymentAttempt;
use App\Services\Payments\Mock\MockPaymentGateway;
use App\Services\Subscriptions\PlanPriceResolver;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;
use App\Support\Payments\PriceCalculator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Online checkout (docs/architecture/PAYMENTS.md). The price, the voucher and the final amount are always resolved
 * here from server data; the client sends only the plan, an optional coach relationship, an optional voucher code,
 * the payment method and an idempotency key. Nothing is delivered here for a paid checkout: delivery happens only in
 * a verified gateway callback (none exists now: online payment is not implemented). A zero-value checkout never calls the gateway.
 */
class CheckoutService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly DiscountVoucherService $vouchers,
        private readonly PaymentService $payments,
        private readonly PlanPriceResolver $prices,
        private readonly SubscriptionAccountTypeResolver $resolver,
        private readonly PaymentFulfilmentService $fulfilment,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data  plan_id, relationship_id?, service?, voucher_code?
     * @return array<string, mixed>
     */
    public function quote(User $user, array $data): array
    {
        $context = $this->context($user, $data, false);
        $payable = $context['final_minor'] > 0;

        return [
            'plan_id' => $context['plan']->id,
            'price_minor' => $context['price_minor'],
            'voucher' => $context['voucher'] === null ? null : [
                'code' => $context['voucher']->code,
                'percent_bp' => $context['voucher']->percent_bp,
            ],
            'discount_minor' => $context['discount_minor'],
            'final_minor' => $context['final_minor'],
            'currency' => $context['plan']->currency,
            'payment_required' => $payable,
            'methods' => $payable && $this->gateway->isConfigured() ? $this->gateway->availableMethods() : [],
            'test_mode' => $this->testMode(),
        ];
    }

    /**
     * Start (or replay) a checkout.
     *
     * @param  array<string, mixed>  $data  plan_id, relationship_id?, service?, voucher_code?, method?, idempotency_key
     * @return array{payment: Payment, created: bool, receipt_number: ?string}
     */
    public function checkout(User $user, array $data): array
    {
        $key = strtolower((string) $data['idempotency_key']);

        if (($existing = $this->findByKey($user, $key)) !== null) {
            return $this->replay($existing, $data);
        }

        try {
            $result = DB::transaction(fn () => $this->begin($user, $data, $key), attempts: 3);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request created the same checkout (idempotency key or the one-pending-per-purchase index).
            $existing = $this->findByKey($user, $key) ?? $this->findPending($user, (int) $data['plan_id'], $this->relationshipId($data));

            if ($existing === null) {
                throw new ApiException(409, __('The checkout could not be started. Please try again.'), 'checkout_conflict');
            }

            return $this->replay($existing, $data);
        }

        if ($result['attempt'] !== null) {
            $this->openGatewayCheckout($result['payment'], $result['attempt']);
        }

        return [
            'payment' => $result['payment']->refresh(),
            'created' => $result['created'],
            'receipt_number' => $this->receiptNumber($result['payment']),
        ];
    }

    /** Pending checkouts past their expiry become expired and give their voucher slot back. Returns how many. */
    public function expireStale(): int
    {
        $expired = 0;

        Payment::query()
            ->where('status', PaymentStatus::PENDING->value)
            ->where('checkout_expires_at', '<=', now())
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use (&$expired): void {
                $expired += $this->expireOne($id) ? 1 : 0;
            });

        return $expired;
    }

    /**
     * The owner abandons a pending online checkout (PM-08): canceled, voucher slot released, hosted-checkout URL dropped,
     * audited. Only the owner's own PENDING gateway checkout; anything else is a 409 (a paid or closed payment is final).
     * If the user nevertheless pays in the already open hosted page, the signed callback finds a closed payment: it is
     * never re-opened and is flagged payment.gateway_late_success for a manual refund.
     */
    public function cancel(User $user, int $paymentId): Payment
    {
        $payment = Payment::query()->where('user_id', $user->id)->findOrFail($paymentId);

        return DB::transaction(function () use ($payment): Payment {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->gateway === null || $locked->status !== PaymentStatus::PENDING) {
                throw new ApiException(409, __('Only a pending online checkout can be canceled.'), 'payment_not_cancelable');
            }

            $locked->status = PaymentStatus::CANCELED;
            $locked->failure_reason = 'canceled_by_user';
            $locked->checkout_url = null;
            $locked->save();

            $this->vouchers->release($locked, 'checkout_canceled');

            $this->auditLogger->log(User::query()->find($locked->user_id), AuditAction::PAYMENT_CANCELED->value, $locked, [
                'payment_id' => $locked->id,
                'target_user_id' => $locked->user_id,
                'voucher_id' => $locked->voucher_id,
            ]);

            return $locked;
        });
    }

    /** Expire one pending checkout that is past its expiry (locked, idempotent). True when it was expired here. */
    public function expireOne(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $payment = Payment::query()->lockForUpdate()->find($id);

            if ($payment === null || $payment->status !== PaymentStatus::PENDING || $payment->checkout_expires_at === null || $payment->checkout_expires_at->isFuture()) {
                return false;
            }

            $payment->status = PaymentStatus::EXPIRED;
            $payment->failure_reason = 'checkout_expired';
            // The hosted-checkout URL carries the client secret: it is dropped as soon as the checkout is closed.
            $payment->checkout_url = null;
            $payment->save();

            $this->vouchers->release($payment, 'checkout_expired');

            $this->auditLogger->log(null, AuditAction::PAYMENT_GATEWAY_EXPIRED->value, $payment, [
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
            ]);

            return true;
        });
    }

    /** @return array<string, mixed> the response body of POST /checkout */
    public function responseBody(array $result): array
    {
        /** @var Payment $payment */
        $payment = $result['payment'];

        return match ($payment->status) {
            PaymentStatus::FULLY_DISCOUNTED, PaymentStatus::PAID => [
                'status' => 'activated',
                'payment_id' => $payment->id,
                'receipt_number' => $result['receipt_number'],
            ],
            PaymentStatus::PENDING => [
                'status' => 'pending',
                'payment_id' => $payment->id,
                'checkout_url' => $payment->checkout_url,
                'test_mode' => $payment->gateway === MockPaymentGateway::NAME,
            ],
            default => [
                'status' => $payment->status->value,
                'payment_id' => $payment->id,
                'failure_reason' => $payment->failure_reason,
            ],
        };
    }

    /** True when the bound gateway is the mock gateway (no real money). */
    public function testMode(): bool
    {
        return $this->gateway->name() === MockPaymentGateway::NAME;
    }

    // -------------------------------------------------------------- private

    /** @return array{payment: Payment, created: bool, attempt: ?PaymentAttempt} */
    private function begin(User $user, array $data, string $key): array
    {
        $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

        if (! $locked->is_active || $locked->account_deleted_at !== null) {
            throw new ApiException(403, __('Account is disabled.'), 'account_disabled');
        }

        if (($existing = $this->findByKey($user, $key)) !== null) {
            $this->assertSamePurchase($existing, $data);

            return ['payment' => $this->replay($existing, $data)['payment'], 'created' => false, 'attempt' => null];
        }

        // A pending checkout for this purchase is checked BEFORE the voucher: it already holds the voucher's slot, so
        // re-validating the same code would wrongly fail (and count as a failed voucher attempt).
        $context = $this->context($user, [...$data, 'voucher_code' => null], true);

        if (($pending = $this->findPending($user, $context['plan']->id, $context['relationship']?->id)) !== null) {
            // Never hand out a checkout priced with another voucher (or none): the buyer would pay an amount they were not quoted.
            if (! $this->sameVoucherCode($pending, $data)) {
                throw new ApiException(409, __('You already have a pending checkout for this plan with a different voucher. Cancel it, then try again.'), 'pending_checkout_differs');
            }

            return ['payment' => $pending, 'created' => false, 'attempt' => null];
        }

        $context = $this->context($user, $data, true);

        if ($context['final_minor'] === 0) {
            return ['payment' => $this->activateWithoutPayment($user, $context, $key), 'created' => true, 'attempt' => null];
        }

        if (! $this->gateway->isConfigured()) {
            throw new ApiException(503, __('Online payments are not available right now.'), 'payments_unavailable');
        }

        $method = (string) ($data['method'] ?? '');

        if (! in_array($method, $this->gateway->availableMethods(), true)) {
            throw ValidationException::withMessages(['method' => __('Choose an available payment method.')]);
        }

        $payment = $this->newPayment($user, $context, $key);
        $payment->status = PaymentStatus::PENDING;
        $payment->method = PaymentMethod::from($method);
        $payment->gateway = $this->gateway->name();
        $payment->checkout_expires_at = now()->addMinutes(max(1, (int) config('payments.checkout_ttl_minutes', 30)));
        $payment->save();

        if ($context['voucher'] !== null) {
            $this->vouchers->reserve($context['voucher'], $user, $payment);
        }

        return ['payment' => $payment, 'created' => true, 'attempt' => new PaymentAttempt(
            reference: $payment->reference,
            amountMinor: $payment->final_minor,
            currency: $payment->currency,
            method: $method,
            itemName: $payment->plan_name,
            customerName: $user->name,
            customerEmail: $user->email,
            ttlSeconds: max(1, (int) config('payments.checkout_ttl_minutes', 30)) * 60,
        )];
    }

    /** @param array<string, mixed> $context */
    private function activateWithoutPayment(User $user, array $context, string $key): Payment
    {
        $payment = $this->newPayment($user, $context, $key);
        $payment->status = PaymentStatus::FULLY_DISCOUNTED;
        $payment->method = PaymentMethod::FULLY_DISCOUNTED;
        $payment->paid_at = now();
        $payment->save();

        if ($context['voucher'] !== null) {
            $this->vouchers->redeemNow($context['voucher'], $user, $payment);
        }

        $receipt = $this->fulfilment->fulfil($payment, true);

        $this->auditLogger->log($user, AuditAction::PAYMENT_ZERO_VALUE_ACTIVATED->value, $payment, [
            'payment_id' => $payment->id,
            'plan_id' => $payment->plan_id,
            'relationship_id' => $payment->relationship_id,
            'voucher_id' => $payment->voucher_id,
            'receipt_id' => $receipt->id,
            'price_minor' => $payment->price_minor,
        ]);

        return $payment;
    }

    /** @param array<string, mixed> $context */
    private function newPayment(User $user, array $context, string $key): Payment
    {
        /** @var SubscriptionPlan $plan */
        $plan = $context['plan'];
        /** @var DiscountVoucher|null $voucher */
        $voucher = $context['voucher'];
        $relationship = $context['relationship'];

        $payment = new Payment;
        $payment->user_id = $user->id;
        $payment->account_type = $context['account_type'];
        $payment->plan_id = $plan->id;
        $payment->relationship_id = $relationship?->id;
        $payment->service = $relationship !== null ? $plan->service : null;
        $payment->plan_name = $plan->name;
        $payment->duration_unit = $plan->duration_unit->value;
        $payment->duration_value = $plan->duration_value;
        $payment->price_minor = $context['price_minor'];
        $payment->currency = $plan->currency;
        $payment->discount_minor = $context['discount_minor'];
        $payment->final_minor = $context['final_minor'];
        $payment->submitted_at = now();
        $payment->reference = 'PAY-'.Str::upper(Str::random(24));
        $payment->idempotency_key = $key;

        if ($voucher !== null) {
            $payment->voucher_id = $voucher->id;
            $payment->voucher_code = $voucher->code;
            $payment->voucher_percent_bp = $voucher->percent_bp;
        }

        return $payment;
    }

    private function openGatewayCheckout(Payment $payment, PaymentAttempt $attempt): void
    {
        try {
            $checkout = $this->gateway->createCheckout($attempt);
        } catch (GatewayException) {
            DB::transaction(function () use ($payment): void {
                $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

                if ($locked->status !== PaymentStatus::PENDING) {
                    return;
                }

                $locked->status = PaymentStatus::FAILED;
                $locked->failure_reason = 'gateway_error';
                $locked->checkout_url = null;
                $locked->save();

                $this->vouchers->release($locked, 'gateway_error');

                $this->auditLogger->log(null, AuditAction::PAYMENT_GATEWAY_FAILED->value, $locked, [
                    'payment_id' => $locked->id,
                    'target_user_id' => $locked->user_id,
                    'reason' => 'gateway_error',
                ]);
            });

            throw new ApiException(502, __('The payment gateway is unavailable. Please try again.'), 'gateway_error');
        }

        DB::transaction(function () use ($payment, $checkout): void {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            // The payment may have been paid, expired or closed while the gateway call was in flight: never write a
            // checkout URL onto a payment that is no longer pending.
            if ($locked->status !== PaymentStatus::PENDING) {
                $locked->gateway_intention_id = $checkout->intentionId;
                $locked->gateway_order_id ??= $checkout->orderId;
                $locked->save();

                return;
            }

            $locked->gateway_intention_id = $checkout->intentionId;
            $locked->gateway_order_id = $checkout->orderId;
            $locked->checkout_url = $checkout->checkoutUrl;
            $locked->save();

            $this->auditLogger->log(User::query()->find($locked->user_id), AuditAction::PAYMENT_GATEWAY_CHECKOUT_CREATED->value, $locked, [
                'payment_id' => $locked->id,
                'plan_id' => $locked->plan_id,
                'relationship_id' => $locked->relationship_id,
                'method' => $locked->method?->value,
                'final_minor' => $locked->final_minor,
                'voucher_id' => $locked->voucher_id,
            ]);
        });
    }

    /**
     * Authoritative purchase resolution, shared by quote and checkout.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function context(User $user, array $data, bool $lock): array
    {
        $accountType = $this->resolver->accountTypeFor($user);

        if ($accountType === null) {
            throw ValidationException::withMessages(['plan_id' => __('This account cannot purchase a subscription.')]);
        }

        $plan = SubscriptionPlan::query()->when($lock, fn (Builder $q) => $q->lockForUpdate())->find($data['plan_id'] ?? 0);

        if ($plan === null || ! $plan->is_active || $plan->account_type !== $accountType) {
            throw ValidationException::withMessages(['plan_id' => __('This plan is not available for your account type.')]);
        }

        if (! empty($data['service']) && $plan->service?->value !== $data['service']) {
            throw ValidationException::withMessages(['service' => __('The service does not match the selected plan.')]);
        }

        $relationship = $this->payments->resolveServiceRelationship($user, $plan, $data['relationship_id'] ?? null);
        $resolved = $this->prices->resolve($plan, $relationship?->coach_id);

        if (! $resolved['is_available']) {
            throw ValidationException::withMessages(['plan_id' => __('This plan is not available for your account type.')]);
        }

        $voucher = null;
        $code = trim((string) ($data['voucher_code'] ?? ''));

        if ($code !== '') {
            $voucher = $this->vouchers->findEligible($user, $plan, $code, $lock);
        }

        $math = PriceCalculator::quoteVoucher($resolved['price_minor'], $voucher?->percent_bp);

        return [
            'account_type' => $accountType,
            'plan' => $plan,
            'relationship' => $relationship,
            'voucher' => $voucher,
            'price_minor' => $resolved['price_minor'],
            'discount_minor' => $math['discount_minor'],
            'final_minor' => $math['final_minor'],
        ];
    }

    private function findByKey(User $user, string $key): ?Payment
    {
        return Payment::query()->where('user_id', $user->id)->where('idempotency_key', $key)->first();
    }

    /** A pending checkout past its expiry is closed inline, so nobody is ever handed an expired checkout. */
    private function findPending(User $user, int $planId, ?int $relationshipId): ?Payment
    {
        $payment = Payment::query()
            ->where('user_id', $user->id)
            ->where('plan_id', $planId)
            ->where('status', PaymentStatus::PENDING->value)
            ->when($relationshipId === null, fn (Builder $q) => $q->whereNull('relationship_id'), fn (Builder $q) => $q->where('relationship_id', $relationshipId))
            ->first();

        if ($payment !== null && $this->expireOne($payment->id)) {
            return null;
        }

        return $payment;
    }

    /** @return array{payment: Payment, created: bool, receipt_number: ?string} */
    private function replay(Payment $payment, array $data): array
    {
        $this->assertSamePurchase($payment, $data);

        if ($payment->status === PaymentStatus::PENDING && $this->expireOne($payment->id)) {
            $payment = $payment->refresh();
        }

        return ['payment' => $payment, 'created' => false, 'receipt_number' => $this->receiptNumber($payment)];
    }

    /** One key is one purchase: the same key for another plan or coach is a client bug, not a replay. */
    private function assertSamePurchase(Payment $payment, array $data): void
    {
        if ($payment->plan_id !== (int) ($data['plan_id'] ?? 0) || $payment->relationship_id !== $this->relationshipId($data)
            || ! $this->sameVoucherCode($payment, $data)) {
            throw new ApiException(409, __('This idempotency key was already used for a different purchase.'), 'idempotency_key_reused');
        }
    }

    /** The request names the voucher the payment was priced with (case and spacing ignored; none means none). */
    private function sameVoucherCode(Payment $payment, array $data): bool
    {
        $raw = trim((string) ($data['voucher_code'] ?? ''));
        $requested = DiscountVoucherService::normalizeCode($raw);
        if ($raw !== '' && $requested === '') {
            return false; // Junk such as "!!!" is never "no voucher".
        }

        return DiscountVoucherService::normalizeCode((string) $payment->voucher_code) === $requested;
    }

    private function relationshipId(array $data): ?int
    {
        return isset($data['relationship_id']) && is_numeric($data['relationship_id']) ? (int) $data['relationship_id'] : null;
    }

    private function receiptNumber(Payment $payment): ?string
    {
        return Receipt::query()->where('payment_id', $payment->id)->value('number');
    }
}
