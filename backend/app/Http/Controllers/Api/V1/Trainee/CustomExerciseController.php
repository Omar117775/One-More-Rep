<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\StoreCustomExerciseRequest;
use App\Http\Requests\Trainee\UpdateCustomExerciseRequest;
use App\Http\Resources\CustomExerciseResource;
use App\Services\Training\CustomExerciseService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A trainee's private manual exercises. Every lookup is scoped to the caller, so another user's id
 * (trainee or coach) is a 404 indistinguishable from a missing one.
 */
class CustomExerciseController extends Controller
{
    public function __construct(private readonly CustomExerciseService $custom) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->custom->listFor($request->user())->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return CustomExerciseResource::collection($page)->response();
    }

    public function store(StoreCustomExerciseRequest $request): JsonResponse
    {
        $exercise = $this->custom->create($request->user(), $request->validated());

        return (new CustomExerciseResource($exercise))->response()->setStatusCode(201);
    }

    // The id is deliberately not route-model-bound: binding would answer 404 for a missing id before the
    // role gate and 403 for an existing one. Lookups are owner-scoped in the service instead.
    public function update(UpdateCustomExerciseRequest $request, int $id): JsonResponse
    {
        return (new CustomExerciseResource($this->custom->update($request->user(), $id, $request->validated())))->response();
    }

    /** `deleted` when nothing references it; `retired` when plans or logged sets still do (history is kept). */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $outcome = $this->custom->delete($request->user(), $id);

        return response()->json(['data' => ['id' => $id, 'outcome' => $outcome]]);
    }
}
