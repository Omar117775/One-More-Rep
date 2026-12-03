<?php

namespace App\Http\Controllers\Web\Admin;

use App\Enums\Enums\ExerciseContentStatus;
use App\Enums\Enums\ExerciseDifficulty;
use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\ExerciseMuscle;
use App\Enums\Enums\ExerciseMuscleGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreExerciseRequest;
use App\Http\Requests\Admin\UpdateExerciseRequest;
use App\Models\Exercise;
use App\Models\ExerciseCategory;
use App\Services\Training\ExerciseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Library management only. There is deliberately no delete action: exercises are referenced by
 * programs and session history, so retiring one means unpublishing it.
 */
class AdminExerciseController extends Controller
{
    public function __construct(private readonly ExerciseService $exercises) {}

    public function index(Request $request): View
    {
        $this->authorize('manage', Exercise::class);

        $filters = $request->validate([
            'visibility' => ['nullable', Rule::in(['public', 'unpublished'])],
            'muscle_group' => ['nullable', Rule::enum(ExerciseMuscleGroup::class)],
            'category' => ['nullable', 'string', 'max:80', Rule::exists('exercise_categories', 'slug')],
            'search' => ['nullable', 'string', 'max:80'],
            'content_status' => ['nullable', Rule::enum(ExerciseContentStatus::class)],
            'missing_image' => ['nullable', 'boolean'],
        ]);

        $query = [];
        if (! empty($filters['visibility'])) {
            $query['is_public'] = $filters['visibility'] === 'public';
        }
        if (! empty($filters['muscle_group'])) {
            $query['muscle_group'] = $filters['muscle_group'];
        }
        if (! empty($filters['category'])) {
            $query['category'] = $filters['category'];
        }
        if (! empty($filters['search'])) {
            $query['search'] = $filters['search'];
        }

        if (! empty($filters['content_status'])) {
            $query['content_status'] = $filters['content_status'];
        }
        if ($request->boolean('missing_image')) {
            $query['missing_image'] = true;
        }

        return view('admin.exercises.index', [
            'contentStatuses' => ExerciseContentStatus::values(),
            'exercises' => $this->exercises->adminQuery($query)->paginate(20)->withQueryString(),
            'filters' => $filters,
            'muscleGroups' => ExerciseMuscleGroup::values(),
            'categories' => ExerciseCategory::query()->orderBy('sort_order')->orderBy('id')->get(['slug', 'name']),
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Exercise::class);

        return view('admin.exercises.form', [
            'exercise' => null,
            'muscleGroups' => ExerciseMuscleGroup::values(),
            'equipment' => ExerciseEquipment::values(),
            'metricTypes' => ExerciseMetricType::values(),
            'muscles' => ExerciseMuscle::values(),
            'difficulties' => ExerciseDifficulty::values(),
        ]);
    }

    public function store(StoreExerciseRequest $request): RedirectResponse
    {
        $this->authorize('create', Exercise::class);

        $exercise = $this->exercises->create($request->user(), $request->validated());

        return redirect()->route('admin.exercises')->with('success', __('Exercise :exercise was created and published.', ['exercise' => $exercise->name]));
    }

    public function edit(int $id): View
    {
        $exercise = Exercise::query()->findOrFail($id);
        $this->authorize('update', $exercise);

        return view('admin.exercises.form', [
            'exercise' => $exercise,
            'muscleGroups' => ExerciseMuscleGroup::values(),
            'equipment' => ExerciseEquipment::values(),
            'metricTypes' => ExerciseMetricType::values(),
            'muscles' => ExerciseMuscle::values(),
            'difficulties' => ExerciseDifficulty::values(),
        ]);
    }

    public function update(UpdateExerciseRequest $request, int $id): RedirectResponse
    {
        $exercise = Exercise::query()->findOrFail($id);
        $this->authorize('update', $exercise);

        $updated = $this->exercises->update($request->user(), $exercise, $request->validated());

        return redirect()->route('admin.exercises')->with('success', __('Exercise :updated was updated.', ['updated' => $updated->name]));
    }

    public function review(Request $request, int $id): RedirectResponse
    {
        $exercise = Exercise::query()->findOrFail($id);
        $this->authorize('update', $exercise);

        $this->exercises->markReviewed($request->user(), $exercise);

        return redirect()->route('admin.exercises.edit', $exercise->id)->with('success', __('Content for :exercise was marked as reviewed.', ['exercise' => $exercise->name]));
    }

    public function reviewArabic(Request $request, int $id): RedirectResponse
    {
        $exercise = Exercise::query()->findOrFail($id);
        $this->authorize('update', $exercise);

        $this->exercises->markArabicReviewed($request->user(), $exercise);

        return redirect()->route('admin.exercises.edit', $exercise->id)->with('success', __('Arabic content for :exercise was marked as reviewed.', ['exercise' => $exercise->name]));
    }
}
