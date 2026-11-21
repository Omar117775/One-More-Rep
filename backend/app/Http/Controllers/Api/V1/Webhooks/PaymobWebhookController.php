<?php

namespace App\Http\Controllers\Api\V1\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\Payments\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Paymob transaction callback. No user session: authenticity is the HMAC only (checked first, in the service). */
class PaymobWebhookController extends Controller
{
    public function __construct(private readonly PaymentWebhookService $webhooks) {}

    public function __invoke(Request $request): JsonResponse
    {
        $payload = $request->json()->all();
        $hmac = (string) $request->query('hmac', '');

        $result = $this->webhooks->handle(is_array($payload) ? $payload : [], $hmac, $request->ip());

        return response()->json(['outcome' => $result['outcome']], $result['status']);
    }
}
