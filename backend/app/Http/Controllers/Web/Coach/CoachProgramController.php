<?php

namespace App\Http\Controllers\Web\Coach;

use App\Enums\Enums\CardioActivityType;
use App\Enums\Enums\CoachService;
use App\Enums\Enums\ExerciseMetricType;
use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\AssignProgramRequest;
use App\Http\Requests\Coach\StoreWorkoutProgramRequest;
use App\Http\Requests\Coach\UpdateWorkoutProgramRequest;
use App\Models\CoachTraineeRelationship;
use App\Models\ExerciseCategory;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Services\Coaching\CoachTraineeAccess;
use App\Services\Training\ExerciseService;
use App\Services\Training\WorkoutProgramService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Coach program builder (web). All business rules live in WorkoutProgramService and the API
 * FormRequests; this controller only scopes to the coach's own programs and renders.
 */
class CoachProgramController extends Controller
{
    public function __construct(
        private readonly WorkoutProgramService $programs,
        private readonly ExerciseService $exercises,
        private readonly CoachTraineeAccess $access,
    ) {}

    public function index(Request $request): View
    {
        $coach = $request->user();

        // Q-M2: counts only; the listing never needs the exercise rows.
        $programs = WorkoutProgram::with(['days' => fn ($d) => $d->withCount('exercises')])
            ->withCount(['assignments as active_assignments_count' => fn ($a) => $a->where('status', WorkoutAssignmentStatus::ACTIVE)])
            ->ownedByCoach($coach->id)
            ->latest()
            ->paginate(10);

        return view('coach.programs.index', ['coach' => $coach, 'programs' => $programs]);
    }

    public function create(Request $request): View
    {
        return view('coach.programs.form', $this->formData($request, null));
    }

    public function store(StoreWorkoutProgramRequest $request): RedirectResponse
    {
        $program = $this->programs->create($request->user(), $request->validated());

        return redirect()->route('coach.programs.show', $program->id)->with('success', __('Program created.'));
    }

    public function show(Request $request, int $id): View
    {
        $coach = $request->user();
        // S-L2: only assignments of trainees this coach still coaches with a live workout service (same constraint
        // as the API WorkoutAssignmentController::index), so former or non-entitled trainees are not listed.
        $program = $this->findOwned($request, $id)->load([
            'days.exercises.exercise',
            'days.cardioItems',
            'assignments' => fn ($a) => $a
                ->whereHas('trainee.traineeRelationships', fn ($r) => $r
                    ->where('coach_id', $coach->id)
                    ->active()
                    ->holdingService(CoachService::WORKOUT))
                ->with('trainee'),
        ]);

        $trainees = CoachTraineeRelationship::forCoach($coach)
            ->active()
            ->holdingService(CoachService::WORKOUT)
            ->whereHas('trainee', fn ($q) => $q->where('is_active', true))
            ->with('trainee:id,name')
            ->get()
            ->pluck('trainee')
            ->sortBy('name');

        return view('coach.programs.show', [
            'coach' => $coach,
            'program' => $program,
            'trainees' => $trainees,
        ]);
    }

    public function edit(Request $request, int $id): View
    {
        return view('coach.programs.form', $this->formData($request, $this->findOwned($request, $id)));
    }

    public function update(UpdateWorkoutProgramRequest $request, int $id): RedirectResponse
    {
        $program = $this->programs->update($request->user(), $this->findOwned($request, $id), $request->validated());

        return redirect()->route('coach.programs.show', $program->id)->with('success', __('Program updated.'));
    }

    /** Programs with assignment history cannot be deleted; the service rejects it and the message is shown. */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->programs->delete($request->user(), $this->findOwned($request, $id));

        return redirect()->route('coach.programs')->with('success', __('Program deleted.'));
    }

    public function toggleActive(Request $request, int $id): RedirectResponse
    {
        $program = $this->findOwned($request, $id);
        $updated = $this->programs->update($request->user(), $program, ['is_active' => ! $program->is_active]);

        return back()->with('success', $updated->is_active ? __('Program activated.') : __('Program marked inactive.'));
    }

    public function assign(AssignProgramRequest $request): RedirectResponse
    {
        $coach = $request->user();
        $program = WorkoutProgram::query()->ownedByCoach($coach->id)->find((int) $request->input('program_id'));

        // Missing, foreign and trainee-owned program ids all get the same generic error.
        if (! $program) {
            throw ValidationException::withMessages(['program_id' => __('The selected program is not available.')]);
        }

        $assignment = $this->programs->assign($coach, $program, Arr::except($request->validated(), ['program_id']));

        return redirect()->route('coach.trainees.show', $assignment->trainee_id)->with('success', __('Program assigned.'));
    }

    public function endAssignment(Request $request, int $id): RedirectResponse
    {
        $coach = $request->user();

        $assignment = WorkoutAssignment::query()
            ->whereHas('program', fn ($program) => $program->ownedByCoach($coach->id))
            ->findOrFail($id);

        // Same rule as the API: the trainee must still be an active trainee of this coach.
        $trainee = $this->access->resolveTrainee($coach, $assignment->trainee_id, CoachService::WORKOUT);
        $this->programs->end($coach, $assignment);

        return redirect()->route('coach.trainees.show', $trainee->id)->with('success', __('Assignment ended.'));
    }

    private function findOwned(Request $request, int $id): WorkoutProgram
    {
        return WorkoutProgram::query()->ownedByCoach($request->user()->id)->findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function formData(Request $request, ?WorkoutProgram $program): array
    {
        $coach = $request->user();

        $catalog = $this->exercises->visibleTo($coach)
            ->with('categories:id,slug')
            ->orderBy('name')
            ->orderBy('id')
            ->get()
            ->map(fn ($exercise) => [
                'id' => $exercise->id,
                'name' => $exercise->name,
                'metric_type' => $exercise->metric_type instanceof ExerciseMetricType ? $exercise->metric_type->value : (string) $exercise->metric_type,
                'categories' => $exercise->categories->pluck('slug')->all(),
            ])
            ->values();

        $daysLocked = false;
        $initialDays = [['day_number' => 1, 'name' => '', 'exercises' => [], 'cardio_items' => []]];

        if ($program) {
            $program->load(['days.exercises', 'days.cardioItems']);
            $daysLocked = $program->assignments()->exists();
            $initialDays = $program->days->map(fn ($day) => [
                'day_number' => $day->day_number,
                'name' => $day->name,
                'exercises' => $day->exercises->map(fn ($e) => [
                    'exercise_id' => $e->exercise_id,
                    'target_sets' => $e->target_sets,
                    'target_reps_min' => $e->target_reps_min,
                    'target_reps_max' => $e->target_reps_max,
                    'target_weight_kg' => $e->target_weight_kg,
                    'target_duration_seconds' => $e->target_duration_seconds,
                    'target_distance_km' => $e->target_distance_km,
                    'rest_seconds' => $e->rest_seconds,
                ])->all(),
                'cardio_items' => $day->cardioItems->map(fn ($c) => [
                    'activity_type' => $c->activity_type->value,
                    'target_duration_seconds' => $c->target_duration_seconds,
                    'target_distance_km' => $c->target_distance_km,
                    'notes' => $c->notes,
                ])->all(),
            ])->all();
        }

        return [
            'coach' => $coach,
            'program' => $program,
            'daysLocked' => $daysLocked,
            'catalog' => $catalog,
            'categories' => ExerciseCategory::query()->orderBy('sort_order')->orderBy('name')->get(['slug', 'name']),
            'cardioTypes' => CardioActivityType::values(),
            'initialDays' => old('days', $initialDays),
        ];
    }
}
