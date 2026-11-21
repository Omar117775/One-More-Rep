<?php

namespace App\Http\Requests\Payments;

use App\Enums\Enums\CoachService;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Checkout quote input. The price is never accepted from the client: only the plan, the optional coach relationship
 * and service, and an optional voucher code. Everything is resolved server-side by CheckoutService.
 */
class QuoteCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(SubscriptionAccountTypeResolver::class)->accountTypeFor($user) !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'plan_id' => ['required', 'integer', 'min:1'],
            'relationship_id' => ['nullable', 'integer', 'min:1'],
            'service' => ['nullable', 'string', Rule::enum(CoachService::class)],
            'voucher_code' => ['nullable', 'string', 'max:64'],

            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
            'price_minor' => ['prohibited'],
            'discount_minor' => ['prohibited'],
            'final_minor' => ['prohibited'],
            'percent_bp' => ['prohibited'],
        ];
    }
}
