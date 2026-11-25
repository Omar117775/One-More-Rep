<?php

namespace App\Http\Requests\Admin;

use App\Enums\Enums\DiscountType;
use App\Support\Money;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDiscountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        $fixed = $this->input('type') === DiscountType::FIXED->value;
        $percent = $this->input('type') === DiscountType::PERCENT->value;

        return [
            'trainee_id' => ['required', 'integer', 'min:1', 'exists:users,id'],
            'type' => ['required', Rule::enum(DiscountType::class)],
            'amount' => [Rule::requiredIf($fixed), Rule::prohibitedIf($percent), 'nullable', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'currency' => ['nullable', Rule::in(config('subscriptions.currencies'))],
            'percent_bp' => [Rule::requiredIf($percent), Rule::prohibitedIf($fixed), 'nullable', 'integer', 'min:1', 'max:'.Money::BASIS_POINTS_FULL],
            'plan_id' => ['nullable', 'integer', 'min:1', 'exists:subscription_plans,id'],
            'valid_from' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->addYears(10)->toDateString()],
            'valid_until' => ['nullable', 'date', 'after:valid_from', 'before_or_equal:'.now()->addYears(10)->toDateString()],
        ];
    }

    /** @return array<string, mixed> service input, with the fixed amount converted to minor units */
    public function discountData(): array
    {
        $data = $this->validated();

        if (($data['type'] ?? null) === DiscountType::FIXED->value) {
            $data['amount_minor'] = Money::parseMajor((string) $data['amount']);
            if ($data['amount_minor'] === null || $data['amount_minor'] < 1) {
                abort(422, __('Invalid discount amount.'));
            }
        }

        return $data;
    }
}
