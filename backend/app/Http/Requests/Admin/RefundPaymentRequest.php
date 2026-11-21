<?php

namespace App\Http\Requests\Admin;

use App\Models\PaymentRefund;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Super-admin refund / void of a paid online payment. The amount is a major-unit string; a void always covers the whole payment. */
class RefundPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isSuperAdmin();
    }

    public function rules(): array
    {
        return [
            'kind' => ['sometimes', Rule::in([PaymentRefund::KIND_REFUND, PaymentRefund::KIND_VOID])],
            'amount' => [Rule::requiredIf(fn () => $this->input('kind', PaymentRefund::KIND_REFUND) === PaymentRefund::KIND_REFUND), 'nullable', 'string', 'regex:/^\d{1,13}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'min:3', 'max:1000'],
            'idempotency_key' => ['sometimes', 'nullable', 'uuid'],
        ];
    }
}
