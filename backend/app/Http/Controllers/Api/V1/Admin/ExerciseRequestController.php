<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Enums\ExerciseRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveExerciseRequestRequest;
use App\Http\Requests\Admin\RejectExerciseRequestRequest;
use App\Http\Resources\ExerciseRequestResource;
use App\Models\ExerciseRequest;
use App\Services\Training\ExerciseRequestService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExerciseRequestController extends Controller
{
    public function __construct(private readonly ExerciseRequestService $requests) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', ExerciseRequest::class);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::enum(ExerciseRequestStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->requests
            ->listQuery(['status' => $filters['status'] ?? ExerciseRequestStatus::PENDING->value])
            ->with('requester')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return ExerciseRequestResource::collection($page)->response();
    }

    public function show(int $exerciseRequest): JsonResponse
    {
        $model = ExerciseRequest::query()->with('requester')->findOrFail($exerciseRequest);

        Gate::authorize('view', $model);

        return (new ExerciseRequestResource($model))->response();
    }

    public function approve(ApproveExerciseRequestRequest $request, int $exerciseRequest): JsonResponse
    {
        $model = ExerciseRequest::query()->findOrFail($exerciseRequest);

        Gate::authorize('approve', $model);

        $approved = $this->requests->approve($request->user(), $model, $request->validated());

        return (new ExerciseRequestResource($approved->load('requester')))->response();
    }

    public function reject(RejectExerciseRequestRequest $request, int $exerciseRequest): JsonResponse
    {
        $model = ExerciseRequest::query()->findOrFail($exerciseRequest);

        Gate::authorize('reject', $model);

        $rejected = $this->requests->reject($request->user(), $model, $request->validated()['reason']);

        return (new ExerciseRequestResource($rejected->load('requester')))->response();
    }
}
