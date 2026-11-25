<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\SubscriptionAccountType;
use App\Exceptions\ApiException;
use App\Models\DiscountVoucher;
use App\Models\DiscountVoucherRedemption;
use App\Models\Payment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Code-based percentage vouchers (docs/architecture/PAYMENTS.md). Only super admins manage them; trainees only redeem.
 *
 * Redemption lifecycle: reserve (checkout started, takes a slot) -> redeem (payment verified) or release (payment
 * failed/expired, gives the slot back). `redeemed_count` counts reserved + redeemed. The slot is taken with a single
 * conditional UPDATE (redeemed_count < max_redemptions) after locking the voucher row, so two concurrent checkouts
 * can never exceed max_redemptions; the live-redemption partial unique stops one user using a voucher twice.
 */
class DiscountVoucherService
{
    public const MIN_PERCENT_BP = 1500;

    public const MAX_PERCENT_BP = 10000;

    public const INVALID_CODE = 'voucher_invalid';

    public const INVALID_MESSAGE = 'This voucher cannot be applied.';

    private const CODE_ALPHABET = '23456789ABCDEFGHJKMNPQRSTVWXYZ';

    /** Invalid-code attempts per user per hour before a 429 (a code guesser is stopped, a typo is not). */
    private const FAILED_ATTEMPTS_PER_HOUR = 20;

    /** Invalid-code attempts per client IP per hour, applied only when the failures span several accounts (guessing). */
    private const FAILED_ATTEMPTS_PER_IP_PER_HOUR = 60;

