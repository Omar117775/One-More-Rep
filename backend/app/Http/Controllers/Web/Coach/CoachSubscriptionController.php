<?php

namespace App\Http\Controllers\Web\Coach;

use App\Enums\Enums\PaymentStatus;
use App\Enums\Enums\SubscriptionAccountType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Payments\CheckoutService;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\PaymentService;
use App\Services\Subscriptions\SubscriptionPlanService;
use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Coach renewal page. Deliberately NOT behind `subscription.active`: an expired coach must be able to renew.
 * Renewal is an online checkout (CheckoutService: server-side price, no voucher for coaches, the
 * subscription starts only after the signed gateway callback). The manual payment form is retired (410 / flash).
 */
class CoachSubscriptionController extends Controller
{
    private const LIST_LIMIT = 20;

    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly SubscriptionPlanService $plans,
        private readonly PaymentService $payments,
        private readonly CheckoutService $checkout,
        private readonly PaymentGateway $gateway,
    ) {}

    public function show(Request $request): View
    {
        $user = $this->coach($request);

        return view('coach.subscription.index', [
            'current' => $this->subscriptions->currentAccess($user, SubscriptionAccountType::COACH),
            'hasAccess' => $this->subscriptions->hasAccess($user, SubscriptionAccountType::COACH),
            'features' => $this->subscriptions->featuresFor($user, SubscriptionAccountType::COACH),
            'history' => Subscription::query()->where('user_id', $user->id)->orderByDesc('starts_at')->orderByDesc('id')->limit(self::LIST_LIMIT)->get(),
            'plans' => $this->plans->availableFor(SubscriptionAccountType::COACH)->get(),
            'payments' => Payment::query()->with('receipt:id,payment_id,number')->where('user_id', $user->id)->orderByDesc('id')->limit(self::LIST_LIMIT)->get(),
            'methods' => $this->gateway->availableMethods(),
            'paymentsAvailable' => $this->gateway->isConfigured(),
            'testMode' => $this->checkout->testMode(),
        ]);
    }

    public function storePayment(StorePaymentRequest $request): RedirectResponse
    {
        $this->coach($request);
        $this->authorize('create', Payment::class);

        $this->payments->submit($request->user(), $request->validated(), $request->file('evidence'));

        return redirect()->route('coach.subscription')->with('success', __('Your payment was submitted. A super admin will review it; your subscription starts once it is approved.'));
    }

    /** Create the checkout (coaches pay full price: no voucher) and hand the browser to the hosted page. */
    public function checkout(Request $request): RedirectResponse
    {
        $user = $this->coach($request);
        $this->authorize('create', Payment::class);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'min:1'],
            'method' => ['required', Rule::in(['card', 'wallet'])],
            'idempotency_key' => ['required', 'uuid'],
        ]);

        try {
            $result = $this->checkout->checkout($user, $data);
        } catch (ApiException $e) {
            return redirect()->route('coach.subscription')->with('error', $e->getStatusCode() === 503
                ? __('Online payments are not available right now. Please try again later.')
                : $e->getMessage());
        }

        $payment = $result['payment'];

        if ($payment->status === PaymentStatus::PENDING) {
            return redirect()->route('coach.subscription.checkout.continue', $payment->id);
        }

        return redirect()->route('coach.subscription')->with(
            $payment->status === PaymentStatus::PAID || $payment->status === PaymentStatus::FULLY_DISCOUNTED ? 'success' : 'error',
            $payment->status === PaymentStatus::PAID || $payment->status === PaymentStatus::FULLY_DISCOUNTED ? __('Your subscription is active.') : __('This checkout is closed. Start a new payment.'),
        );
    }

    /** GET hand-over to the hosted page: a redirect after a GET is not blocked by the form-action CSP. Own pending payments only. */
    public function continueCheckout(Request $request, int $payment): RedirectResponse
    {
        $user = $this->coach($request);
        $model = Payment::query()->where('user_id', $user->id)->findOrFail($payment);

        if ($model->status !== PaymentStatus::PENDING || $model->checkout_url === null || ($model->checkout_expires_at !== null && $model->checkout_expires_at->isPast())) {
            return redirect()->route('coach.subscription')->with('error', __('This checkout is no longer open. Start a new payment.'));
        }

        return redirect()->away($model->checkout_url);
    }

    /** Abandon the coach's own pending checkout (PM-08): canceled, nothing is delivered, nothing is charged. */
    public function cancelCheckout(Request $request, int $payment): RedirectResponse
    {
        $user = $this->coach($request);

        try {
            $this->checkout->cancel($user, $payment);
        } catch (ApiException $e) {
            return redirect()->route('coach.subscription')->with('error', $e->getMessage());
        }

        return redirect()->route('coach.subscription')->with('success', __('The pending checkout was canceled.'));
    }

    private function coach(Request $request): User
    {
        $user = $request->user();
        abort_unless($this->subscriptions->accountTypeFor($user) === SubscriptionAccountType::COACH, 403);

        return $user;
    }
}
