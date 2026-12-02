<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentMethod;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionSource;
use App\Exceptions\ApiException;
use App\Models\ActivationCode;
use App\Models\CoachTraineeRelationship;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\ServiceEntitlement;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Relationships\RelationshipService;
use App\Services\Subscriptions\PlanPriceResolver;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Media\ImageMetadataStripper;
use App\Support\Money;
use App\Support\Payments\PriceCalculator;
use App\Support\Uploads;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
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
        private readonly RelationshipService $relationships,
        private readonly PlanPriceResolver $prices,
    ) {}

    /** Reference compared case-, space- and punctuation-insensitively so trivial variants collide. */
    public static function normalizeReference(string $reference): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $reference) ?? '');
    }

    /** Length kept of a normalized reference when a conflict suffix ("#" + 8 hex) is appended (column is 100). */
    private const REFERENCE_BASE_LENGTH = 90;

    /** Comparable base of a stored normalized reference: conflict suffix removed, bounded length. */
    public static function referenceBase(string $normalized): string
    {
        return substr(explode('#', $normalized)[0], 0, self::REFERENCE_BASE_LENGTH);
    }

    /**
     * S-M1: set `$referenceConflict` on each live (submitted/approved) payment that shares its normalized
     * reference with another live payment. One query for the whole page. Rejected payments are never flagged.
     *
     * @param  iterable<Payment>  $payments
     */
    public function markReferenceConflicts(iterable $payments): void
    {
        $bases = [];
        foreach ($payments as $payment) {
            if ($payment->transaction_reference_normalized !== null && in_array($payment->status, [PaymentStatus::SUBMITTED, PaymentStatus::APPROVED], true)) {
                $bases[self::referenceBase($payment->transaction_reference_normalized)] = true;
            }
        }

        if ($bases === []) {
            return;
        }

        /** @var array<string, list<array{id: int, approved: bool}>> $groups */
        $groups = [];
        Payment::query()
            ->whereIn('status', [PaymentStatus::SUBMITTED->value, PaymentStatus::APPROVED->value])
            ->where(function (Builder $q) use ($bases): void {
                foreach (array_keys($bases) as $base) {
                    $q->orWhere(fn (Builder $inner) => $this->whereSameReference($inner, $base));
                }
            })
            ->get(['id', 'status', 'transaction_reference_normalized'])
            ->each(function (Payment $row) use (&$groups): void {
                $groups[self::referenceBase($row->transaction_reference_normalized)][] = ['id' => $row->id, 'approved' => $row->status === PaymentStatus::APPROVED];
            });

        foreach ($payments as $payment) {
            $payment->referenceConflict = false;
            $payment->conflictsWithApprovedId = null;

            if ($payment->transaction_reference_normalized === null || ! in_array($payment->status, [PaymentStatus::SUBMITTED, PaymentStatus::APPROVED], true)) {
                continue;
            }

            $group = $groups[self::referenceBase($payment->transaction_reference_normalized)] ?? [];
            $others = array_values(array_filter($group, fn (array $row) => $row['id'] !== $payment->id));

            $payment->referenceConflict = $others !== [];
            $payment->conflictsWithApprovedId = collect($others)->firstWhere('approved', true)['id'] ?? null;
        }
    }

    /**
     * Rows whose stored normalized reference has the given base: the plain value, a conflict-suffixed value
     * ("BASE#hex"), or (for bases cut at the 90-character limit) a longer plain value. Exact match, so
     * "ABC" never matches "ABCD".
     */
    private function whereSameReference(Builder $query, string $base): Builder
    {
        $query->where('transaction_reference_normalized', $base)
            ->orWhere('transaction_reference_normalized', 'like', $base.'#%');

        if (strlen($base) === self::REFERENCE_BASE_LENGTH) {
            $query->orWhere(fn (Builder $long) => $long
                ->where('transaction_reference_normalized', 'like', $base.'%')
                ->whereRaw('length(transaction_reference_normalized) > ?', [self::REFERENCE_BASE_LENGTH])
                ->where('transaction_reference_normalized', 'not like', '%#%'));
        }

        return $query;
    }

    /** Serialise approvals that share a reference (PostgreSQL advisory lock, held until commit; no-op elsewhere). */
    private function lockReference(string $base): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['payment-reference:'.$base]);
        }
    }

    /**
     * @param  array<string, mixed>  $data  plan_id, relationship_id? (service plans only), discount_id?, method?, payer_identifier?, transaction_reference?, amount?, transaction_date?
     */
    public function submit(User $user, array $data, ?UploadedFile $evidence = null): Payment
    {
        // Evidence is a stored upload: refused (nothing saved) while uploads are disabled on this server.
        if ($evidence !== null && ! Uploads::enabled()) {
            throw ValidationException::withMessages(['evidence' => __('File uploads are temporarily disabled on this server.')]);
        }

        try {
            return $this->submitOnce($user, $data, $evidence, false);
        } catch (UniqueConstraintViolationException) {
            // Two submits raced for the same reference (or a first-writer slot). S-M1: never reject; store the
            // second one flagged as a reference conflict.
            try {
                return $this->submitOnce($user, $data, $evidence, true);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['transaction_reference' => __('This payment could not be submitted. Please try again.')]);
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function submitOnce(User $user, array $data, ?UploadedFile $evidence, bool $forceConflict): Payment
    {
        $accountType = $this->subscriptions->accountTypeFor($user);

        if ($accountType === null) {
            throw ValidationException::withMessages(['plan_id' => __('This account cannot purchase a subscription.')]);
        }

        $storedPath = null;

        try {
            return DB::transaction(function () use ($user, $data, $evidence, $accountType, $forceConflict, &$storedPath): Payment {
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

                // A deleted or disabled account (e.g. deleted while this request was in flight) can no longer submit.
                if (! $locked->is_active || $locked->account_deleted_at !== null) {
                    throw new ApiException(403, __('Account is disabled.'), 'account_disabled');
                }

                // Lock order user -> plan: a concurrent plan edit (e.g. service change) serialises with this submit.
                $plan = SubscriptionPlan::query()->lockForUpdate()->find($data['plan_id']);

                if ($plan === null || ! $plan->is_active || $plan->account_type !== $accountType) {
                    throw ValidationException::withMessages(['plan_id' => __('This plan is not available for your account type.')]);
                }

                $relationship = $this->resolveServiceRelationship($user, $plan, $data['relationship_id'] ?? null);

                $discount = null;
                if (! empty($data['discount_id'])) {
                    if ($accountType !== SubscriptionAccountType::TRAINEE) {
                        throw ValidationException::withMessages(['discount_id' => __('Discounts are only available to trainees.')]);
                    }
                    $discount = $this->discounts->lockEligible($user, (int) $data['discount_id'], $plan);
                }

                // Owner decision I: the price is resolved server-side (coach override or plan price); the client never sends one.
                $resolved = $this->prices->resolve($plan, $relationship?->coach_id);

                if (! $resolved['is_available']) {
                    throw ValidationException::withMessages(['plan_id' => __('This plan is not available for your account type.')]);
                }

                $priceMinor = $resolved['price_minor'];

                ['discount_minor' => $discountMinor, 'final_minor' => $finalMinor] = PriceCalculator::quote($priceMinor, $discount);

                if (Payment::query()
                    ->where('user_id', $user->id)
                    ->where('plan_id', $plan->id)
                    ->where('status', PaymentStatus::SUBMITTED->value)
                    ->when($relationship === null, fn (Builder $q) => $q->whereNull('relationship_id'), fn (Builder $q) => $q->where('relationship_id', $relationship->id))
                    ->exists()) {
                    throw ValidationException::withMessages(['plan_id' => __('You already have a pending payment for this plan.')]);
                }

                $payment = new Payment;
                $payment->user_id = $user->id;
                $payment->account_type = $accountType;
                $payment->plan_id = $plan->id;
                $payment->relationship_id = $relationship?->id;
                $payment->service = $relationship !== null ? $plan->service : null;
                $payment->plan_name = $plan->name;
                $payment->duration_unit = $plan->duration_unit->value;
                $payment->duration_value = $plan->duration_value;
                $payment->price_minor = $priceMinor;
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

                $conflict = false;

                // I-2: nothing to verify when nothing is owed.
                if ($finalMinor > 0) {
                    $conflict = $this->fillEvidenceFields($payment, $data, $forceConflict);

                    if ($evidence !== null) {
                        [$storedPath, $size] = $this->storeEvidence($evidence);
                        $payment->evidence_path = $storedPath ?: null;
                        $payment->evidence_mime = $evidence->getMimeType();
                        $payment->evidence_size = $size;
                    }
                }

                $payment->save();

                $this->auditLogger->log($user, AuditAction::PAYMENT_SUBMITTED->value, $payment, [
                    'payment_id' => $payment->id,
                    'plan_id' => $plan->id,
                    'relationship_id' => $payment->relationship_id,
                    'service' => $payment->service?->value,
                    'account_type' => $accountType->value,
                    'method' => $payment->method?->value,
                    'price_minor' => $payment->price_minor,
                    'discount_id' => $payment->discount_id,
                    'discount_minor' => $payment->discount_minor,
                    'final_minor' => $payment->final_minor,
                    'has_evidence' => $payment->evidence_path !== null,
                    'reference_conflict' => $conflict,
                ]);

                $payment->referenceConflict = $conflict;

                return $payment;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $e) {
            $this->discardEvidence($storedPath);

            throw $e;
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

    /**
     * A service plan needs the payer's own live relationship; a platform plan must not carry one.
     * Every "not yours / not live / not found" case returns the same message, so the response is no oracle
     * for other trainees' relationships or coaches the payer is not linked to.
     */
    public function resolveServiceRelationship(User $user, SubscriptionPlan $plan, mixed $relationshipId): ?CoachTraineeRelationship
    {
        if (! $plan->isServicePlan()) {
            if ($relationshipId !== null && $relationshipId !== '') {
                throw ValidationException::withMessages(['relationship_id' => __('A coach relationship can only be given for a coaching service plan.')]);
            }

            return null;
        }

        if (! is_numeric($relationshipId)) {
            throw ValidationException::withMessages(['relationship_id' => __('A coach relationship is required for a coaching service plan.')]);
        }

        $relationship = CoachTraineeRelationship::query()
            ->whereKey((int) $relationshipId)
            ->where('trainee_id', $user->id)
            ->active()
            ->whereHas('coach', fn (Builder $q) => $q->where('is_active', true))
            ->first();

        if ($relationship === null) {
            throw ValidationException::withMessages(['relationship_id' => __('The selected coach relationship is not available.')]);
        }

        $open = ServiceEntitlement::query()
            ->where('relationship_id', $relationship->id)
            ->where('service', $plan->service->value)
            ->whereNull('revoked_at')
            ->whereNull('ends_at')
            ->exists();

        if ($open) {
            throw ValidationException::withMessages(['plan_id' => __('You already have an open-ended :service coaching service with this coach, so there is nothing to buy.', ['service' => $plan->service->value])]);
        }

        return $relationship;
    }

    /** @param array<string, mixed> $data */
    private function fillEvidenceFields(Payment $payment, array $data, bool $forceConflict): bool
    {
        $amount = Money::parseMajor((string) ($data['amount'] ?? ''));
        $method = PaymentMethod::tryFrom((string) ($data['method'] ?? ''));
        $payer = trim((string) ($data['payer_identifier'] ?? ''));
        $reference = trim((string) ($data['transaction_reference'] ?? ''));
        $normalized = self::normalizeReference($reference);

        if ($amount === null || $method === null || $payer === '' || $normalized === '' || empty($data['transaction_date'])) {
            throw ValidationException::withMessages(['method' => __('Payment details are incomplete.')]);
        }

        // S-M1: a duplicate reference is accepted, never rejected with a distinct message (that would reveal
        // which references exist, and let a first submitter claim a stolen reference). The later payment keeps
        // its real reference text but a unique "#<hex>" suffix on the normalized copy, which both satisfies
        // payments_reference_unique and marks the pair for admin review (see markReferenceConflicts()).
        $conflict = $forceConflict || Payment::query()
            ->where(fn (Builder $q) => $this->whereSameReference($q, self::referenceBase($normalized)))
            ->whereIn('status', [PaymentStatus::SUBMITTED->value, PaymentStatus::APPROVED->value])
            ->exists();

        if ($conflict) {
            $normalized = self::referenceBase($normalized).'#'.bin2hex(random_bytes(4));
        }

        $payment->method = $method;
        $payment->payer_identifier = $payer;
        $payment->transaction_reference = $reference;
        $payment->transaction_reference_normalized = $normalized;
        $payment->reported_amount_minor = $amount;
        $payment->transaction_date = $data['transaction_date'];

        return $conflict;
    }

    /**
     * S-L6: payer screenshots carry EXIF/GPS. JPEG/PNG/WebP are rewritten without metadata before storage;
     * PDFs are stored unchanged.
     *
     * @return array{0: string|false, 1: int|null} stored path and stored size
     */
    private function storeEvidence(UploadedFile $evidence): array
    {
        $disk = Storage::disk(self::EVIDENCE_DISK);

        if (! in_array($evidence->getMimeType(), ['image/jpeg', 'image/png', 'image/webp'], true)) {
            return [$disk->putFile(self::EVIDENCE_DIR, $evidence), $evidence->getSize()];
        }

        try {
            [$bytes, $extension] = ImageMetadataStripper::strip((string) file_get_contents($evidence->getRealPath()));
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages(['evidence' => __('The evidence image could not be processed.')]);
        }

        $path = self::EVIDENCE_DIR.'/'.Str::random(40).'.'.$extension;
        $disk->put($path, $bytes);

        return [$path, strlen($bytes)];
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
    public function approve(User $admin, int $paymentId, ?string $confirmedAmount, bool $confirmConflict = false, ?string $conflictReason = null, ?string $confirmedPayerContact = null): array
    {
        return DB::transaction(function () use ($admin, $paymentId, $confirmedAmount, $confirmConflict, $conflictReason, $confirmedPayerContact): array {
            // Serialise on the reference before any row lock, so two admins cannot approve two payments for
            // one real transfer at the same time.
            $peek = Payment::query()->findOrFail($paymentId);
            $base = $peek->transaction_reference_normalized === null ? null : self::referenceBase($peek->transaction_reference_normalized);

            if ($base !== null) {
                $this->lockReference($base);
            }

            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== PaymentStatus::SUBMITTED) {
                throw new ConflictHttpException(__('This payment was already reviewed.'));
            }

            // Under the payer's row lock: the account must still be active and hold the purchased role.
            $payer = User::query()->whereKey($payment->user_id)->lockForUpdate()->firstOrFail();

            if (! $payer->is_active || $this->subscriptions->accountTypeFor($payer) !== $payment->account_type) {
                throw new ConflictHttpException(__('The payer account is inactive or no longer has the purchased role. The payment stays submitted.'));
            }

            // A service purchase needs its relationship to be the payer's, active and not ended, and a
            // stack target that is not open-ended. Refused with 409; the payment stays submitted.
            if ($payment->isServicePayment()) {
                $this->relationships->assertServicePurchasable($payment);
            }

            // S-M1: a payment sharing its reference with another live payment needs an explicit, reasoned confirmation.
            $this->markReferenceConflicts([$payment]);

            // Another payment for the same transfer is already approved: never overridable. It has to be
            // rejected, voided or refunded first.
            if ($payment->conflictsWithApprovedId !== null) {
                throw new ApiException(409, __('Another payment with this reference was already approved. Resolve that payment first.'), 'reference_already_approved');
            }

            $siblings = $base === null ? collect() : Payment::query()
                ->where('id', '!=', $payment->id)
                ->where('status', PaymentStatus::SUBMITTED->value)
                ->where(fn (Builder $q) => $this->whereSameReference($q, $base))
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            if ($payment->referenceConflict && (! $confirmConflict || trim((string) $conflictReason) === '')) {
                throw ValidationException::withMessages(['confirm_conflict' => __('Reference conflict - verify payer. Confirm with confirm_conflict=true and a conflict_reason to approve.')]);
            }

            if ($payment->final_minor > 0) {
                $confirmed = Money::parseMajor((string) $confirmedAmount);

                if ($confirmed === null || $confirmed !== $payment->final_minor) {
                    throw ValidationException::withMessages(['amount' => __('The confirmed amount must equal the amount due.')]);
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
                    throw new ConflictHttpException(__('The discount on this payment is no longer valid.'));
                }

                $this->auditLogger->log($admin, AuditAction::DISCOUNT_CONSUMED->value, Discount::query()->findOrFail($payment->discount_id), [
                    'discount_id' => $payment->discount_id,
                    'payment_id' => $payment->id,
                ]);
            }

            // Confirmed approval of a conflicting reference: the other submitted payments for the same transfer
            // are rejected through the normal path (discount reservations released, each rejection audited).
            $autoRejected = [];
            foreach ($siblings as $sibling) {
                $this->reject($admin, $sibling->id, 'Reference conflict resolved in favour of payment #'.$payment->id);
                $autoRejected[] = $sibling->id;
            }

            $receipt = $this->receipts->issue($admin, $payment);

            $code = null;
            $plain = null;
            $subscription = null;

            // Trainee purchases (platform or service) are delivered through an activation code (#13). A
            // service payment is redeemed into an entitlement and never creates a subscription.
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
                'relationship_id' => $payment->relationship_id,
                'service' => $payment->service?->value,
                'reference_conflict' => $payment->referenceConflict,
                'conflict_reason' => $payment->referenceConflict ? trim((string) $conflictReason) : null,
                'confirmed_payer_contact' => $payment->referenceConflict ? (trim((string) $confirmedPayerContact) !== '' ? trim((string) $confirmedPayerContact) : $payment->payer_identifier) : null,
                'auto_rejected_payment_ids' => $autoRejected,
            ]);

            return [
                'payment' => $payment,
                'receipt' => $receipt,
                'activation_code' => $code,
                'activation_code_plain' => $plain,
                'subscription' => $subscription,
            ];
        }, attempts: 3);
    }

    public function reject(User $admin, int $paymentId, string $reason): Payment
    {
        return DB::transaction(function () use ($admin, $paymentId, $reason): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            if ($payment->status !== PaymentStatus::SUBMITTED) {
                throw new ConflictHttpException(__('This payment was already reviewed.'));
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
        }, attempts: 3);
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

    /**
     * Approved service payments whose still-live activation code can no longer be redeemed: the relationship
     * is not active/ended, or the coach is inactive or lost the coach role. Remediation is manual (admin revokes
     * the code with a reason and records a refund per #14); nothing is moved automatically.
     */
    public function unredeemableServiceQuery(): Builder
    {
        return Payment::query()
            ->with(['user:id,name', 'receipt:id,payment_id,number', 'relationship.coach.coachProfile'])
            ->where('status', PaymentStatus::APPROVED->value)
            ->whereNotNull('relationship_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('activation_codes')
                ->whereColumn('activation_codes.payment_id', 'payments.id')
                ->whereNull('activation_codes.redeemed_at')
                ->whereNull('activation_codes.revoked_at'))
            ->whereDoesntHave('relationship', fn (Builder $r) => $r->active()
                ->whereHas('coach', fn (Builder $c) => $c->where('is_active', true)
                    ->whereHas('roles', fn (Builder $role) => $role->where('name', 'coach'))))
            ->orderByDesc('id');
    }

    /** @param array{status?: string, method?: string, from?: string, to?: string, user_id?: int} $filters */
    public function adminQuery(array $filters = []): Builder
    {
        return Payment::query()
            ->with(['user:id,name', 'receipt:id,payment_id,number', 'relationship.coach.coachProfile'])
            ->when(isset($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->when(isset($filters['method']), fn (Builder $q) => $q->where('method', $filters['method']))
            ->when(isset($filters['service']), fn (Builder $q) => $q->where('service', $filters['service']))
            ->when(isset($filters['user_id']), fn (Builder $q) => $q->where('user_id', $filters['user_id']))
            ->when(isset($filters['from']), fn (Builder $q) => $q->where('submitted_at', '>=', CarbonImmutable::parse($filters['from'], config('app.business_timezone'))->startOfDay()))
            ->when(isset($filters['to']), fn (Builder $q) => $q->where('submitted_at', '<=', CarbonImmutable::parse($filters['to'], config('app.business_timezone'))->endOfDay()))
            ->orderByDesc('id');
    }
}
