<?php

namespace App\Http\Controllers\Web\Coach;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMuscleGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\TraineeAgendaRequest;
use App\Models\CoachTraineeRelationship;
use App\Models\Exercise;
use App\Models\ExerciseRequest;
use App\Models\NutritionPlan;
use App\Models\PersonalRecord;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Services\Nutrition\NutritionTotals;
use App\Services\Training\ScheduleService;
use App\Support\Database\LikeEscaper;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CoachDashboardController extends Controller
{
    public function __construct(private readonly ScheduleService $schedule) {}

    public function index(): View
    {
        $coach = Auth::user();

        // 1. Assigned trainees (isolated to this coach)
        $traineeRelationships = CoachTraineeRelationship::with(['trainee', 'services' => fn ($q) => $q->live()])
            ->forCoach($coach)
            ->active()
            ->get();

        $traineeCount = $traineeRelationships->count();

        // 2. Active Programs created by this coach
        $programs = WorkoutProgram::with(['days' => fn ($d) => $d->withCount('exercises')])
            ->ownedByCoach($coach->id)
            ->get();

        $programCount = $programs->count();

        // 3. Active Assignments
        $activeAssignmentsCount = WorkoutAssignment::where('assigned_by', $coach->id)
            ->whereHas('program', fn ($p) => $p->ownedByCoach($coach->id))
            ->where('status', 'active')
            ->count();

        // 4. Exercises accessible to coach
        $exerciseCount = Exercise::where('is_public', true)
            ->orWhere('created_by', $coach->id)
            ->count();

        // 5. Recent Workout Sessions logged by coach's trainees
        // Only trainees for whom this coach holds a live workout entitlement.
        $traineeIds = $traineeRelationships
            ->filter(fn ($rel) => $rel->services->contains(fn ($s) => $s->service === CoachService::WORKOUT))
            ->pluck('trainee_id');
        $recentSessions = WorkoutSession::with(['trainee', 'assignment.program'])
            ->whereIn('trainee_id', $traineeIds)
            ->whereHas('assignment.program', fn ($q) => $q->ownedByCoach($coach->id))
            ->latest('started_at')
            ->take(5)
            ->get();

        return view('coach.dashboard', [
            'coach' => $coach,
            'traineeCount' => $traineeCount,
            'programCount' => $programCount,
            'activeAssignmentsCount' => $activeAssignmentsCount,
            'exerciseCount' => $exerciseCount,
            'trainees' => $traineeRelationships,
            'programs' => $programs,
            'recentSessions' => $recentSessions,
        ]);
    }

    public function trainees(Request $request): View
    {
        $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        $coach = Auth::user();

        $query = CoachTraineeRelationship::with(['trainee', 'services' => fn ($q) => $q->live()])
            ->forCoach($coach)
            ->active();

        if ($search = $request->input('search')) {
            // Name only: the coach roster must not become an email lookup.
            $query->whereHas('trainee', fn ($q) => LikeEscaper::whereContains($q, ['name'], (string) $search));
        }

        $relationships = $query->paginate(15)->withQueryString();

        // Assignments are loaded only for relationships with a live workout service (no workout data otherwise).
        $holders = $relationships->getCollection()
            ->filter(fn ($rel) => $rel->services->contains(fn ($s) => $s->service === CoachService::WORKOUT))
            ->pluck('trainee');
        (new EloquentCollection($holders->all()))->load(['workoutAssignments' => fn ($q) => $q
            ->whereHas('program', fn ($p) => $p->ownedByCoach($coach->id))
            ->with('program')]);
        foreach ($relationships->getCollection() as $rel) {
            if (! $rel->trainee->relationLoaded('workoutAssignments')) {
                $rel->trainee->setRelation('workoutAssignments', new EloquentCollection);
            }
        }

        return view('coach.trainees.index', [
            'coach' => $coach,
            'relationships' => $relationships,
            'search' => $search,
        ]);
    }

    public function showTrainee(TraineeAgendaRequest $request): View
    {
        $coach = Auth::user();

        // Security / Tenant Isolation: TraineeAgendaRequest resolved the trainee through
        // CoachTraineeAccess (active relationship + live entitlement via `coach-any-service-access`, else 404).
        $resolved = $request->route('trainee');
        $relationship = CoachTraineeRelationship::forCoach($coach)->active()->where('trainee_id', $resolved->id)
            ->with(['services' => fn ($q) => $q->live()])
            ->firstOrFail();

        // Panels follow the entitlements: workout data only with the workout service. Measurements and
        // the basic profile need either service (D-3), which resolveTrainee already guaranteed.
        $hasWorkout = $relationship->services->contains(fn ($s) => $s->service === CoachService::WORKOUT);

        $trainee = User::with([
            'traineeProfile',
            'bodyMeasurements' => fn ($q) => $q->latest('measured_on')->take(10),
        ])->findOrFail($resolved->id);

        if ($hasWorkout) {
            $trainee->load([
                'workoutSessions' => fn ($q) => $q
                    ->ofCoachPrograms($coach->id)
                    ->with('assignment.program')
                    ->latest('started_at')->take(10),
                'workoutAssignments' => fn ($q) => $q
                    ->whereHas('program', fn ($p) => $p->ownedByCoach($coach->id))
                    ->with('program'),
                'cardioSessions' => fn ($q) => $q->ofCoachPrograms($coach->id)->latest('performed_at')->take(10),
            ]);
        } else {
            $trainee->setRelation('workoutSessions', collect());
            $trainee->setRelation('workoutAssignments', collect());
            $trainee->setRelation('cardioSessions', collect());
        }

        $availablePrograms = $hasWorkout
            ? WorkoutProgram::ownedByCoach($coach->id)->where('is_active', true)->orderBy('name')->get()
            : collect();

        $from = (string) $request->input('from');
        $to = (string) $request->input('to');
        $entries = $hasWorkout ? $this->schedule->range($trainee->id, $from, $to, $coach->id)->load('assignment.program') : collect();

        // Same visibility as the API: only records sourced from this coach's own programs.
        $personalRecords = ! $hasWorkout ? collect() : PersonalRecord::query()
            ->where('trainee_id', $trainee->id)
            ->ofCoachPrograms($coach->id)
            ->with('exercise:id,name')
            ->orderBy('exercise_id')
            ->orderBy('record_type')
            ->limit(25)
            ->get();

        $hasNutrition = $relationship->services->contains(fn ($s) => $s->service === CoachService::NUTRITION);
        $nutritionPlans = collect();

        if ($hasNutrition) {
            // Only this coach's own plans for this trainee (never other coaches' or the trainee's own).
            $nutritionPlans = NutritionPlan::query()->authoredByCoachFor($coach->id, $trainee->id)->activeFirst()->get();
            app(NutritionTotals::class)->attach($nutritionPlans);
        }

        return view('coach.trainees.show', [
            'coach' => $coach,
            'relationship' => $relationship,
            'trainee' => $trainee,
            'availablePrograms' => $availablePrograms,
            'entries' => $entries,
            'agendaFrom' => $from,
            'agendaTo' => $to,
            'adherence' => $hasWorkout ? $this->schedule->adherenceSummary($trainee->id, $coach->id) : null,
            'hasWorkout' => $hasWorkout,
            'hasNutrition' => $hasNutrition,
            'nutritionPlans' => $nutritionPlans,
            'personalRecords' => $personalRecords,
        ]);
    }

    public function exercises(): View
    {
        $coach = Auth::user();

        $exercises = Exercise::where('is_public', true)
            ->orderBy('name')
            ->paginate(20);

        $legacyPrivate = Exercise::where('is_public', false)
            ->where('created_by', $coach->id)
            ->orderBy('name')
            ->get();

        $myRequests = ExerciseRequest::where('requested_by', $coach->id)
            ->latest()
            ->take(25)
            ->get();

        return view('coach.exercises.index', [
            'myRequests' => $myRequests,
            'muscleGroups' => ExerciseMuscleGroup::values(),
            'equipment' => ExerciseEquipment::values(),
            'coach' => $coach,
            'exercises' => $exercises,
            'legacyPrivate' => $legacyPrivate,
        ]);
    }
}
