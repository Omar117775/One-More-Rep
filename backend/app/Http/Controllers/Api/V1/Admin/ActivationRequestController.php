<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ShortReasonRequest;
use App\Http\Resources\ActivationRequestResource;
use App\Models\ActivationRequest;
use App\Services\Activation\ActivationService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The queue of activation requests (oldest pending first by default) and cancellation. */
class ActivationRequestController extends Controller
{
    public function __construct(private readonly ActivationService $activation) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ActivationRequest::class);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['pending', 'fulfilled', 'canceled'])],
            'user_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = ActivationRequest::query()
            ->with('user:id,name,email')
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['user_id']), fn ($q) => $q->where('user_id', $filters['user_id']))
            ->orderBy('created_at')
            ->orderBy('id')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return ActivationRequestResource::collection($page)->response();
    }

    public function cancel(ShortReasonRequest $request, int $activationRequest): JsonResponse
    {
        $model = ActivationRequest::query()->findOrFail($activationRequest);
        $this->authorize('cancel', $model);

        return (new ActivationRequestResource($this->activation->cancelRequest($request->user(), $model, $request->validated()['reason'])))->response();
    }
}
