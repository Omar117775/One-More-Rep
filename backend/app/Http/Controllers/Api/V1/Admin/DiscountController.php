<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StoreDiscountRequest;
use App\Http\Resources\DiscountResource;
use App\Models\Discount;
use App\Services\Payments\DiscountService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DiscountController extends Controller
{
    public function __construct(private readonly DiscountService $discounts) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Discount::class);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['available', 'consumed', 'revoked'])],
            'trainee_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->discounts->adminQuery($filters)->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return DiscountResource::collection($page)->response();
    }

    public function store(StoreDiscountRequest $request): JsonResponse
    {
        $this->authorize('create', Discount::class);

        $discount = $this->discounts->create($request->user(), $request->discountData());

        return (new DiscountResource($discount))->response()->setStatusCode(201);
    }

    public function revoke(ReasonRequest $request, int $discount): JsonResponse
    {
        $model = Discount::query()->findOrFail($discount);
        $this->authorize('revoke', $model);

        return (new DiscountResource($this->discounts->revoke($request->user(), $model, $request->validated()['reason'])))->response();
    }
}
