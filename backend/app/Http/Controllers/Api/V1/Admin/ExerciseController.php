<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Enums\ExerciseMuscleGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreExerciseRequest;
use App\Http\Requests\Admin\UpdateExerciseRequest;
use App\Http\Resources\ExerciseResource;
use App\Models\Exercise;
use App\Services\Training\ExerciseService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ExerciseController extends Controller
{
    public function __construct(private readonly ExerciseService $exercises) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('manage', Exercise::class);

        $filters = $request->validate([
            'is_public' => ['sometimes', 'boolean'],
            'muscle_group' => ['sometimes', Rule::enum(ExerciseMuscleGroup::class)],
            'search' => ['sometimes', 'nullable', 'string', 'max:80'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        if (array_key_exists('is_public', $filters)) {
            $filters['is_public'] = $request->boolean('is_public');
        }

        $page = $this->exercises->adminQuery($filters)
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return ExerciseResource::collection($page)->response();
    }

    public function store(StoreExerciseRequest $request): JsonResponse
    {
        Gate::authorize('create', Exercise::class);

        $exercise = $this->exercises->create($request->user(), $request->validated());

        return (new ExerciseResource($exercise))->response()->setStatusCode(201);
    }

    public function update(UpdateExerciseRequest $request, Exercise $exercise): JsonResponse
    {
        Gate::authorize('update', $exercise);

        return (new ExerciseResource($this->exercises->update($request->user(), $exercise, $request->validated())))->response();
    }

    public function destroy(Request $request, Exercise $exercise): JsonResponse
    {
        Gate::authorize('delete', $exercise);

        $this->exercises->delete($request->user(), $exercise);

        return response()->json(null, 204);
    }
}