    /** The per-IP limit only bites when this many distinct accounts failed from the address (carrier NAT / shared Wi-Fi). */
    private const IP_LIMIT_MIN_DISTINCT_USERS = 3;

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SubscriptionAccountTypeResolver $resolver,
    ) {}

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', trim($code)) ?? '');
    }

    /** Hourly bucket counter of distinct accounts that failed a voucher guess from one address (PM-05). */
    public static function distinctUsersKey(string $ip): string
    {
        return 'voucher-fail-ip-users:'.$ip.':'.intdiv(now()->timestamp, 3600);
    }

    /**
     * Atomic: a per-(address, account, hour) marker is claimed with Cache::add (exactly one caller wins), and only the
     * winner increments the counter, so concurrent failures can neither lose an update (the old read-modify-write of a
     * list) nor count one account twice.
     */
    public static function countDistinctUser(string $ip, int $userId): void
    {
        $bucket = intdiv(now()->timestamp, 3600);

        if (! Cache::add('voucher-fail-ip-user:'.$ip.':'.$userId.':'.$bucket, 1, 7200)) {
            return;
        }

        $key = self::distinctUsersKey($ip);
        Cache::add($key, 0, 7200);
        Cache::increment($key);
    }

    public static function failureKey(User $user): string
    {
        return 'voucher-fail:'.$user->id;
    }

    // ---------------------------------------------------------------- admin

    /** @param array{status?: string, trainee_id?: int, plan_id?: int, code?: string} $filters */
    public function adminQuery(array $filters = []): Builder
    {
        $now = CarbonImmutable::now();

        return DiscountVoucher::query()
            ->with(['trainee:id,name,email', 'plan:id,name'])
            ->when(isset($filters['trainee_id']), fn (Builder $q) => $q->where('trainee_id', $filters['trainee_id']))
            ->when(isset($filters['plan_id']), fn (Builder $q) => $q->where('plan_id', $filters['plan_id']))
            ->when(! empty($filters['code']), fn (Builder $q) => $q->where('code', 'like', '%'.self::normalizeCode((string) $filters['code']).'%'))
            ->when(($filters['status'] ?? null) === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when(($filters['status'] ?? null) === 'expired', fn (Builder $q) => $q->whereNotNull('valid_until')->where('valid_until', '<=', $now))
            ->when(($filters['status'] ?? null) === 'exhausted', fn (Builder $q) => $q->whereColumn('redeemed_count', '>=', 'max_redemptions'))
            ->when(($filters['status'] ?? null) === 'active', fn (Builder $q) => $q->where('is_active', true)
                ->whereColumn('redeemed_count', '<', 'max_redemptions')
                ->where(fn (Builder $w) => $w->whereNull('valid_until')->orWhere('valid_until', '>', $now)))
            ->orderByDesc('id');
    }

    public function redemptionsQuery(DiscountVoucher $voucher): Builder
    {
        return DiscountVoucherRedemption::query()
            ->with(['user:id,name,email', 'payment:id,status,reference'])
            ->where('voucher_id', $voucher->id)
            ->orderByDesc('id');
    }

    /** @param array<string, mixed> $data code?, percent_bp, trainee_id?, plan_id?, max_redemptions?, valid_from?, valid_until? */
    public function create(User $actor, array $data): DiscountVoucher
    {
        return DB::transaction(function () use ($actor, $data): DiscountVoucher {
            $code = isset($data['code']) && trim((string) $data['code']) !== '' ? self::normalizeCode((string) $data['code']) : $this->generateCode();

            if (! preg_match('/^[A-Z0-9-]{8,32}$/', $code)) {
                throw ValidationException::withMessages(['code' => __('The code must be 8-32 characters: letters, digits and dashes.')]);
            }

            if (DiscountVoucher::query()->where('code', $code)->exists()) {
                throw ValidationException::withMessages(['code' => __('This voucher code is already in use.')]);
            }

            $this->assertPercent((int) $data['percent_bp']);
            [$traineeId, $planId] = $this->resolveTargets($data);
            $this->assertWindow($data['valid_from'] ?? null, $data['valid_until'] ?? null);

            $voucher = new DiscountVoucher;
            $voucher->code = $code;
            $voucher->percent_bp = (int) $data['percent_bp'];
            $voucher->trainee_id = $traineeId;
            $voucher->plan_id = $planId;
            $voucher->max_redemptions = max(1, (int) ($data['max_redemptions'] ?? 1));
            $voucher->redeemed_count = 0;
            $voucher->valid_from = $data['valid_from'] ?? null;
            $voucher->valid_until = $data['valid_until'] ?? null;
            $voucher->is_active = true;
            $voucher->created_by = $actor->id;
            $voucher->save();

            $this->auditLogger->log($actor, AuditAction::VOUCHER_CREATED->value, $voucher, $this->snapshot($voucher));

            return $voucher;
        }, attempts: 3);
    }

    /**
     * The code never changes. Value, assignee and plan are frozen once the voucher has been used or reserved.
     *
     * @param  array<string, mixed>  $data  any of percent_bp, trainee_id, plan_id, max_redemptions, valid_from, valid_until
     */
    public function update(User $actor, DiscountVoucher $voucher, array $data): DiscountVoucher
    {
        return DB::transaction(function () use ($actor, $voucher, $data): DiscountVoucher {
            $locked = DiscountVoucher::query()->lockForUpdate()->findOrFail($voucher->id);
            $before = $this->snapshot($locked);
            $used = $locked->redeemed_count > 0;

            foreach (['percent_bp', 'trainee_id', 'plan_id'] as $frozen) {
                if ($used && array_key_exists($frozen, $data) && (($data[$frozen] === '' ? null : $data[$frozen]) != $locked->{$frozen})) {
                    throw ValidationException::withMessages([$frozen => __('This voucher was already used or reserved; its value, assignee and plan can no longer change.')]);
                }
            }

            if (array_key_exists('percent_bp', $data)) {
                $this->assertPercent((int) $data['percent_bp']);
                $locked->percent_bp = (int) $data['percent_bp'];
            }

            if (array_key_exists('trainee_id', $data) || array_key_exists('plan_id', $data)) {
                [$traineeId, $planId] = $this->resolveTargets($data + ['trainee_id' => $locked->trainee_id, 'plan_id' => $locked->plan_id]);
                $locked->trainee_id = $traineeId;
                $locked->plan_id = $planId;
            }

            if (array_key_exists('max_redemptions', $data)) {
                if ((int) $data['max_redemptions'] < max(1, $locked->redeemed_count)) {
                    throw ValidationException::withMessages(['max_redemptions' => __('The limit cannot be below the number of redemptions already used or reserved.')]);
                }
                $locked->max_redemptions = (int) $data['max_redemptions'];
            }

            $from = array_key_exists('valid_from', $data) ? $data['valid_from'] : $locked->valid_from;
            $until = array_key_exists('valid_until', $data) ? $data['valid_until'] : $locked->valid_until;
            $this->assertWindow($from, $until);
            $locked->valid_from = $from;
            $locked->valid_until = $until;

            $locked->updated_by = $actor->id;
            $locked->save();

            $this->auditLogger->log($actor, AuditAction::VOUCHER_UPDATED->value, $locked, [
                'voucher_id' => $locked->id,
                'before' => $before,
                'after' => $this->snapshot($locked),
            ]);

            return $locked;
        }, attempts: 3);
    }

    public function setActive(User $actor, DiscountVoucher $voucher, bool $active, ?string $reason = null): DiscountVoucher
    {
        return DB::transaction(function () use ($actor, $voucher, $active, $reason): DiscountVoucher {
            $locked = DiscountVoucher::query()->lockForUpdate()->findOrFail($voucher->id);

            if ($locked->is_active === $active) {
                throw ValidationException::withMessages(['voucher' => $active ? __('This voucher is already active.') : __('This voucher is already deactivated.')]);
            }

            if (! $active && trim((string) $reason) === '') {
                throw ValidationException::withMessages(['reason' => __('A reason is required to deactivate a voucher.')]);
            }

            $locked->is_active = $active;
            $locked->updated_by = $actor->id;

            if ($active) {
                $locked->deactivated_at = null;
                $locked->deactivated_by = null;
                $locked->deactivation_reason = null;
            } else {
                $locked->deactivated_at = now();
                $locked->deactivated_by = $actor->id;
                $locked->deactivation_reason = trim((string) $reason);
            }

            $locked->save();

            $this->auditLogger->log($actor, ($active ? AuditAction::VOUCHER_ACTIVATED : AuditAction::VOUCHER_DEACTIVATED)->value, $locked, [
                'voucher_id' => $locked->id,
                'code' => $locked->code,
                'reason' => $active ? null : $locked->deactivation_reason,
            ]);

            return $locked;
        }, attempts: 3);
    }

    // ------------------------------------------------------------- checkout

    /**
     * Resolve a voucher for a purchase. Every failure is the same 422 (voucher_invalid), so a caller cannot tell an
     * unknown code from another trainee's, an expired one or an exhausted one. Failed attempts are rate limited.
     * With $lock the voucher row is locked FOR UPDATE (call inside the checkout transaction).
     */
    public function findEligible(User $user, SubscriptionPlan $plan, string $code, bool $lock = false): DiscountVoucher
    {
        $failKey = self::failureKey($user);
        $ipKey = 'voucher-fail-ip:'.(request()->ip() ?? 'cli');

        $ipUsersKey = self::distinctUsersKey(request()->ip() ?? 'cli');

        // One account is limited on its own; an address is only limited when several different accounts guess from it,
        // so honest users behind one carrier NAT do not lock each other out.
        if (RateLimiter::tooManyAttempts($failKey, self::FAILED_ATTEMPTS_PER_HOUR)) {
            throw new ThrottleRequestsException('Too many invalid voucher attempts.', null, ['Retry-After' => RateLimiter::availableIn($failKey)]);
        }

        if (RateLimiter::tooManyAttempts($ipKey, self::FAILED_ATTEMPTS_PER_IP_PER_HOUR) && (int) Cache::get($ipUsersKey, 0) >= self::IP_LIMIT_MIN_DISTINCT_USERS) {
            throw new ThrottleRequestsException('Too many invalid voucher attempts.', null, ['Retry-After' => RateLimiter::availableIn($ipKey)]);
        }

        $normalized = self::normalizeCode($code);
        $voucher = $normalized === '' || $this->resolver->accountTypeFor($user) !== SubscriptionAccountType::TRAINEE
            ? null
            : DiscountVoucher::query()->where('code', $normalized)->when($lock, fn (Builder $q) => $q->lockForUpdate())->first();

        if ($voucher === null || ! $this->isEligible($voucher, $user, $plan, CarbonImmutable::now())) {
            RateLimiter::hit($failKey, 3600);
            RateLimiter::hit($ipKey, 3600);
            self::countDistinctUser(request()->ip() ?? 'cli', $user->id);

            throw new ApiException(422, self::INVALID_MESSAGE, self::INVALID_CODE);
        }

        return $voucher;
    }

    public function isEligible(DiscountVoucher $voucher, User $user, SubscriptionPlan $plan, CarbonImmutable $at): bool
    {
        return $voucher->is_active
            && ($voucher->valid_from === null || $voucher->valid_from <= $at)
            && ($voucher->valid_until === null || $voucher->valid_until > $at)
            && ($voucher->trainee_id === null || $voucher->trainee_id === $user->id)
            && ($voucher->plan_id === null || $voucher->plan_id === $plan->id)
            && $voucher->redeemed_count < $voucher->max_redemptions
            && $plan->account_type === SubscriptionAccountType::TRAINEE
            && ! DiscountVoucherRedemption::query()
                ->where('voucher_id', $voucher->id)
                ->where('user_id', $user->id)
                ->whereIn('status', [DiscountVoucherRedemption::RESERVED, DiscountVoucherRedemption::REDEEMED])
                ->exists();
    }

    /** Take a slot for a started checkout. The voucher must be locked and the payment saved. */
    public function reserve(DiscountVoucher $voucher, User $user, Payment $payment): DiscountVoucherRedemption
    {
        return $this->take($voucher, $user, $payment, DiscountVoucherRedemption::RESERVED);
    }

    /** Zero-value checkout: take a slot and redeem it in one step. */
    public function redeemNow(DiscountVoucher $voucher, User $user, Payment $payment): DiscountVoucherRedemption
    {
        $redemption = $this->take($voucher, $user, $payment, DiscountVoucherRedemption::REDEEMED);
        $this->auditRedeemed($voucher, $user, $payment);

        return $redemption;
    }

    /**
     * Payment verified: reserved -> redeemed. Returns false when the reservation is gone (the caller must not fail
     * a payment that was already taken because of it). True for a payment without a voucher.
     */
    public function redeemReserved(Payment $payment): bool
    {
        if ($payment->voucher_id === null) {
            return true;
        }

        $updated = DiscountVoucherRedemption::query()
            ->where('payment_id', $payment->id)
            ->where('status', DiscountVoucherRedemption::RESERVED)
            ->update(['status' => DiscountVoucherRedemption::REDEEMED, 'redeemed_at' => now(), 'updated_at' => now()]);

        if ($updated !== 1) {
            return false;
        }

        $this->auditRedeemed(DiscountVoucher::query()->findOrFail($payment->voucher_id), User::query()->findOrFail($payment->user_id), $payment);

        return true;
    }

    /** Payment failed or expired: reserved -> released and the slot is given back. Idempotent. */
    public function release(Payment $payment, string $reason): void
    {
        if ($payment->voucher_id === null) {
            return;
        }

        $voucher = DiscountVoucher::query()->whereKey($payment->voucher_id)->lockForUpdate()->first();

        $released = DiscountVoucherRedemption::query()
            ->where('payment_id', $payment->id)
            ->where('status', DiscountVoucherRedemption::RESERVED)
            ->update(['status' => DiscountVoucherRedemption::RELEASED, 'released_at' => now(), 'updated_at' => now()]);

        if ($released !== 1 || $voucher === null) {
            return;
        }

        DB::table('discount_vouchers')->where('id', $voucher->id)->where('redeemed_count', '>', 0)->decrement('redeemed_count', 1, ['updated_at' => now()]);

        $this->auditLogger->log(null, AuditAction::VOUCHER_RELEASED->value, $voucher, [
            'voucher_id' => $voucher->id,
            'code' => $voucher->code,
            'payment_id' => $payment->id,
            'reason' => $reason,
        ]);
    }

    // -------------------------------------------------------------- private

    private function take(DiscountVoucher $voucher, User $user, Payment $payment, string $status): DiscountVoucherRedemption
    {
        $slot = DB::table('discount_vouchers')
            ->where('id', $voucher->id)
            ->whereColumn('redeemed_count', '<', 'max_redemptions')
            ->update(['redeemed_count' => DB::raw('redeemed_count + 1'), 'updated_at' => now()]);

        if ($slot !== 1) {
            throw new ApiException(422, self::INVALID_MESSAGE, self::INVALID_CODE);
        }

        $redemption = new DiscountVoucherRedemption;
        $redemption->voucher_id = $voucher->id;
        $redemption->user_id = $user->id;
        $redemption->payment_id = $payment->id;
        $redemption->status = $status;
        $redemption->redeemed_at = $status === DiscountVoucherRedemption::REDEEMED ? now() : null;
        $redemption->save();

        return $redemption;
    }

    private function auditRedeemed(DiscountVoucher $voucher, User $user, Payment $payment): void
    {
        $this->auditLogger->log($user, AuditAction::VOUCHER_REDEEMED->value, $voucher, [
            'voucher_id' => $voucher->id,
            'code' => $voucher->code,
            'payment_id' => $payment->id,
            'percent_bp' => $voucher->percent_bp,
        ]);
    }

    private function assertPercent(int $percentBp): void
    {
        if ($percentBp < self::MIN_PERCENT_BP || $percentBp > self::MAX_PERCENT_BP) {
            throw ValidationException::withMessages(['percent_bp' => __('The discount must be between 15% and 100%.')]);
        }
    }

    private function assertWindow(mixed $from, mixed $until): void
    {
        if ($from !== null && $until !== null && CarbonImmutable::parse($until)->lessThanOrEqualTo(CarbonImmutable::parse($from))) {
            throw ValidationException::withMessages(['valid_until' => __('The end of the validity window must be after its start.')]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: ?int, 1: ?int} trainee id and plan id, validated
     */
    private function resolveTargets(array $data): array
    {
        $traineeId = null;
        if (! empty($data['trainee_id'])) {
            $trainee = User::query()->find((int) $data['trainee_id']);

            if ($trainee === null || $this->resolver->accountTypeFor($trainee) !== SubscriptionAccountType::TRAINEE) {
                throw ValidationException::withMessages(['trainee_id' => __('Vouchers can only be assigned to trainees.')]);
            }
            $traineeId = $trainee->id;
        }

        $planId = null;
        if (! empty($data['plan_id'])) {
            $plan = SubscriptionPlan::query()->find((int) $data['plan_id']);

            if ($plan === null || $plan->account_type !== SubscriptionAccountType::TRAINEE) {
                throw ValidationException::withMessages(['plan_id' => __('A voucher can only be restricted to a trainee plan.')]);
            }
            $planId = $plan->id;
        }

        return [$traineeId, $planId];
    }

    private function generateCode(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $body = '';
            for ($i = 0; $i < 8; $i++) {
                $body .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
            $code = 'OMR-'.$body;

            if (! DiscountVoucher::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new ApiException(500, __('A voucher code could not be generated. Try again.'), 'code_generation_failed');
    }

    /** @return array<string, mixed> */
    private function snapshot(DiscountVoucher $voucher): array
    {
        return [
            'voucher_id' => $voucher->id,
            'code' => $voucher->code,
            'percent_bp' => $voucher->percent_bp,
            'trainee_id' => $voucher->trainee_id,
            'plan_id' => $voucher->plan_id,
            'max_redemptions' => $voucher->max_redemptions,
            'valid_from' => $voucher->valid_from?->utc()->toIso8601String(),
            'valid_until' => $voucher->valid_until?->utc()->toIso8601String(),
        ];
    }
}
