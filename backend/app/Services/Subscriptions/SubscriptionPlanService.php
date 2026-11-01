<?php

namespace App\Services\Subscriptions;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\SubscriptionAccountType;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Super-admin plan management. Plans are never deleted. Editing a plan never touches existing
 * subscriptions because those hold their own immutable snapshot.
 */
class SubscriptionPlanService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /** @param array{account_type?: string, is_active?: bool} $filters */
    public function adminQuery(array $filters = []): Builder
    {
        return SubscriptionPlan::query()
            ->when(isset($filters['account_type']), fn (Builder $q) => $q->where('account_type', $filters['account_type']))
            ->when(array_key_exists('is_active', $filters), fn (Builder $q) => $q->where('is_active', (bool) $filters['is_active']))
            ->orderBy('account_type')
            ->orderBy('name_normalized')
            ->orderBy('id');
    }

    /** Active plans a user of the given account type may buy. Other account types are never visible. */
    public function availableFor(SubscriptionAccountType $accountType): Builder
    {
        return SubscriptionPlan::query()
            ->where('account_type', $accountType->value)
            ->where('is_active', true)
            ->orderBy('price_minor')
            ->orderBy('id');
    }

    /** @param array<string, mixed> $data */
    public function create(User $actor, array $data): SubscriptionPlan
    {
        return DB::transaction(function () use ($actor, $data): SubscriptionPlan {
            $this->assertNameAvailable((string) $data['account_type'], (string) $data['name']);

            $plan = new SubscriptionPlan;
            $plan->fill($data);
            $plan->account_type = $data['account_type'];
            $plan->is_active = (bool) ($data['is_active'] ?? true);
            $plan->currency = $data['currency'] ?? config('subscriptions.default_currency', 'EGP');
            $plan->created_by = $actor->id;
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

            $locked->fill($data);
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

    public function setActive(User $actor, SubscriptionPlan $plan, bool $active): SubscriptionPlan
    {
        return DB::transaction(function () use ($actor, $plan, $active): SubscriptionPlan {
            $locked = SubscriptionPlan::query()->lockForUpdate()->findOrFail($plan->id);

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

    private function assertNameAvailable(string $accountType, string $name, ?int $ignoreId = null): void
    {
        $exists = SubscriptionPlan::query()
            ->where('account_type', $accountType)
            ->where('name_normalized', mb_strtolower(trim($name)))
            ->when($ignoreId !== null, fn (Builder $q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => 'A plan with this name already exists for this account type.']);
        }
    }

    /** @return array<string, mixed> IDs and enum values only. */
    private function metadata(SubscriptionPlan $plan): array
    {
        return [
            'plan_id' => $plan->id,
            'account_type' => $plan->account_type->value,
            'duration_unit' => $plan->duration_unit->value,
            'duration_value' => $plan->duration_value,
            'price_minor' => $plan->price_minor,
            'currency' => $plan->currency,
            'is_active' => $plan->is_active,
        ];
    }
}
