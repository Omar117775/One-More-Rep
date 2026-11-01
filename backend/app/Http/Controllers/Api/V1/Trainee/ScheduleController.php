<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\GenerateScheduleRequest;
use App\Http\Requests\Trainee\ScheduleRangeRequest;
use App\Http\Resources\ScheduleEntryResource;
use App\Models\ScheduleEntry;
use App\Models\WorkoutAssignment;
use App\Services\Training\ScheduleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScheduleController extends Controller
{
    public function __construct(private readonly ScheduleService $schedule) {}

    public function index(ScheduleRangeRequest $request): JsonResponse
    {
        $entries = $this->schedule->range($request->user()->id, $request->input('from'), $request->input('to'), null, $request->user());

        return ScheduleEntryResource::collection($entries)->response();
    }

    /** Generate entries for an assignment of one of the trainee's own programs. */
    public function generate(GenerateScheduleRequest $request): JsonResponse
    {
        $assignment = WorkoutAssignment::query()
            ->where('trainee_id', $request->user()->id)
            ->whereHas('program', fn ($program) => $program->ownedByTrainee($request->user()->id))
            ->findOrFail((int) $request->input('assignment_id'));

        $result = $this->schedule->generate($request->user(), $assignment, $request->input('from'), $request->input('to'));

        return response()->json(['data' => $result], 201);
    }

    public function cancel(Request $request, ScheduleEntry $entry): JsonResponse
    {
        $owned = ScheduleEntry::query()
            ->where('trainee_id', $request->user()->id)
            ->findOrFail($entry->id);

        $canceled = $this->schedule->cancel($request->user(), $owned);

        return (new ScheduleEntryResource($canceled))->response();
    }
}
