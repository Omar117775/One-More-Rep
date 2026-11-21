<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Controllers\Controller;
use App\Http\Resources\PersonalRecordResource;
use App\Models\PersonalRecord;
use App\Models\User;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TraineePersonalRecordController extends Controller
{
    public function index(Request $request, User $trainee): JsonResponse
    {
        Gate::authorize('coach-workout-access', $trainee);

        $filters = $request->validate([
            'exercise_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $coachId = $request->user()->id;

        // Same visibility as coach workout views: only records sourced from this coach's programs.
        $records = PersonalRecord::query()
            ->where('trainee_id', $trainee->id)
            ->whereHas('session.assignment.program', fn ($program) => $program->ownedByCoach($coachId))
            ->when(isset($filters['exercise_id']), fn ($query) => $query->where('exercise_id', $filters['exercise_id']))
            ->with('exercise:id,name')
            ->orderBy('exercise_id')
            ->orderBy('record_type')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return PersonalRecordResource::collection($records)->response();
    }
}
