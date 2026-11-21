<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ReasonRequest;
use App\Http\Requests\Admin\StoreDiscountVoucherRequest;
use App\Http\Requests\Admin\UpdateDiscountVoucherRequest;
use App\Http\Resources\DiscountVoucherResource;
use App\Models\DiscountVoucher;
use App\Services\Payments\DiscountVoucherService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Super admin voucher management (code-based percentage vouchers). Every write is audited in the service. */
class DiscountVoucherController extends Controller
{
    private const RELATIONS = ['trainee:id,name,email', 'plan:id,name'];

    public function __construct(private readonly DiscountVoucherService $vouchers) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', DiscountVoucher::class);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'expired', 'exhausted'])],
            'trainee_id' => ['sometimes', 'integer', 'min:1'],
            'plan_id' => ['sometimes', 'integer', 'min:1'],
            'code' => ['sometimes', 'string', 'max:32'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->vouchers->adminQuery($filters)->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return DiscountVoucherResource::collection($page)->response();
    }

    public function store(StoreDiscountVoucherRequest $request): JsonResponse
    {
        $this->authorize('create', DiscountVoucher::class);

        $voucher = $this->vouchers->create($request->user(), $request->validated());

        return (new DiscountVoucherResource($voucher->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function show(int $voucher): JsonResponse
    {
        $model = DiscountVoucher::query()->with(self::RELATIONS)->findOrFail($voucher);
        $this->authorize('view', $model);

        return (new DiscountVoucherResource($model))->response();
    }

    public function update(UpdateDiscountVoucherRequest $request, int $voucher): JsonResponse
    {
        $model = DiscountVoucher::query()->findOrFail($voucher);
        $this->authorize('update', $model);

        $updated = $this->vouchers->update($request->user(), $model, $request->validated());

        return (new DiscountVoucherResource($updated->load(self::RELATIONS)))->response();
    }

    public function activate(Request $request, int $voucher): JsonResponse
    {
        $model = DiscountVoucher::query()->findOrFail($voucher);
        $this->authorize('toggle', $model);

        return (new DiscountVoucherResource($this->vouchers->setActive($request->user(), $model, true)->load(self::RELATIONS)))->response();
    }

    public function deactivate(ReasonRequest $request, int $voucher): JsonResponse
    {
        $model = DiscountVoucher::query()->findOrFail($voucher);
        $this->authorize('toggle', $model);

        $updated = $this->vouchers->setActive($request->user(), $model, false, $request->validated()['reason']);

        return (new DiscountVoucherResource($updated->load(self::RELATIONS)))->response();
    }

    public function redemptions(Request $request, int $voucher): JsonResponse
    {
        $model = DiscountVoucher::query()->findOrFail($voucher);
        $this->authorize('view', $model);

        $request->validate(['per_page' => ['sometimes', 'integer', 'min:1', 'max:100']]);

        $page = $this->vouchers->redemptionsQuery($model)->paginate(PaginationConfig::perPage($request->integer('per_page') ?: null));

        return response()->json([
            'data' => $page->getCollection()->map(fn ($row) => [
                'id' => $row->id,
                'voucher_id' => $row->voucher_id,
                'user' => ['id' => $row->user_id, 'name' => $row->user?->name],
                'payment_id' => $row->payment_id,
                'payment_status' => $row->payment?->status?->value,
                'status' => $row->status,
                'redeemed_at' => $row->redeemed_at?->utc()->toIso8601String(),
                'released_at' => $row->released_at?->utc()->toIso8601String(),
                'created_at' => $row->created_at?->utc()->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
