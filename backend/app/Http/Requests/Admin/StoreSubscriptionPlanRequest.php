<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionDurationUnit;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSubscriptionPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    /** The web form posts a major-unit decimal `price`; it is converted here to price_minor. */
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
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'account_type' => ['required', Rule::enum(SubscriptionAccountType::class)],
            'service' => ['nullable', Rule::enum(CoachService::class)],
            'duration_unit' => ['required', Rule::enum(SubscriptionDurationUnit::class)],
            'duration_value' => ['required', 'integer', 'min:1', 'max:3650'],
            'price_minor' => ['required', 'integer', 'min:0', 'max:'.config('subscriptions.max_price_minor')],
            'currency' => ['sometimes', Rule::in(config('subscriptions.currencies'))],
            'is_active' => ['sometimes', 'boolean'],
            'includes_workout' => ['sometimes', 'boolean'],
            'includes_nutrition' => ['sometimes', 'boolean'],
            'payment_instructions' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'price' => ['sometimes', 'string', 'max:20'],

            'created_by' => ['prohibited'],
            'updated_by' => ['prohibited'],
            'id' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $this->validateDurationBounds($validator);

            if ($this->filled('service') && $this->input('account_type') !== 'trainee') {
                $validator->errors()->add('service', __('A coaching service plan must be a trainee plan.'));
            }
        }];
    }

    private function validateDurationBounds(Validator $validator): void
    {
        $unit = SubscriptionDurationUnit::tryFrom((string) $this->input('duration_unit'));
        $value = $this->input('duration_value');

        if ($unit !== null && is_numeric($value) && (int) $value > $unit->maxValue()) {
            $validator->errors()->add('duration_value', __('Duration must not exceed :maxValue :unit.', ['maxValue' => $unit->maxValue(), 'unit' => $unit->value]));
        }
    }

    /** @return array<string, mixed> */
    public function planData(): array
    {
        return collect($this->validated())->except('price')->all();
    }
}
