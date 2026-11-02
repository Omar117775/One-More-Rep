<?php

namespace App\Http\Controllers\Web\Coach;

use App\Enums\Enums\ExerciseEquipment;
use App\Enums\Enums\ExerciseMuscleGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Coach\TraineeAgendaRequest;
use App\Models\CoachTraineeRelationship;
use App\Models\Exercise;
use App\Models\ExerciseRequest;
use App\Models\PersonalRecord;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Models\WorkoutProgram;
use App\Models\WorkoutSession;
use App\Services\Training\ScheduleService;
use App\Support\Database\LikeEscaper;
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
        $traineeRelationships = CoachTraineeRelationship::with(['trainee'])
            ->forCoach($coach)
            ->active()
            ->get();

        $traineeCount = $traineeRelationships->count();

        // 2. Active Programs created by this coach
        $programs = WorkoutProgram::with(['days.exercises'])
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
        $traineeIds = $traineeRelationships->pluck('trainee_id');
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

        $query = CoachTraineeRelationship::with(['trainee.workoutAssignments' => fn ($q) => $q
            ->whereHas('program', fn ($p) => $p->ownedByCoach($coach->id))
            ->with('program')])
            ->forCoach($coach)
            ->active();

        if ($search = $request->input('search')) {
            // Name only: the coach roster must not become an email lookup.
            $query->whereHas('trainee', fn ($q) => LikeEscaper::whereContains($q, ['name'], (string) $search));
        }

        $relationships = $query->paginate(15)->withQueryString();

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
        // CoachTraineeAccess (active relationship + `access-trainee` gate, else 404).
        $resolved = $request->route('trainee');
        $relationship = CoachTraineeRelationship::forCoach($coach)->active()->where('trainee_id', $resolved->id)->firstOrFail();

        $trainee = User::with([
            'traineeProfile',
            'bodyMeasurements' => fn ($q) => $q->latest('measured_on')->take(10),
            'workoutSessions' => fn ($q) => $q
                ->whereHas('assignment.program', fn ($p) => $p->ownedByCoach($coach->id))
                ->with('assignment.program')
                ->latest('started_at')->take(10),
            'workoutAssignments' => fn ($q) => $q
                ->whereHas('program', fn ($p) => $p->ownedByCoach($coach->id))
                ->with('program'),
            'cardioSessions' => fn ($q) => $q->latest('performed_at')->take(10),
        ])->findOrFail($resolved->id);

        $availablePrograms = WorkoutProgram::ownedByCoach($coach->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $from = (string) $request->input('from');
        $to = (string) $request->input('to');
        $entries = $this->schedule->range($trainee->id, $from, $to, $coach->id)->load('assignment.program');

        // Same visibility as the API: only records sourced from this coach's own programs.
        $personalRecords = PersonalRecord::query()
            ->where('trainee_id', $trainee->id)
            ->whereHas('session.assignment.program', fn ($program) => $program->ownedByCoach($coach->id))
            ->with('exercise:id,name')
            ->orderBy('exercise_id')
            ->orderBy('record_type')
            ->limit(25)
            ->get();

        return view('coach.trainees.show', [
            'coach' => $coach,
            'relationship' => $relationship,
            'trainee' => $trainee,
            'availablePrograms' => $availablePrograms,
            'entries' => $entries,
            'agendaFrom' => $from,
            'agendaTo' => $to,
            'adherence' => $this->schedule->adherenceSummary($trainee->id, $coach->id),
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
