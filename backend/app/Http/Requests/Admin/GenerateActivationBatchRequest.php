<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Super admin: generate a batch of plan codes. Limits are enforced again by ActivationCodeBatchService. */
class GenerateActivationBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'min:1', 'exists:subscription_plans,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.config('activation.batch.max_quantity', 5000)],
            // Empty = the codes never expire.
            'expires_in_days' => ['nullable', 'integer', 'min:'.config('activation.batch.min_expiry_days', 1), 'max:'.config('activation.batch.max_expiry_days', 730)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
