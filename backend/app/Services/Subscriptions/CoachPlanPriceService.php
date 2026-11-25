<?php

namespace App\Services\Subscriptions;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\CoachPlanPrice;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Coach-specific prices for global service plans (owner decision I), Super Admin only and append-only: setting a
 * price inserts a new row and stamps the previous active one as deactivated. The currency is the plan's.
 */
class CoachPlanPriceService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function set(User $admin, SubscriptionPlan $plan, User $coach, int $priceMinor, bool $isAvailable, ?string $reason): CoachPlanPrice
    {
        if (! $admin->isSuperAdmin()) {
            abort(403);
        }

        if (! $plan->isServicePlan() || $plan->account_type !== SubscriptionAccountType::TRAINEE) {
            throw ValidationException::withMessages(['plan_id' => __('Only coaching service plans can have a coach-specific price.')]);
        }

        if ($priceMinor < 0 || $priceMinor > (int) config('subscriptions.max_price_minor')) {
            throw ValidationException::withMessages(['price_minor' => __('The price is out of range.')]);
        }

        try {
            return DB::transaction(function () use ($admin, $plan, $coach, $priceMinor, $isAvailable, $reason): CoachPlanPrice {
                $lockedCoach = User::query()->whereKey($coach->id)->lockForUpdate()->firstOrFail();

                if (! $lockedCoach->isCoach() || ! $lockedCoach->is_active) {
                    throw ValidationException::withMessages(['coach_id' => __('The selected coach is not available.')]);
                }

                $now = CarbonImmutable::now();
                $previous = CoachPlanPrice::query()->active()->where('plan_id', $plan->id)->where('coach_id', $lockedCoach->id)->lockForUpdate()->first();

                if ($previous !== null) {
                    $previous->forceFill(['deactivated_at' => $now, 'deactivated_by' => $admin->id])->save();
                }

                $row = new CoachPlanPrice;
                $row->forceFill([
                    'plan_id' => $plan->id,
                    'coach_id' => $lockedCoach->id,
                    'price_minor' => $priceMinor,
                    'is_available' => $isAvailable,
                    'created_by' => $admin->id,
                    'reason' => $reason,
                ])->save();

                $this->auditLogger->log($admin, AuditAction::COACH_PLAN_PRICE_SET->value, $row, [
                    'coach_plan_price_id' => $row->id,
                    'plan_id' => $plan->id,
                    'coach_id' => $lockedCoach->id,
                    'price_minor' => $priceMinor,
                    'previous_price_minor' => $previous?->price_minor,
                    'is_available' => $isAvailable,
                    'reason' => $reason,
                ]);

                return $row;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['plan_id' => __('The price was changed concurrently. Reload and try again.')]);
        }
    }

    /** Remove the override: the plan's own price applies again. The row stays as history. */
    public function deactivate(User $admin, CoachPlanPrice $price, ?string $reason): CoachPlanPrice
    {
        if (! $admin->isSuperAdmin()) {
            abort(403);
        }

        return DB::transaction(function () use ($admin, $price, $reason): CoachPlanPrice {
            $locked = CoachPlanPrice::query()->whereKey($price->id)->lockForUpdate()->firstOrFail();

            if ($locked->deactivated_at !== null) {
                throw ValidationException::withMessages(['price' => __('This price is already deactivated.')]);
            }

            $locked->forceFill(['deactivated_at' => CarbonImmutable::now(), 'deactivated_by' => $admin->id])->save();

            $this->auditLogger->log($admin, AuditAction::COACH_PLAN_PRICE_DEACTIVATED->value, $locked, [
                'coach_plan_price_id' => $locked->id,
                'plan_id' => $locked->plan_id,
                'coach_id' => $locked->coach_id,
                'reason' => $reason,
            ]);

            return $locked;
        }, attempts: 3);
    }

    /** @param array{coach_id?: int, plan_id?: int, active?: bool|null} $filters */
    public function adminQuery(array $filters = []): Builder
    {
        return CoachPlanPrice::query()
            ->with(['plan:id,name,service,price_minor,currency', 'coach:id,name'])
            ->when(isset($filters['coach_id']), fn (Builder $q) => $q->where('coach_id', $filters['coach_id']))
            ->when(isset($filters['plan_id']), fn (Builder $q) => $q->where('plan_id', $filters['plan_id']))
            ->when(array_key_exists('active', $filters) && $filters['active'] !== null, fn (Builder $q) => $filters['active'] ? $q->whereNull('deactivated_at') : $q->whereNotNull('deactivated_at'))
            ->orderByDesc('id');
    }
}
