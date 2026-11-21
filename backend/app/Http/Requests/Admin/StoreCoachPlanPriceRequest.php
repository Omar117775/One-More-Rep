<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** The price is given in integer minor units; the currency is always the plan's. */
class StoreCoachPlanPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'min:1'],
            'coach_id' => ['required', 'integer', 'min:1'],
            'price_minor' => ['required', 'integer', 'min:0', 'max:'.(int) config('subscriptions.max_price_minor')],
            'is_available' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],

            'currency' => ['prohibited'],
            'created_by' => ['prohibited'],
        ];
    }
}
