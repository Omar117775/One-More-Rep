<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Mock\MockPaymentGateway;
use App\Services\Payments\Mock\MockPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Test-mode completion of the caller's OWN pending mock payment. 404 when the bound gateway is not the mock gateway. */
class MockPaymentController extends Controller
{
    public function complete(Request $request, PaymentGateway $gateway, MockPaymentService $mock, int $payment): JsonResponse
    {
        abort_unless($gateway->name() === MockPaymentGateway::NAME, 404);

        $data = $request->validate(['outcome' => ['required', 'string', Rule::in([MockPaymentService::SUCCESS, MockPaymentService::DECLINE])]]);

        $model = Payment::query()->where('user_id', $request->user()->id)->where('gateway', MockPaymentGateway::NAME)->findOrFail($payment);

        $done = $mock->complete($model, $data['outcome'], MockPaymentService::VIA_API);
        $done->load(['receipt:id,payment_id,number', 'relationship.coach.coachProfile', 'refunds']);

        return (new PaymentResource($done))->response()->header('Cache-Control', 'no-store');
    }
}
