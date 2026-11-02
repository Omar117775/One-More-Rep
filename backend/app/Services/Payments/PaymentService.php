<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionSource;
use App\Models\ActivationCode;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Money;
use App\Support\Payments\PriceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Manual payments (PRODUCT_DECISIONS_R1 #10, #12, I-1, I-2, I-3). Prices, discounts and the final
 * amount are always computed here from the plan and discount rows; the only client-supplied amount
 * is the amount the payer reports having sent. A payment is never proof of payment until a super
 * admin approves it.
 */
class PaymentService
{
    public const EVIDENCE_DISK = 'local';

    public const EVIDENCE_DIR = 'payment-evidence';

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SubscriptionService $subscriptions,
        private readonly DiscountService $discounts,
        private readonly ReceiptService $receipts,
        private readonly ActivationCodeService $activationCodes,
    ) {}

    /** Reference compared case-, space- and punctuation-insensitively so trivial variants collide. */
    public static function normalizeReference(string $reference): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $reference) ?? '');
    }

    /**
     * @param  array<string, mixed>  $data  plan_id, discount_id?, method?, payer_identifier?, transaction_reference?, amount?, transaction_date?
     */
    public function submit(User $user, array $data, ?UploadedFile $evidence = null): Payment
    {
        $accountType = $this->subscriptions->accountTypeFor($user);

        if ($accountType === null || ($user->isCoach() && $user->isTrainee())) {
            throw ValidationException::withMessages(['plan_id' => 'This account cannot purchase a subscription.']);
        }

        $storedPath = null;

        try {
            return DB::transaction(function () use ($user, $data, $evidence, $accountType, &$storedPath): Payment {
                User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

                $plan = SubscriptionPlan::query()->find($data['plan_id']);

                if ($plan === null || ! $plan->is_active || $plan->account_type !== $accountType) {
                    throw ValidationException::withMessages(['plan_id' => 'This plan is not available for your account type.']);
                }

                $discount = null;
                if (! empty($data['discount_id'])) {
                    if ($accountType !== SubscriptionAccountType::TRAINEE) {
                        throw ValidationException::withMessages(['discount_id' => 'Discounts are only available to trainees.']);
                    }
                    $discount = $this->discounts->lockEligible($user, (int) $data['discount_id'], $plan);
                }

                ['discount_minor' => $discountMinor, 'final_minor' => $finalMinor] = PriceCalculator::quote($plan->price_minor, $discount);

                if (Payment::query()->where('user_id', $user->id)->where('plan_id', $plan->id)->where('status', PaymentStatus::SUBMITTED->value)->exists()) {
                    throw ValidationException::withMessages(['plan_id' => 'You already have a pending payment for this plan.']);
                }

                $payment = new Payment;
                $payment->user_id = $user->id;
                $payment->account_type = $accountType;
                $payment->plan_id = $plan->id;
                $payment->plan_name = $plan->name;
                $payment->duration_unit = $plan->duration_unit->value;
                $payment->duration_value = $plan->duration_value;
                $payment->price_minor = $plan->price_minor;
                $payment->currency = $plan->currency;
                $payment->discount_minor = $discountMinor;
                $payment->final_minor = $finalMinor;
                $payment->status = PaymentStatus::SUBMITTED;
                $payment->submitted_at = now();

                if ($discount !== null) {
                    $payment->discount_id = $discount->id;
                    $payment->discount_type = $discount->type->value;
                    $payment->discount_amount_minor = $discount->amount_minor;
                    $payment->discount_percent_bp = $discount->percent_bp;
                }

                // I-2: nothing to verify when nothing is owed.
                if ($finalMinor > 0) {
                    $this->fillEvidenceFields($payment, $data);

                    if ($evidence !== null) {
                        $storedPath = Storage::disk(self::EVIDENCE_DISK)->putFile(self::EVIDENCE_DIR, $evidence);
                        $payment->evidence_path = $storedPath ?: null;
                        $payment->evidence_mime = $evidence->getMimeType();
                        $payment->evidence_size = $evidence->getSize();
                    }
                }

                $payment->save();

                $this->auditLogger->log($user, AuditAction::PAYMENT_SUBMITTED->value, $payment, [
                    'payment_id' => $payment->id,
                    'plan_id' => $plan->id,
                    'account_type' => $accountType->value,
                    'method' => $payment->method?->value,
                    'price_minor' => $payment->price_minor,
                    'discount_id' => $payment->discount_id,
                    'discount_minor' => $payment->discount_minor,
                    'final_minor' => $payment->final_minor,
                    'has_evidence' => $payment->evidence_path !== null,
                ]);

                return $payment;
            });
        } catch (UniqueConstraintViolationException) {
            $this->discardEvidence($storedPath);

            throw ValidationException::withMessages(['transaction_reference' => 'This payment conflicts with an existing submission.']);
        } catch (QueryException) {
            $this->discardEvidence($storedPath);
            // Never rethrow the QueryException: its message carries the SQL bindings (payer data).
            Log::error('Payment submission failed with a database error.', ['user_id' => $user->id, 'plan_id' => $data['plan_id'] ?? null]);

            throw new RuntimeException('The payment could not be saved.');
        } catch (Throwable $e) {
            $this->discardEvidence($storedPath);

            throw $e;
        }
    }

    /** @param array<string, mixed> $data */
    private function fillEvidenceFields(Payment $payment, array $data): void
    {
        $amount = Money::parseMajor((string) ($data['amount'] ?? ''));
        $method = PaymentMethod::tryFrom((string) ($data['method'] ?? ''));
        $payer = trim((string) ($data['payer_identifier'] ?? ''));
        $reference = trim((string) ($data['transaction_reference'] ?? ''));
        $normalized = self::normalizeReference($reference);

        if ($amount === null || $method === null || $payer === '' || $normalized === '' || empty($data['transaction_date'])) {
            throw ValidationException::withMessages(['method' => 'Payment details are incomplete.']);
        }

        if (Payment::query()
            ->where('transaction_reference_normalized', $normalized)
            ->whereIn('status', [PaymentStatus::SUBMITTED->value, PaymentStatus::APPROVED->value])
            ->exists()) {
            throw ValidationException::withMessages(['transaction_reference' => 'This transaction reference was already submitted.']);
        }

        $payment->method = $method;
        $payment->payer_identifier = $payer;
        $payment->transaction_reference = $reference;
        $payment->transaction_reference_normalized = $normalized;
        $payment->reported_amount_minor = $amount;
        $payment->transaction_date = $data['transaction_date'];
    }

    private function discardEvidence(?string $path): void
    {
        if ($path) {
            Storage::disk(self::EVIDENCE_DISK)->delete($path);
        }
    }

    /**
     * Approve a submitted payment: consume the discount, issue the receipt and then either issue an
     * activation code (trainee) or create the subscription directly (coach). All or nothing.
     *
     * @return array{payment: Payment, receipt: Receipt, activation_code: ?ActivationCode, activation_code_plain: ?string, subscription: ?Subscription}
     */
    public function approve(User $admin, int $paymentId, ?string $confirmedAmount): array
    {
        return DB::transaction(function () use ($admin, $paymentId, $confirmedAmount): array {
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== PaymentStatus::SUBMITTED) {
                throw new ConflictHttpException('This payment was already reviewed.');
            }

            // Under the payer's row lock: the account must still be active and hold the purchased role.
            $payer = User::query()->whereKey($payment->user_id)->lockForUpdate()->firstOrFail();

            if (! $payer->is_active || $this->subscriptions->accountTypeFor($payer) !== $payment->account_type
                || ($payer->isCoach() && $payer->isTrainee())) {
                throw new ConflictHttpException('The payer account is inactive or no longer has the purchased role. The payment stays submitted.');
            }

            if ($payment->final_minor > 0) {
                $confirmed = Money::parseMajor((string) $confirmedAmount);

                if ($confirmed === null || $confirmed !== $payment->final_minor) {
                    throw ValidationException::withMessages(['amount' => 'The confirmed amount must equal the amount due.']);
                }
            }

            $payment->status = PaymentStatus::APPROVED;
            $payment->reviewed_by = $admin->id;
            $payment->reviewed_at = now();
            $payment->save();

            if ($payment->discount_id !== null) {
                $consumed = DB::table('discounts')
                    ->where('id', $payment->discount_id)
                    ->whereNull('consumed_at')
                    ->whereNull('revoked_at')
                    ->update(['consumed_at' => now(), 'updated_at' => now()]);

                if ($consumed !== 1) {
                    throw new ConflictHttpException('The discount on this payment is no longer valid.');
                }

                $this->auditLogger->log($admin, AuditAction::DISCOUNT_CONSUMED->value, Discount::query()->findOrFail($payment->discount_id), [
                    'discount_id' => $payment->discount_id,
                    'payment_id' => $payment->id,
                ]);
            }

            $receipt = $this->receipts->issue($admin, $payment);

            $code = null;
            $plain = null;
            $subscription = null;

            if ($payment->account_type === SubscriptionAccountType::TRAINEE) {
                [$code, $plain] = $this->activationCodes->issue($admin, $payment);
            } else {
                $subscription = $this->subscriptions->createFromPayment($payment, SubscriptionSource::PAYMENT_APPROVAL);
            }

            $this->auditLogger->log($admin, AuditAction::PAYMENT_APPROVED->value, $payment, [
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
                'plan_id' => $payment->plan_id,
                'final_minor' => $payment->final_minor,
                'receipt_id' => $receipt->id,
                'activation_code_id' => $code?->id,
                'subscription_id' => $subscription?->id,
            ]);

            return [
                'payment' => $payment,
                'receipt' => $receipt,
                'activation_code' => $code,
                'activation_code_plain' => $plain,
                'subscription' => $subscription,
            ];
        });
    }

    public function reject(User $admin, int $paymentId, string $reason): Payment
    {
        return DB::transaction(function () use ($admin, $paymentId, $reason): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== PaymentStatus::SUBMITTED) {
                throw new ConflictHttpException('This payment was already reviewed.');
            }

            // Leaving "submitted" releases the discount reservation, the reference and the pending slot.
            $payment->status = PaymentStatus::REJECTED;
            $payment->reviewed_by = $admin->id;
            $payment->reviewed_at = now();
            $payment->rejection_reason = $reason;
            $payment->save();

            $this->auditLogger->log($admin, AuditAction::PAYMENT_REJECTED->value, $payment, [
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
                'discount_id' => $payment->discount_id,
                'rejection_reason' => $reason,
            ]);

            return $payment;
        });
    }

    /**
     * Stream the evidence file from the private disk. Callers must have authorized viewEvidence().
     * Served as an attachment with the stored (sniffed) content type; never a public URL.
     */
    public function evidenceResponse(Payment $payment): StreamedResponse
    {
        $disk = Storage::disk(self::EVIDENCE_DISK);

        abort_unless($payment->hasEvidence() && $disk->exists($payment->evidence_path), 404);

        return $disk->response($payment->evidence_path, 'payment-'.$payment->id.'-evidence.'.pathinfo($payment->evidence_path, PATHINFO_EXTENSION), [
            'Content-Type' => $payment->evidence_mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'attachment');
    }

    /** @param array{status?: string, method?: string, from?: string, to?: string, user_id?: int} $filters */
    public function adminQuery(array $filters = []): Builder
    {
        return Payment::query()
            ->with(['user:id,name', 'receipt:id,payment_id,number'])
            ->when(isset($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(isset($filters['method']), fn (Builder $q) => $q->where('method', $filters['method']))
            ->when(isset($filters['user_id']), fn (Builder $q) => $q->where('user_id', $filters['user_id']))
            ->when(isset($filters['from']), fn (Builder $q) => $q->where('submitted_at', '>=', CarbonImmutable::parse($filters['from'], config('app.business_timezone'))->startOfDay()))
            ->when(isset($filters['to']), fn (Builder $q) => $q->where('submitted_at', '<=', CarbonImmutable::parse($filters['to'], config('app.business_timezone'))->endOfDay()))
            ->orderByDesc('id');
    }
}
