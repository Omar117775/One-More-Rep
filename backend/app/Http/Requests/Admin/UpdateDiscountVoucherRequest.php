<?php

namespace App\Http\Requests\Admin;

use App\Services\Payments\DiscountVoucherService;
use Illuminate\Foundation\Http\FormRequest;

/** The code itself can never be changed. */
class UpdateDiscountVoucherRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $max = now()->addYears(10)->toDateString();

        return [
            'code' => ['prohibited'],
            'percent_bp' => ['sometimes', 'integer', 'min:'.DiscountVoucherService::MIN_PERCENT_BP, 'max:'.DiscountVoucherService::MAX_PERCENT_BP],
            'trainee_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:users,id'],
            'plan_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'exists:subscription_plans,id'],
            'max_redemptions' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'valid_from' => ['sometimes', 'nullable', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:'.$max],
            'valid_until' => ['sometimes', 'nullable', 'date', 'before_or_equal:'.$max],
        ];
    }
}
