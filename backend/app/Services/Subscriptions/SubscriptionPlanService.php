<?php

namespace App\Services\Subscriptions;

use App\Enums\Enums\ActivationCodeSource;
use App\Enums\Enums\AuditAction;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use App\Models\ActivationCode;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\ActivationCodeBatchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Super-admin plan management. Plans are never deleted. Editing a plan never touches existing
 * subscriptions because those hold their own immutable snapshot.
 */
class SubscriptionPlanService
{
    /** Longest days-based platform plan (the DB allows 3650 days for coach plans). */
    public const MAX_PLATFORM_DAYS = 730;

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly ActivationCodeBatchService $batches,
    ) {}

    /** @param array{account_type?: string, service?: string, is_active?: bool} $filters */
    public function adminQuery(array $filters = []): Builder
    {
        return SubscriptionPlan::query()
            ->when(isset($filters['account_type']), fn (Builder $q) => $q->where('account_type', $filters['account_type']))
            ->when(isset($filters['service']), fn (Builder $q) => $filters['service'] === 'platform' ? $q->whereNull('service') : $q->where('service', $filters['service']))
            ->when(array_key_exists('is_active', $filters), fn (Builder $q) => $q->where('is_active', (bool) $filters['is_active']))
            ->orderBy('account_type')
            ->orderBy('name_normalized')
            ->orderBy('id');
    }

    /**
     * Active PLATFORM plans a user of the given account type may buy (service IS NULL). Coaching service
     * plans are never listed here; they are bought per coach relationship (servicePlansFor).
     */
    public function availableFor(SubscriptionAccountType $accountType): Builder
    {
        return SubscriptionPlan::query()
            ->whereNull('service')
            ->where('account_type', $accountType->value)
            ->where('is_active', true)
            ->orderBy('price_minor')
            ->orderBy('id');
    }

    /** Active service plans a trainee may buy for a live coach relationship. Plans are global per service. */
    public function servicePlansFor(): Builder
    {
        return SubscriptionPlan::query()
            ->whereNotNull('service')
            ->where('account_type', SubscriptionAccountType::TRAINEE->value)
            ->where('is_active', true)
            ->orderBy('service')
            ->orderBy('price_minor')
            ->orderBy('id');
    }

    /** Codes of this plan that have been redeemed, newest first (plan detail). */
    public function redemptionsQuery(SubscriptionPlan $plan): Builder
    {
        return ActivationCode::query()
            ->with(['user:id,name'])
            ->where('plan_id', $plan->id)
            ->where('source', ActivationCodeSource::BATCH->value)
            ->whereNotNull('redeemed_at')
            ->orderByDesc('redeemed_at')
            ->orderByDesc('id');
    }

    /** Every subscription ever created from this plan (any source), newest first (plan detail). */
    public function subscriptionHistoryQuery(SubscriptionPlan $plan): Builder
    {
        return Subscription::query()
            ->with(['user:id,name'])
            ->where('plan_id', $plan->id)
            ->orderByDesc('starts_at')
            ->orderByDesc('id');
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): SubscriptionPlan
    {
        return DB::transaction(function () use ($actor, $data): SubscriptionPlan {
            $this->assertNameAvailable((string) $data['account_type'], (string) $data['name']);

            $plan = new SubscriptionPlan;
            $plan->fill($data);
            $plan->account_type = $data['account_type'];
            $plan->service = ! empty($data['service']) ? CoachService::from($data['service']) : null;
            $plan->is_active = (bool) ($data['is_active'] ?? true);
            $plan->currency = $data['currency'] ?? config('subscriptions.default_currency', 'EGP');
            $plan->created_by = $actor->id;
            $this->applyPlatformRules($plan, $data, creating: true);
            $plan->save();

            $this->auditLogger->log($actor, AuditAction::SUBSCRIPTION_PLAN_CREATED->value, $plan, $this->metadata($plan));

            return $plan;
        });
    }

    /** account_type is immutable. @param array<string, mixed> $data */
    public function update(User $actor, SubscriptionPlan $plan, array $data): SubscriptionPlan
    {
        return DB::transaction(function () use ($actor, $plan, $data): SubscriptionPlan {
            $locked = SubscriptionPlan::query()->lockForUpdate()->findOrFail($plan->id);

            if (isset($data['name'])) {
                $this->assertNameAvailable($locked->account_type->value, (string) $data['name'], $locked->id);
            }

            if (array_key_exists('service', $data)) {
                $service = ! empty($data['service']) ? CoachService::from($data['service']) : null;

                if ($service !== $locked->service) {
                    $this->assertServiceChangeable($locked);
                    $locked->service = $service;
                }
            }

            $locked->fill(collect($data)->except('service')->all());
            $this->applyPlatformRules($locked, $data, creating: false);
            $changed = array_keys($locked->getDirty());
            $changed = array_values(array_diff($changed, ['name_normalized', 'updated_at']));

            if ($changed !== []) {
                $locked->updated_by = $actor->id;
                $locked->save();

                $this->auditLogger->log($actor, AuditAction::SUBSCRIPTION_PLAN_UPDATED->value, $locked, $this->metadata($locked) + ['changed_fields' => $changed]);
            }

            return $locked;
        });
    }

    /**
     * Deactivating a plan stops new sales and new batches only: codes already generated (and paid for) still redeem.
     * `$revokeReason` (deactivation only) additionally revokes every UNUSED batch code of the plan in the same
     * transaction.
     */
    public function setActive(User $actor, SubscriptionPlan $plan, bool $active, ?string $revokeReason = null): SubscriptionPlan
    {
        return DB::transaction(function () use ($actor, $plan, $active, $revokeReason): SubscriptionPlan {
            $locked = SubscriptionPlan::query()->lockForUpdate()->findOrFail($plan->id);

            if (! $active && $revokeReason !== null) {
                $this->batches->revokeUnusedForPlan($actor, $locked->id, $revokeReason);
            }

            if ($locked->is_active === $active) {
                return $locked;
            }

            $locked->is_active = $active;
            $locked->updated_by = $actor->id;
            $locked->save();

            $action = $active ? AuditAction::SUBSCRIPTION_PLAN_ACTIVATED : AuditAction::SUBSCRIPTION_PLAN_DEACTIVATED;
            $this->auditLogger->log($actor, $action->value, $locked, $this->metadata($locked));

            return $locked;
        });
    }

    /**
     * Rules that only apply to PLATFORM trainee plans (docs/architecture/PLAN_CODES.md decisions 1-3): at least one
     * feature is included (both when none is sent on create), and a days-based duration is 1..730. Coach and coaching
     * service plans are not feature-gated: their flags are never taken from the client.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyPlatformRules(SubscriptionPlan $plan, array $data, bool $creating): void
    {
        if (! $plan->isPlatformTraineePlan()) {
            $plan->includes_workout = $plan->getOriginal('includes_workout') ?? true;
            $plan->includes_nutrition = $plan->getOriginal('includes_nutrition') ?? true;
            $plan->payment_instructions = $plan->getOriginal('payment_instructions');

            return;
        }

        if ($creating) {
            $plan->includes_workout = (bool) ($data['includes_workout'] ?? true);
            $plan->includes_nutrition = (bool) ($data['includes_nutrition'] ?? true);
        }

        if (! $plan->includes_workout && ! $plan->includes_nutrition) {
            throw ValidationException::withMessages(['includes_workout' => __('A plan must include at least one feature (workout or nutrition).')]);
        }

        $durationTouched = $creating || array_key_exists('duration_unit', $data) || array_key_exists('duration_value', $data);

        if ($durationTouched && $plan->duration_unit === SubscriptionDurationUnit::DAYS && $plan->duration_value > self::MAX_PLATFORM_DAYS) {
            throw ValidationException::withMessages(['duration_value' => __('A days-based plan may last at most :max days.', ['max' => self::MAX_PLATFORM_DAYS])]);
        }
    }

    /**
     * A plan's kind (platform vs service) is part of what existing payments and subscriptions bought, so it
     * can only change while nothing references the plan.
     */
    private function assertServiceChangeable(SubscriptionPlan $plan): void
    {
        if (Payment::query()->where('plan_id', $plan->id)->exists()
            || Subscription::query()->where('plan_id', $plan->id)->exists()
            || ActivationCode::query()->where('plan_id', $plan->id)->exists()) {
            throw ValidationException::withMessages(['service' => __('The service of a plan that has payments, subscriptions or activation codes cannot be changed. Create a new plan instead.')]);
        }
    }

    private function assertNameAvailable(string $accountType, string $name, ?int $ignoreId = null): void
    {
        $exists = SubscriptionPlan::query()
            ->where('account_type', $accountType)
            ->where('name_normalized', mb_strtolower(trim($name)))
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => __('A plan with this name already exists for this account type.')]);
        }
    }

    /** @return array<string, mixed> IDs and enum values only. */
    private function metadata(SubscriptionPlan $plan): array
    {
        return [
            'plan_id' => $plan->id,
            'account_type' => $plan->account_type->value,
            'service' => $plan->service?->value,
            'duration_unit' => $plan->duration_unit->value,
            'duration_value' => $plan->duration_value,
            'price_minor' => $plan->price_minor,
            'currency' => $plan->currency,
            'is_active' => $plan->is_active,
            'includes_workout' => $plan->includes_workout,
            'includes_nutrition' => $plan->includes_nutrition,
            'has_payment_instructions' => $plan->payment_instructions !== null && $plan->payment_instructions !== '',
        ];
    }
}
