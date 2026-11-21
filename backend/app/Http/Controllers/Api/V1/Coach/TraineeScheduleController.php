<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\GenerateScheduleRequest;
use App\Http\Requests\Trainee\ScheduleRangeRequest;
use App\Http\Resources\ScheduleEntryResource;
use App\Models\ScheduleEntry;
use App\Models\User;
use App\Models\WorkoutAssignment;
use App\Services\Training\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Coach view of an actively assigned trainee schedule. Only entries on this coach's own
 * (coach-owned) assignments are visible or changeable.
 */
class TraineeScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedule) {}

    public function index(ScheduleRangeRequest $request, User $trainee): JsonResponse
    {
        Gate::authorize('coach-workout-access', $trainee);

        $entries = $this->schedule->range($trainee->id, $request->input('from'), $request->input('to'), $request->user()->id);

        return ScheduleEntryResource::collection($entries)->response();
    }

    public function generate(GenerateScheduleRequest $request, User $trainee): JsonResponse
    {
        Gate::authorize('coach-workout-access', $trainee);

        $assignment = WorkoutAssignment::query()
            ->where('trainee_id', $trainee->id)
            ->whereHas('program', fn ($program) => $program->ownedByCoach($request->user()->id))
            ->findOrFail((int) $request->input('assignment_id'));

        $result = $this->schedule->generate($request->user(), $assignment, $request->input('from'), $request->input('to'));

        return response()->json(['data' => $result], 201);
    }

    public function cancel(Request $request, User $trainee, ScheduleEntry $entry): JsonResponse
    {
        Gate::authorize('coach-workout-access', $trainee);

        $owned = ScheduleEntry::query()
            ->where('trainee_id', $trainee->id)
            ->whereHas('assignment.program', fn ($program) => $program->ownedByCoach($request->user()->id))
            ->findOrFail($entry->id);

        $canceled = $this->schedule->cancel($request->user(), $owned);

        return (new ScheduleEntryResource($canceled))->response();
    }
}
