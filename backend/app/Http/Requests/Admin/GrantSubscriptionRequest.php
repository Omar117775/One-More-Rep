<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class GrantSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'min:1', 'exists:subscription_plans,id'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],

            'user_id' => ['prohibited'],
            'starts_at' => ['prohibited'],
            'ends_at' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }
}
