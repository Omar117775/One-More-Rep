<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\StoreOwnWorkoutProgramRequest;
use App\Http\Requests\Trainee\UpdateOwnWorkoutProgramRequest;
use App\Http\Resources\WorkoutProgramResource;
use App\Models\WorkoutProgram;
use App\Services\Training\WorkoutProgramService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Trainee-owned programs (PRODUCT_DECISIONS_R1 #2). Private to the owner: every lookup is scoped
 * to owner_type = 'trainee' AND trainee_owner_id = the authenticated trainee.
 */
class WorkoutProgramController extends Controller
{
    public function __construct(private readonly WorkoutProgramService $programs) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $programs = WorkoutProgram::query()
            ->ownedByTrainee($request->user()->id)
            ->when(array_key_exists('is_active', $filters), fn ($query) => $query->where('is_active', (bool) $filters['is_active']))
            ->with(['days.exercises.exercise', 'days.cardioItems'])
            ->orderByDesc('id')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return WorkoutProgramResource::collection($programs)->response();
    }

    public function show(Request $request, WorkoutProgram $program): JsonResponse
    {
        $owned = $this->findOwned($request, $program)->load(['days.exercises.exercise', 'days.cardioItems']);

        return (new WorkoutProgramResource($owned))->response();
    }

    public function store(StoreOwnWorkoutProgramRequest $request): JsonResponse
    {
        $program = $this->programs->createOwn($request->user(), $request->validated());

        return (new WorkoutProgramResource($program))->response()->setStatusCode(201);
    }

    public function update(UpdateOwnWorkoutProgramRequest $request, WorkoutProgram $program): JsonResponse
    {
        $owned = $this->findOwned($request, $program);
        $updated = $this->programs->updateOwn($request->user(), $owned, $request->validated());

        return (new WorkoutProgramResource($updated))->response();
    }

    /** Deactivates (history is preserved); the program is never hard-deleted by trainees. */
    public function destroy(Request $request, WorkoutProgram $program): JsonResponse
    {
        $owned = $this->findOwned($request, $program);
        $updated = $this->programs->deactivateOwn($request->user(), $owned);

        return (new WorkoutProgramResource($updated))->response();
    }

    private function findOwned(Request $request, WorkoutProgram $program): WorkoutProgram
    {
        return WorkoutProgram::query()
            ->ownedByTrainee($request->user()->id)
            ->findOrFail($program->id);
    }
}
