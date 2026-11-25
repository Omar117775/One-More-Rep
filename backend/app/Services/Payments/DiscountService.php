<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\DiscountType;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\Discount;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin-issued single-use trainee discounts (PRODUCT_DECISIONS_R1 #12, I-3). A discount is reserved
 * by a submitted or approved payment, consumed on approval and released on rejection.
 */
class DiscountService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SubscriptionAccountTypeResolver $resolver,
    ) {}

    /** @param array{status?: string, trainee_id?: int} $filters */
    public function adminQuery(array $filters = []): Builder
    {
        return Discount::query()
            ->with(['trainee:id,name', 'plan:id,name'])
            ->when(isset($filters['trainee_id']), fn (Builder $q) => $q->where('trainee_id', $filters['trainee_id']))
            ->when(($filters['status'] ?? null) === 'revoked', fn (Builder $q) => $q->whereNotNull('revoked_at'))
            ->when(($filters['status'] ?? null) === 'consumed', fn (Builder $q) => $q->whereNotNull('consumed_at'))
            ->when(($filters['status'] ?? null) === 'available', fn (Builder $q) => $q->whereNull('revoked_at')->whereNull('consumed_at'))
            ->orderByDesc('id');
    }

    /** Own discounts that can be used right now: not revoked, not consumed, in window, not reserved. */
    public function availableFor(User $trainee): Builder
    {
        $now = CarbonImmutable::now();

        return Discount::query()
            ->where('trainee_id', $trainee->id)
            ->whereNull('revoked_at')
            ->whereNull('consumed_at')
            ->where(fn (Builder $q) => $q->whereNull('valid_from')->orWhere('valid_from', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('valid_until')->orWhere('valid_until', '>', $now))
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')->from('payments')
                    ->whereColumn('payments.discount_id', 'discounts.id')
                    ->whereIn('payments.status', [PaymentStatus::SUBMITTED->value, PaymentStatus::APPROVED->value]);
            })
            ->orderBy('id');
    }

    /**
     * Resolve a discount for a purchase, locking it. Every failure is the same message so a trainee
     * cannot probe other users' discount ids.
     */
    public function lockEligible(User $trainee, int $discountId, SubscriptionPlan $plan): Discount
    {
        $discount = Discount::query()->whereKey($discountId)->where('trainee_id', $trainee->id)->lockForUpdate()->first();

        if ($discount === null || ! $this->isUsable($discount, $plan, CarbonImmutable::now())) {
            throw ValidationException::withMessages(['discount_id' => __('This discount cannot be applied.')]);
        }

        return $discount;
    }

    public function isUsable(Discount $discount, SubscriptionPlan $plan, CarbonImmutable $at): bool
    {
        return $discount->revoked_at === null
            && $discount->consumed_at === null
            && ($discount->valid_from === null || $discount->valid_from <= $at)
            && ($discount->valid_until === null || $discount->valid_until > $at)
            && ($discount->plan_id === null || $discount->plan_id === $plan->id)
            && ($discount->type !== DiscountType::FIXED || $discount->currency === $plan->currency)
            && ! $this->isReserved($discount);
    }

    public function isReserved(Discount $discount): bool
    {
        return Payment::query()
            ->where('discount_id', $discount->id)
            ->whereIn('status', [PaymentStatus::SUBMITTED->value, PaymentStatus::APPROVED->value])
            ->exists();
    }

    /** @param array<string, mixed> $data trainee_id, type, amount_minor|percent_bp, plan_id?, valid_from?, valid_until? */
    public function create(User $actor, array $data): Discount
    {
        $type = DiscountType::from($data['type']);

        return DB::transaction(function () use ($actor, $data, $type): Discount {
            // Q-L3: every check runs under the trainee's row lock; failures are validation errors, never 404s.
            $trainee = User::query()->whereKey((int) $data['trainee_id'])->lockForUpdate()->first();

            if ($trainee === null || $this->resolver->accountTypeFor($trainee) !== SubscriptionAccountType::TRAINEE) {
                throw ValidationException::withMessages(['trainee_id' => __('Discounts can only be issued to trainees.')]);
            }

            $plan = null;
            if (! empty($data['plan_id'])) {
                $plan = SubscriptionPlan::query()->find((int) $data['plan_id']);

                if ($plan === null || $plan->account_type !== SubscriptionAccountType::TRAINEE) {
                    throw ValidationException::withMessages(['plan_id' => __('A discount can only be restricted to a trainee plan.')]);
                }
            }

            $discount = new Discount;
            $discount->trainee_id = $trainee->id;
            $discount->type = $type;
            $discount->amount_minor = $type === DiscountType::FIXED ? $data['amount_minor'] : null;
            $discount->currency = $type === DiscountType::FIXED ? ($data['currency'] ?? config('subscriptions.default_currency')) : null;
            $discount->percent_bp = $type === DiscountType::PERCENT ? $data['percent_bp'] : null;
            $discount->plan_id = $plan?->id;
            $discount->valid_from = $data['valid_from'] ?? null;
            $discount->valid_until = $data['valid_until'] ?? null;
            $discount->created_by = $actor->id;
            $discount->save();

            $this->auditLogger->log($actor, AuditAction::DISCOUNT_CREATED->value, $discount, [
                'discount_id' => $discount->id,
                'trainee_id' => $trainee->id,
                'type' => $type->value,
                'amount_minor' => $discount->amount_minor,
                'percent_bp' => $discount->percent_bp,
                'plan_id' => $plan?->id,
            ]);

            return $discount;
        }, attempts: 3);
    }

    public function revoke(User $actor, Discount $discount, string $reason): Discount
    {
        return DB::transaction(function () use ($actor, $discount, $reason): Discount {
            $locked = Discount::query()->lockForUpdate()->findOrFail($discount->id);

            if ($locked->revoked_at !== null) {
                throw ValidationException::withMessages(['discount' => __('This discount is already revoked.')]);
            }

            if ($locked->consumed_at !== null || $this->isReserved($locked)) {
                throw ValidationException::withMessages(['discount' => __('This discount is used or reserved by a payment and cannot be revoked.')]);
            }

            $locked->revoked_at = now();
            $locked->revoked_by = $actor->id;
            $locked->revoke_reason = $reason;
            $locked->save();

            $this->auditLogger->log($actor, AuditAction::DISCOUNT_REVOKED->value, $locked, [
                'discount_id' => $locked->id,
                'trainee_id' => $locked->trainee_id,
                'revoke_reason' => $reason,
            ]);

            return $locked;
        });
    }
}
