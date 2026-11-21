<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateActivationBatchRequest;
use App\Http\Resources\ActivationCodeBatchResource;
use App\Models\ActivationCodeBatch;
use App\Models\SubscriptionPlan;
use App\Services\Payments\ActivationCodeBatchService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Super admin: generate and list plan-code batches. A batch response never carries a code. */
class ActivationBatchController extends Controller
{
    public function __construct(private readonly ActivationCodeBatchService $batches) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ActivationCodeBatch::class);

        $filters = $request->validate([
            'plan_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->batches->batchQuery($filters)->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));
        $this->batches->attachCounts($page->getCollection());

        return ActivationCodeBatchResource::collection($page)->response();
    }

    public function store(GenerateActivationBatchRequest $request): JsonResponse
    {
        $this->authorize('create', ActivationCodeBatch::class);

        $data = $request->validated();
        $plan = SubscriptionPlan::query()->findOrFail($data['plan_id']);

        $batch = $this->batches->generate(
            $request->user(),
            $plan,
            (int) $data['quantity'],
            isset($data['expires_in_days']) ? (int) $data['expires_in_days'] : null,
            $data['note'] ?? null,
        );
        $batch->load('plan:id,name');
        $this->batches->attachCounts([$batch]);

        return (new ActivationCodeBatchResource($batch))->response()->setStatusCode(201);
    }

    public function show(ActivationCodeBatch $batch): JsonResponse
    {
        $this->authorize('view', $batch);

        $batch->load('plan:id,name');
        $this->batches->attachCounts([$batch]);

        return (new ActivationCodeBatchResource($batch))->response();
    }
}
