<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Http\Resources\ReceiptResource;
use App\Models\Receipt;
use App\Services\Payments\ReceiptService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Own receipts only; other users' receipts are not found (404). */
class ReceiptController extends Controller
{
    public function __construct(private readonly ReceiptService $receipts) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = $this->receipts->query(['user_id' => $request->user()->id])
            ->with('lines')
            ->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return ReceiptResource::collection($page)->response();
    }

    public function show(Request $request, int $receipt): JsonResponse
    {
        $model = Receipt::query()->with(['lines', 'void', 'payment.relationship.coach.coachProfile', 'payment.refunds'])->where('user_id', $request->user()->id)->findOrFail($receipt);
        $this->authorize('view', $model);

        return (new ReceiptResource($model))->response();
    }
}
