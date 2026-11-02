<?php

namespace App\Services\Payments;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionSource;
use App\Models\ActivationCode;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Payments\ActivationCodeFormat;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Activation codes (PRODUCT_DECISIONS_R1 #13, I-1). A code is issued only when a trainee payment is
 * approved and is tied to that trainee, plan and payment. It does not pay for anything and cannot be
 * combined with a discount: the discount was already applied to the payment the code stems from.
 *
 * Only an HMAC-SHA256 of the canonical code and a 4-character prefix are stored. The plaintext is
 * returned once to the issuing admin and never persisted or logged.
 */
class ActivationCodeService
{
    public const INVALID_MESSAGE = 'The activation code is invalid or expired.';

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /**
     * Issue a code for an approved trainee payment. Call inside a transaction.
     *
     * @return array{0: ActivationCode, 1: string} the stored row and the one-time plaintext
     */
    public function issue(User $admin, Payment $payment): array
    {
        $plain = ActivationCodeFormat::generate();

        $code = new ActivationCode;
        $code->payment_id = $payment->id;
        $code->user_id = $payment->user_id;
        $code->plan_id = $payment->plan_id;
        $code->code_hash = ActivationCodeFormat::hash($plain);
        $code->prefix = ActivationCodeFormat::prefix($plain);
        $code->issued_by = $admin->id;
        $code->expires_at = CarbonImmutable::now()->addDays((int) config('activation_codes.expiry_days', 30));
        $code->save();

        $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODE_ISSUED->value, $code, [
            'activation_code_id' => $code->id,
            'payment_id' => $payment->id,
            'target_user_id' => $payment->user_id,
            'plan_id' => $payment->plan_id,
            'expires_at' => $code->expires_at->toIso8601String(),
        ]);

        return [$code, $plain];
    }

    /**
     * Redeem a code for the calling trainee. Every failure (unknown, malformed, other user's, used,
     * expired, revoked, caller not a trainee) yields the same generic 422.
     */
    public function redeem(User $user, string $input): Subscription
    {
        $canonical = ActivationCodeFormat::normalize($input);
        $subscription = null;

        if ($canonical !== null && $this->subscriptions->accountTypeFor($user) === SubscriptionAccountType::TRAINEE) {
            $hash = ActivationCodeFormat::hash($canonical);

            // A ValidationException from createFromPayment (role changed meanwhile) propagates out of the
            // closure, which rolls the claim back (code stays unredeemed); it is mapped to the generic failure.
            try {
                $subscription = DB::transaction(function () use ($user, $hash): ?Subscription {
                    $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

                    // Re-check the role under the row lock: it may have changed since the first check.
                    if ($this->subscriptions->accountTypeFor($locked) !== SubscriptionAccountType::TRAINEE) {
                        return null;
                    }

                    $now = CarbonImmutable::now();
                    $claimed = DB::table('activation_codes')
                        ->where('code_hash', $hash)
                        ->where('user_id', $user->id)
                        ->whereNull('redeemed_at')
                        ->whereNull('revoked_at')
                        ->where('expires_at', '>', $now)
                        ->update(['redeemed_at' => $now, 'updated_at' => $now]);

                    if ($claimed !== 1) {
                        return null;
                    }

                    $code = ActivationCode::query()->where('code_hash', $hash)->firstOrFail();
                    $payment = Payment::query()->findOrFail($code->payment_id);

                    $subscription = $this->subscriptions->createFromPayment($payment, SubscriptionSource::ACTIVATION_CODE);

                    DB::table('activation_codes')->where('id', $code->id)->update(['redeemed_subscription_id' => $subscription->id]);

                    $this->auditLogger->log($user, AuditAction::ACTIVATION_CODE_REDEEMED->value, $code, [
                        'activation_code_id' => $code->id,
                        'payment_id' => $payment->id,
                        'subscription_id' => $subscription->id,
                        'plan_id' => $payment->plan_id,
                    ]);

                    return $subscription;
                });
            } catch (ValidationException) {
                $subscription = null;
            }
        }

        if ($subscription === null) {
            $this->auditLogger->log($user, AuditAction::ACTIVATION_CODE_REDEEM_FAILED->value, $user, [
                'user_id' => $user->id,
            ]);

            throw ValidationException::withMessages(['code' => self::INVALID_MESSAGE]);
        }

        return $subscription;
    }

    /** Revoke an unredeemed code (admin). The payment and receipt are unaffected. */
    public function revoke(User $admin, ActivationCode $code, string $reason): ActivationCode
    {
        return DB::transaction(function () use ($admin, $code, $reason): ActivationCode {
            $locked = ActivationCode::query()->lockForUpdate()->findOrFail($code->id);
            $this->assertRevocable($locked);
            $this->markRevoked($admin, $locked, $reason);

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODE_REVOKED->value, $locked, [
                'activation_code_id' => $locked->id,
                'payment_id' => $locked->payment_id,
                'target_user_id' => $locked->user_id,
                'revoke_reason' => $reason,
            ]);

            return $locked;
        });
    }

    /**
     * Replace an unredeemed code: revoke it (if still live) and issue a new one for the same payment.
     *
     * @return array{0: ActivationCode, 1: string} the replacement and its one-time plaintext
     */
    public function reissue(User $admin, ActivationCode $code, string $reason): array
    {
        return DB::transaction(function () use ($admin, $code, $reason): array {
            $locked = ActivationCode::query()->lockForUpdate()->findOrFail($code->id);

            if ($locked->replaced_by_id !== null) {
                throw ValidationException::withMessages(['code' => 'This code was already replaced.']);
            }

            $payment = Payment::query()->lockForUpdate()->findOrFail($locked->payment_id);

            if ($payment->status !== PaymentStatus::APPROVED) {
                throw ValidationException::withMessages(['code' => 'Only approved payments can have codes.']);
            }

            if ($locked->revoked_at === null) {
                $this->assertRevocable($locked);
                $this->markRevoked($admin, $locked, $reason);
            } elseif ($locked->redeemed_at !== null) {
                throw ValidationException::withMessages(['code' => 'A redeemed code cannot be replaced.']);
            }

            [$replacement, $plain] = $this->issue($admin, $payment);

            DB::table('activation_codes')->where('id', $locked->id)->update(['replaced_by_id' => $replacement->id]);

            $this->auditLogger->log($admin, AuditAction::ACTIVATION_CODE_REISSUED->value, $replacement, [
                'activation_code_id' => $replacement->id,
                'replaced_code_id' => $locked->id,
                'payment_id' => $payment->id,
                'target_user_id' => $payment->user_id,
                'reason' => $reason,
            ]);

            return [$replacement, $plain];
        });
    }

    private function assertRevocable(ActivationCode $code): void
    {
        if ($code->redeemed_at !== null) {
            throw ValidationException::withMessages(['code' => 'A redeemed code cannot be revoked.']);
        }

        if ($code->revoked_at !== null) {
            throw ValidationException::withMessages(['code' => 'This code is already revoked.']);
        }
    }

    private function markRevoked(User $admin, ActivationCode $code, string $reason): void
    {
        $code->revoked_at = now();
        $code->revoked_by = $admin->id;
        $code->revoke_reason = $reason;
        $code->save();
    }

    /** @param array{status?: string, user_id?: int} $filters */
    public function adminQuery(array $filters = []): Builder
    {
        $now = CarbonImmutable::now();

        return ActivationCode::query()
            ->with(['user:id,name', 'plan:id,name'])
            ->when(isset($filters['user_id']), fn (Builder $q) => $q->where('user_id', $filters['user_id']))
            ->when(($filters['status'] ?? null) === 'redeemed', fn (Builder $q) => $q->whereNotNull('redeemed_at'))
            ->when(($filters['status'] ?? null) === 'revoked', fn (Builder $q) => $q->whereNotNull('revoked_at'))
            ->when(($filters['status'] ?? null) === 'expired', fn (Builder $q) => $q->whereNull('redeemed_at')->whereNull('revoked_at')->where('expires_at', '<=', $now))
            ->when(($filters['status'] ?? null) === 'active', fn (Builder $q) => $q->whereNull('redeemed_at')->whereNull('revoked_at')->where('expires_at', '>', $now))
            ->orderByDesc('id');
    }
}
