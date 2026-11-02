<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ApprovePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    /** `amount` is the amount the admin confirmed receiving (major units); required unless the final amount is 0. */
    public function rules(): array
    {
        return [
            'amount' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'status' => ['prohibited'],
            'final_minor' => ['prohibited'],
        ];
    }
}
