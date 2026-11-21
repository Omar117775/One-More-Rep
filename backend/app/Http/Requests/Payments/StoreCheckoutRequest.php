<?php

namespace App\Http\Requests\Payments;

use Illuminate\Validation\Rule;

/** Checkout input: the quote fields plus the payment method and the client's idempotency key. */
class StoreCheckoutRequest extends QuoteCheckoutRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'method' => ['nullable', 'string', Rule::in(['card', 'wallet'])],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
