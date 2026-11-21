<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Admin-issued activation code. Prices are never accepted: the server resolves and snapshots them. */
class StoreAdminActivationCodeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*.type' => ['required', Rule::in(['platform', 'service'])],
            'items.*.plan_id' => ['required', 'integer', 'min:1'],
            'items.*.relationship_id' => ['nullable', 'integer', 'min:1', 'required_if:items.*.type,service', 'prohibited_if:items.*.type,platform'],
            'items.*.price_minor' => ['prohibited'],
            'expires_in_days' => ['required', 'integer', 'between:'.config('activation.admin_code_min_days', 1).','.config('activation.admin_code_max_days', 90)],
            'note' => ['required', 'string', 'min:3', 'max:500'],
            'activation_request_id' => ['nullable', 'integer', 'min:1'],

            'code' => ['prohibited'],
            'price_minor' => ['prohibited'],
        ];
    }
}
