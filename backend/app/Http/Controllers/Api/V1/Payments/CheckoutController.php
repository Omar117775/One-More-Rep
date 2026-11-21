<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\QuoteCheckoutRequest;
use App\Http\Requests\Payments\StoreCheckoutRequest;
use App\Models\Payment;
use App\Services\Payments\CheckoutService;
use Illuminate\Http\JsonResponse;

/**
 * Online checkout for coaches and trainees. Deliberately not behind `activated` (an unactivated trainee pays to
 * activate) nor `subscription.active` (an expired user pays to renew).
 */
class CheckoutController extends Controller
{
    public function __construct(private readonly CheckoutService $checkout) {}

    public function quote(QuoteCheckoutRequest $request): JsonResponse
    {
        $this->authorize('create', Payment::class);

        return response()->json(['data' => $this->checkout->quote($request->user(), $request->validated())]);
    }

    public function store(StoreCheckoutRequest $request): JsonResponse
    {
        $this->authorize('create', Payment::class);

        $result = $this->checkout->checkout($request->user(), $request->validated());

        return response()
            ->json(['data' => $this->checkout->responseBody($result)], $result['created'] ? 201 : 200, ['Cache-Control' => 'no-store']);
    }
}
