<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\SubscriptionDurationUnit;
use App\Models\SubscriptionPlan;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * account_type is immutable, and is_active changes only through activate/deactivate.
 * Editing a plan never changes existing subscriptions (they hold a snapshot).
 */
class UpdateSubscriptionPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('price') && ! $this->has('price_minor')) {
            $minor = is_string($this->input('price')) ? Money::parseMajor($this->input('price')) : null;
            $this->merge(['price_minor' => $minor ?? 'invalid']);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'duration_unit' => ['sometimes', Rule::enum(SubscriptionDurationUnit::class)],
            'duration_value' => ['sometimes', 'integer', 'min:1', 'max:3650'],
            'price_minor' => ['sometimes', 'integer', 'min:0', 'max:'.config('subscriptions.max_price_minor')],
            'currency' => ['sometimes', Rule::in(config('subscriptions.currencies'))],
            'price' => ['sometimes', 'string'],

            'account_type' => ['prohibited'],
            'is_active' => ['prohibited'],
            'created_by' => ['prohibited'],
            'updated_by' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $plan = $this->route('plan');
            $plan = $plan instanceof SubscriptionPlan ? $plan : SubscriptionPlan::query()->find($this->route('id'));
            $unit = SubscriptionDurationUnit::tryFrom((string) $this->input('duration_unit', $plan?->duration_unit->value));
            $value = $this->input('duration_value', $plan?->duration_value);

            if ($unit !== null && is_numeric($value) && (int) $value > $unit->maxValue()) {
                $validator->errors()->add('duration_value', "Duration must not exceed {$unit->maxValue()} {$unit->value}.");
            }
        }];
    }

    /** @return array<string, mixed> */
    public function planData(): array
    {
        return collect($this->validated())->except('price')->all();
    }
}
