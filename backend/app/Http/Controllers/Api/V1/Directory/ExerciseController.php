<?php

namespace App\Http\Controllers\Api\V1\Directory;

use App\Enums\Enums\ExerciseDifficulty;
use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMuscleGroup;
use App\Http\Controllers\Controller;
use App\Http\Resources\ExerciseResource;
use App\Models\Exercise;
use App\Services\Training\ExerciseService;
use App\Support\Database\LikeEscaper;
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
        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:80'],
            'q' => ['sometimes', 'nullable', 'string', 'max:80'],
            'difficulty' => ['sometimes', Rule::enum(ExerciseDifficulty::class)],
            'muscle_group' => ['sometimes', Rule::enum(ExerciseMuscleGroup::class)],
            'equipment' => ['sometimes', Rule::enum(ExerciseEquipment::class)],
            'category' => ['sometimes', 'string', 'max:80', Rule::exists('exercise_categories', 'slug')],
            'approved_only' => ['sometimes', 'boolean'],
            'include_custom' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        // `q` is the documented search parameter; `search` is kept as an alias.
        $term = (string) ($filters['q'] ?? $filters['search'] ?? '');

        // include_custom=1 adds the calling trainee's own private exercises (never anyone else's).
        $includeCustom = $request->boolean('include_custom') && $request->user()->isTrainee();

        $query = $this->exercises->visibleTo($request->user(), $includeCustom)
            ->when($term !== '', function ($query) use ($term) {
                LikeEscaper::whereContains($query, ['name'], $term);
            })
            ->when(isset($filters['difficulty']), fn ($query) => $query->where('difficulty', $filters['difficulty']))
            ->when($request->boolean('approved_only'), fn ($query) => $query->where('is_public', true))
            ->when(isset($filters['muscle_group']), fn ($query) => $query->where('muscle_group', $filters['muscle_group']))
            ->when(isset($filters['equipment']), fn ($query) => $query->where('equipment', $filters['equipment']))
            ->when(isset($filters['category']), fn ($query) => $query->whereHas('categories', fn ($categories) => $categories->where('slug', $filters['category'])))
            ->with('categories')
            ->orderBy('name')
            ->orderBy('id');

        $exercises = $query->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return ExerciseResource::collection($exercises)->response();
    }

    /**
     * Any exercise the caller cannot view answers 404 (never 403), so the status does not reveal whether
     * a private exercise exists or who created it.
     */
    public function show(Request $request, Exercise $exercise): JsonResponse
    {
        abort_unless(Gate::allows('view', $exercise), 404);

        return (new ExerciseResource($exercise->load('categories')))->response();
    }
}
