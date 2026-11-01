<?php

namespace Tests\Concerns;

use App\Enums\Enums\SubscriptionSource;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Test-only helper that writes subscription rows directly (no audit rows, no admin needed), so
 * tests of protected features can start from a known access state.
 */
trait CreatesSubscriptions
{
    public function makePlan(string $accountType, array $overrides = []): SubscriptionPlan
    {
        $name = $overrides['name'] ?? 'Test '.$accountType.' plan';
        for ($n = 2; SubscriptionPlan::query()->where('account_type', $accountType)->where('name_normalized', mb_strtolower($name))->exists(); $n++) {
            $name = ($overrides['name'] ?? 'Test '.$accountType.' plan').' #'.$n;
        }

        $plan = new SubscriptionPlan;
        $plan->fill(array_merge([
            'name' => $name,
            'description' => null,
            'duration_unit' => 'months',
            'duration_value' => 1,
            'price_minor' => 65000,
            'currency' => 'EGP',
        ], array_intersect_key($overrides, array_flip(['description', 'duration_unit', 'duration_value', 'price_minor', 'currency']))));
        $plan->account_type = $accountType;
        $plan->is_active = $overrides['is_active'] ?? true;
        $plan->created_by = $overrides['created_by'] ?? User::query()->orderBy('id')->value('id');
        $plan->save();

        return $plan;
    }

    /**
     * @param  string  $state  active | expired | scheduled | canceled
     */
    public function giveSubscription(User $user, string $state = 'active', ?CarbonInterface $startsAt = null, int $days = 30): Subscription
    {
        $type = $user->isCoach() ? 'coach' : 'trainee';
        $plan = SubscriptionPlan::query()->where('account_type', $type)->where('name', 'Test '.$type.' plan')->first()
            ?? $this->makePlan($type, ['created_by' => $user->id]);

        $now = CarbonImmutable::now();
        $start = $startsAt ? CarbonImmutable::instance($startsAt) : match ($state) {
            'expired', 'canceled' => $now->subDays($days + 5),
            'scheduled' => $now->addDays(5),
            default => $now->subDay(),
        };
        $end = $state === 'expired' ? $start->addDays($days) : $start->addDays($days);
        if ($state === 'canceled') {
            $start = $now->subDays(2);
            $end = $now->addDays($days);
        }

        $sub = new Subscription;
        $sub->user_id = $user->id;
        $sub->account_type = $type;
        $sub->plan_id = $plan->id;
        $sub->plan_name = $plan->name;
        $sub->plan_account_type = $type;
        $sub->duration_unit = $plan->duration_unit;
        $sub->duration_value = $plan->duration_value;
        $sub->price_minor = $plan->price_minor;
        $sub->currency = $plan->currency;
        $sub->status = $state === 'expired' ? 'expired' : $state;
        $sub->starts_at = $start;
        $sub->ends_at = $end;
        $sub->source = SubscriptionSource::ADMIN_GRANT;
        $sub->granted_by = $user->id;
        $sub->grant_reason = 'test fixture';
        if ($state === 'canceled') {
            $sub->canceled_at = $now;
            $sub->canceled_by = $user->id;
            $sub->cancel_reason = 'test fixture';
        }
        $sub->save();

        return $sub;
    }

    /** Make the user's access lapse: every subscription they hold ends in the past. */
    public function expireSubscriptions(User $user): void
    {
        Subscription::query()->where('user_id', $user->id)->update([
            'status' => 'expired',
            'starts_at' => now()->subDays(60),
            'ends_at' => now()->subDays(30),
        ]);
    }
}
