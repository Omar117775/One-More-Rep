<?php

namespace App\Http\Requests\Admin;

use App\Services\Payments\DiscountVoucherService;
use Illuminate\Foundation\Http\FormRequest;

class StoreDiscountVoucherRequest extends FormRequest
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
            // Optional: generated when blank. Stored normalized (upper-case).
            'code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9-]{8,32}$/'],
            'percent_bp' => ['required', 'integer', 'min:'.DiscountVoucherService::MIN_PERCENT_BP, 'max:'.DiscountVoucherService::MAX_PERCENT_BP],
            'trainee_id' => ['nullable', 'integer', 'min:1', 'exists:users,id'],
            'plan_id' => ['nullable', 'integer', 'min:1', 'exists:subscription_plans,id'],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'valid_from' => ['nullable', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:'.$max],
            'valid_until' => ['nullable', 'date', 'after:valid_from', 'before_or_equal:'.$max],
        ];
    }
}
