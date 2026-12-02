<?php

namespace App\Http\Controllers\Web;

use App\Enums\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Mock\MockPaymentGateway;
use App\Services\Payments\Mock\MockPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\View\View;

/**
 * The hosted page of the MOCK gateway (test mode). No login: access is the signed, expiring URL, and it only works for
 * a pending mock payment while the bound gateway is the mock gateway. It shows the plan, the amount and the voucher
 * line only. The outcome is the only input; the amount is always the server's.
 */
class MockPaymentPageController extends Controller
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly MockPaymentService $mock,
    ) {}

    public function show(int $payment): Response
    {
        $model = $this->pending($payment);

        $expires = $this->expiry($model);

        return response()->view('payments.mock', [
            'payment' => $model,
            'successUrl' => URL::temporarySignedRoute('payments.mock.complete', $expires, ['payment' => $model->id, 'outcome' => MockPaymentService::SUCCESS]),
            'declineUrl' => URL::temporarySignedRoute('payments.mock.complete', $expires, ['payment' => $model->id, 'outcome' => MockPaymentService::DECLINE]),
        ])->header('Referrer-Policy', 'no-referrer');
    }

    public function complete(Request $request, int $payment, string $outcome): View|RedirectResponse
    {
        $model = $this->pending($payment);

        try {
            $done = $this->mock->complete($model, $outcome, MockPaymentService::VIA_SIGNED_PAGE);
        } catch (ApiException $e) {
            return view('payments.mock-result', ['ok' => false, 'message' => $e->getMessage()]);
        }

        if ($done->status === PaymentStatus::PAID) {
            return view('payments.mock-result', ['ok' => true, 'message' => __('Test payment completed. Your subscription is active.')]);
        }

        return redirect()->to(URL::temporarySignedRoute('payments.mock.show', $this->expiry($done), ['payment' => $done->id]))
            ->with('error', __('The test payment was declined. You can try again.'));
    }

    /** Signed links never outlive the checkout itself. */
    private function expiry(Payment $payment): Carbon
    {
        $byConfig = now()->addMinutes(max(1, (int) config('payments.mock_signed_url_minutes', 30)));

        return $payment->checkout_expires_at !== null && $payment->checkout_expires_at->lt($byConfig)
            ? $payment->checkout_expires_at->copy()
            : $byConfig;
    }

    private function pending(int $payment): Payment
    {
        abort_unless($this->gateway->name() === MockPaymentGateway::NAME, 404);

        $model = Payment::query()->where('gateway', MockPaymentGateway::NAME)->where('status', PaymentStatus::PENDING->value)->findOrFail($payment);

        abort_if($model->checkout_expires_at !== null && $model->checkout_expires_at->isPast(), 404);

        return $model;
    }
}
