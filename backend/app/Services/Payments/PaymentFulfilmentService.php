<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\EntitlementSource;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionSource;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\User;
use App\Services\Activation\ActivationService;
use App\Services\Audit\AuditLogger;
use App\Services\Relationships\RelationshipService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What happens once a purchase is verified (gateway payment confirmed by a signed callback, or a zero-value voucher
 * checkout): issue the receipt, deliver the subscription / service entitlement directly (no activation code) and
 * activate the account. Always called inside the caller's transaction with the payment row locked.
 */
class PaymentFulfilmentService
{
    public function __construct(
        private readonly ReceiptService $receipts,
        private readonly SubscriptionService $subscriptions,
        private readonly RelationshipService $relationships,
        private readonly ActivationService $activation,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * A zero-value checkout takes nothing from the payer, so a delivery failure aborts everything (the exception
     * propagates and the surrounding transaction rolls back). A gateway payment has already taken money: the receipt
     * stays, a delivery failure is recorded in the audit log for manual remediation and the callback is still
     * acknowledged (a retry could not succeed any better).
     */
    public function fulfil(Payment $payment, bool $zeroValue): Receipt
    {
        $payer = User::query()->whereKey($payment->user_id)->lockForUpdate()->firstOrFail();
        $receipt = $this->receipts->issue($payer, $payment);

        if ($zeroValue) {
            $this->deliver($payment, $payer, true);

            return $receipt;
        }

        try {
            DB::transaction(fn () => $this->deliver($payment, $payer, false));
        } catch (Throwable $e) {
            // Class name only: messages of query exceptions carry SQL bindings.
            Log::error('Verified payment could not be delivered.', ['payment_id' => $payment->id, 'exception' => $e::class]);

            $this->auditLogger->log(null, AuditAction::PAYMENT_GATEWAY_FULFILMENT_FAILED->value, $payment, [
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
                'exception' => $e::class,
            ]);
        }

        return $receipt;
    }

    private function deliver(Payment $payment, User $payer, bool $zeroValue): void
    {
        if ($payment->isServicePayment()) {
            $this->relationships->createPurchasedService(
                $payer,
                $payment,
                $zeroValue ? EntitlementSource::ZERO_VALUE_VOUCHER : EntitlementSource::GATEWAY_PAYMENT,
            );
        } else {
            $this->subscriptions->createFromPayment(
                $payment,
                $zeroValue ? SubscriptionSource::ZERO_VALUE_VOUCHER : SubscriptionSource::GATEWAY_PAYMENT,
            );
        }

        // Only trainees are gated; a coach payment never writes an activation marker.
        if ($payment->account_type === SubscriptionAccountType::TRAINEE) {
            $this->activation->activateByPayment($payer, $payment->id);
        }
    }
}
