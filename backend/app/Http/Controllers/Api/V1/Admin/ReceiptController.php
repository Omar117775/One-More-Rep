<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Resources\ReceiptResource;
use App\Models\Receipt;
use App\Services\Payments\ReceiptService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReceiptController extends Controller
{
    public function __construct(private readonly ReceiptService $receipts) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Receipt::class);

        $filters = $request->validate([
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'year' => ['sometimes', 'integer', 'min:2000', 'max:9999'],
            'voided' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        if (array_key_exists('voided', $filters)) {
            $filters['voided'] = $request->boolean('voided');
        }

        $page = $this->receipts->query($filters)->with('lines')->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return ReceiptResource::collection($page)->response();
    }

    public function show(int $receipt): JsonResponse
    {
        $model = Receipt::query()->with(['lines', 'void', 'payment.relationship.coach.coachProfile', 'payment.refunds'])->findOrFail($receipt);
        $this->authorize('view', $model);

        return (new ReceiptResource($model))->response();
    }

    public function void(ReasonRequest $request, int $receipt): JsonResponse
    {
        $model = Receipt::query()->findOrFail($receipt);
        $this->authorize('void', $model);

        $this->receipts->void($request->user(), $model, $request->validated()['reason']);

        return (new ReceiptResource($model->load(['lines', 'void'])))->response();
    }
}
