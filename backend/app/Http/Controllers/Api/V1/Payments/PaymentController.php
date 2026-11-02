<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Resources\PaymentResource;
use App\Models\Payment;
use App\Services\Payments\PaymentService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Own payments for coaches and trainees. Deliberately not behind `subscription.active`: an expired
 * user must be able to pay to renew. Rows of other users are simply not found (404).
 */
class PaymentController extends Controller
{
    public function __construct(private readonly PaymentService $payments) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = Payment::query()
            ->with('receipt:id,payment_id,number')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return PaymentResource::collection($page)->response();
    }

    public function show(Request $request, int $payment): JsonResponse
    {
        $model = Payment::query()->with('receipt:id,payment_id,number')->where('user_id', $request->user()->id)->findOrFail($payment);
        $this->authorize('view', $model);

        return (new PaymentResource($model))->response();
    }

    public function store(StorePaymentRequest $request): JsonResponse
    {
        $this->authorize('create', Payment::class);

        $payment = $this->payments->submit($request->user(), $request->validated(), $request->file('evidence'));

        return (new PaymentResource($payment))->response()->setStatusCode(201);
    }

    public function evidence(Request $request, int $payment): StreamedResponse
    {
        $model = Payment::query()->where('user_id', $request->user()->id)->findOrFail($payment);
        $this->authorize('viewEvidence', $model);

        return $this->payments->evidenceResponse($model);
    }
}
