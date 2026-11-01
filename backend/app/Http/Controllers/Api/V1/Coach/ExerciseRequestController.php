<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Enums\Enums\ExerciseRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\StoreExerciseRequestRequest;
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
            ->listQuery([...$filters, 'requested_by' => $request->user()->id])
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return ExerciseRequestResource::collection($page)->response();
    }

    public function store(StoreExerciseRequestRequest $request): JsonResponse
    {
        Gate::authorize('create', ExerciseRequest::class);

        $exerciseRequest = $this->requests->submit($request->user(), $request->validated());

        return (new ExerciseRequestResource($exerciseRequest))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $exerciseRequest): JsonResponse
    {
        Gate::authorize('viewAny', ExerciseRequest::class);

        // Scoped lookup: another coach's request is a 404, not a 403.
        $model = ExerciseRequest::query()
            ->where('requested_by', $request->user()->id)
            ->findOrFail($exerciseRequest);

        Gate::authorize('view', $model);

        return (new ExerciseRequestResource($model))->response();
    }
}
