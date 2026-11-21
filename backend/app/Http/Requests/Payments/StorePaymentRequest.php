<?php

namespace App\Http\Requests\Payments;

use App\Enums\Enums\PaymentMethod;
use App\Models\CoachTraineeRelationship;
use App\Models\Discount;
use App\Models\SubscriptionPlan;
use App\Services\Subscriptions\PlanPriceResolver;
use App\Services\Subscriptions\SubscriptionAccountTypeResolver;
use App\Support\Payments\PriceCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Payment submission. Prices, discounts and the final amount are computed by the server; the only
 * amount accepted from the client is the amount the payer reports having paid. When the server-side
 * quote is 0 (I-2) the payer evidence fields are optional and ignored.
 */
class StorePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(SubscriptionAccountTypeResolver::class)->accountTypeFor($user) !== null;
    }

    public function rules(): array
    {
        $required = Rule::requiredIf(! $this->quotesZero());
        $tz = (string) config('app.business_timezone', 'Africa/Cairo');
        $today = now($tz)->toDateString();
        $oldest = now($tz)->subDays(90)->toDateString();

        return [
            'plan_id' => ['required', 'integer', 'min:1'],
            'relationship_id' => ['nullable', 'integer', 'min:1'],
            'discount_id' => ['nullable', 'integer', 'min:1', Rule::prohibitedIf($this->user()?->isCoach() === true)],
            'method' => [$required, 'nullable', Rule::in([PaymentMethod::VODAFONE_CASH->value, PaymentMethod::BANK_TRANSFER->value])],
            'payer_identifier' => [$required, 'nullable', 'string', 'min:3', 'max:64'],
            'transaction_reference' => [$required, 'nullable', 'string', 'min:3', 'max:100'],
            'amount' => [$required, 'nullable', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'transaction_date' => [$required, 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today, 'after_or_equal:'.$oldest],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'mimetypes:image/jpeg,image/png,image/webp,application/pdf', 'max:5120'],

            'user_id' => ['prohibited'],
            'status' => ['prohibited'],
            'price_minor' => ['prohibited'],
            'discount_minor' => ['prohibited'],
            'final_minor' => ['prohibited'],
        ];
    }

    /** Best-effort pre-quote used only to decide which fields are required; the service re-validates everything. */
    private function quotesZero(): bool
    {
        $planId = $this->input('plan_id');

        if (! is_numeric($planId)) {
            return false;
        }

        $plan = SubscriptionPlan::query()->find((int) $planId);

        if ($plan === null) {
            return false;
        }

        $discount = null;
        if (is_numeric($this->input('discount_id')) && $this->user()?->isTrainee()) {
            $discount = Discount::query()->where('id', (int) $this->input('discount_id'))->where('trainee_id', $this->user()->id)->first();
        }

        $coachId = is_numeric($this->input('relationship_id'))
            ? CoachTraineeRelationship::query()->whereKey((int) $this->input('relationship_id'))->where('trainee_id', $this->user()?->id)->value('coach_id')
            : null;
        $price = app(PlanPriceResolver::class)->resolve($plan, $coachId)['price_minor'];

        return PriceCalculator::quote($price, $discount)['final_minor'] === 0;
    }
}
