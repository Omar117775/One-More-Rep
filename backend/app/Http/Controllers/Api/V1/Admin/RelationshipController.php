<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Enums\RelationshipStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreRelationshipRequest;
use App\Http\Resources\CoachTraineeRelationshipResource;
use App\Models\CoachTraineeRelationship;
use App\Services\Relationships\RelationshipService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RelationshipController extends Controller
{
    public function __construct(private readonly RelationshipService $relationships) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', CoachTraineeRelationship::class);

        $filters = $request->validate([
            'status' => ['sometimes', Rule::enum(RelationshipStatus::class)],
            'coach_id' => ['sometimes', 'integer'],
            'trainee_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $relationships = CoachTraineeRelationship::query()
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['coach_id']), fn ($q) => $q->where('coach_id', $filters['coach_id']))
            ->when(isset($filters['trainee_id']), fn ($q) => $q->where('trainee_id', $filters['trainee_id']))
            ->with(['coach', 'trainee'])
            ->orderByDesc('id')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return CoachTraineeRelationshipResource::collection($relationships)->response();
    }

    public function store(StoreRelationshipRequest $request): JsonResponse
    {
        $data = $request->validated();

        $relationship = $this->relationships->assign($request->user(), (int) $data['coach_id'], (int) $data['trainee_id']);

        return (new CoachTraineeRelationshipResource($relationship->load(['coach', 'trainee'])))
            ->response()
            ->setStatusCode(201);
    }

    public function end(Request $request, int $relationship): JsonResponse
    {
        $model = $this->relationships->end($request->user(), CoachTraineeRelationship::query()->findOrFail($relationship));

        return (new CoachTraineeRelationshipResource($model->load(['coach', 'trainee'])))->response();
    }

    public function reject(Request $request, int $relationship): JsonResponse
    {
        $model = $this->relationships->reject($request->user(), CoachTraineeRelationship::query()->findOrFail($relationship));

        return (new CoachTraineeRelationshipResource($model->load(['coach', 'trainee'])))->response();
    }
}
