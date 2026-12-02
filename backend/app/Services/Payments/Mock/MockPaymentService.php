<?php

namespace App\Services\Payments\Mock;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\CheckoutService;
use App\Services\Payments\DiscountVoucherService;
use App\Services\Payments\PaymentFulfilmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Completes a pending MOCK checkout (the test-mode stand-in for a verified provider confirmation). The outcome is the
 * only client input: the amount, plan and voucher are always the ones stored on the payment by CheckoutService.
 * Used by the API (POST /payments/{payment}/mock/complete) and the signed test page.
 */
class MockPaymentService
{
    public const SUCCESS = 'success';

    public const DECLINE = 'decline';

    public const VIA_API = 'api';

    public const VIA_SIGNED_PAGE = 'signed_page';

    public function __construct(
        private readonly CheckoutService $checkout,
        private readonly DiscountVoucherService $vouchers,
        private readonly PaymentFulfilmentService $fulfilment,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * success: pending -> paid, voucher redeemed, receipt and access delivered, exactly once (a repeated success on a
     * paid payment returns it unchanged). decline: stays pending (the user may try again until it expires).
     *
     * @throws ApiException 404 not a mock payment, 409 not pending / expired
     */
    public function complete(Payment $payment, string $outcome, string $via = self::VIA_API): Payment
    {
        if (! in_array($outcome, [self::SUCCESS, self::DECLINE], true)) {
            throw ValidationException::withMessages(['outcome' => __('Choose success or decline.')]);
        }

        $expired = false;

        $result = DB::transaction(function () use ($payment, $outcome, $via, &$expired): Payment {
            $locked = Payment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($locked->gateway !== MockPaymentGateway::NAME) {
                throw new ApiException(404, __('Not found.'), 'not_found');
            }

            if ($locked->status === PaymentStatus::PAID && $outcome === self::SUCCESS) {
                return $locked;
            }

            if ($locked->status !== PaymentStatus::PENDING) {
                throw new ApiException(409, __('This payment is no longer pending.'), 'payment_not_pending');
            }

            if ($locked->checkout_expires_at !== null && $locked->checkout_expires_at->isPast()) {
                $expired = true;

                return $locked;
            }

            if ($outcome === self::DECLINE) {
                $locked->failure_reason = 'last_attempt_declined';
                $locked->save();

                $this->audit($locked, 'declined', $via);

                return $locked;
            }

            $locked->status = PaymentStatus::PAID;
            $locked->paid_at = now();
            $locked->gateway_transaction_id = 'mock_txn_'.$locked->id;
            $locked->failure_reason = null;
            $locked->checkout_url = null;
            $locked->save();

            if (! $this->vouchers->redeemReserved($locked)) {
                // Should not happen (a released reservation always moves the payment out of pending under this lock);
                // recorded for manual review, the paid state is kept like a real provider's confirmed payment.
                $this->auditLogger->log(null, AuditAction::PAYMENT_VOUCHER_RESERVATION_LOST->value, $locked, [
                    'payment_id' => $locked->id,
                    'voucher_id' => $locked->voucher_id,
                    'gateway' => MockPaymentGateway::NAME,
                ]);
            }
            $this->fulfilment->fulfil($locked, false);
            $this->audit($locked, 'paid', $via);

            return $locked;
        });

        if ($expired) {
            $this->checkout->expireOne($payment->id);

            throw new ApiException(409, __('This checkout has expired. Start a new one.'), 'checkout_expired');
        }

        return $result->refresh();
    }

    /** `via` = api (the authenticated owner) or signed_page (unauthenticated signed URL: no actor is claimed). */
    private function audit(Payment $payment, string $outcome, string $via): void
    {
        $actor = $via === self::VIA_API ? User::query()->find($payment->user_id) : null;
        $action = $outcome === 'declined' ? AuditAction::PAYMENT_GATEWAY_FAILED : AuditAction::PAYMENT_GATEWAY_PAID;

        $this->auditLogger->log($actor, $action->value, $payment, [
            'via' => $via,
            'payment_id' => $payment->id,
            'target_user_id' => $payment->user_id,
            'gateway' => MockPaymentGateway::NAME,
            'outcome' => $outcome,
            'final_minor' => $payment->final_minor,
            'voucher_id' => $payment->voucher_id,
        ]);
    }
}
