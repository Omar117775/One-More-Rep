<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Resources\PersonalRecordResource;
use App\Models\PersonalRecord;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PersonalRecordController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', PersonalRecord::class);

        $filters = $request->validate([
            'exercise_id' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $records = PersonalRecord::query()
            ->where('trainee_id', $request->user()->id)
            ->when(isset($filters['exercise_id']), fn ($query) => $query->where('exercise_id', $filters['exercise_id']))
            ->with('exercise:id,name')
            ->orderBy('exercise_id')
            ->orderBy('record_type')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return PersonalRecordResource::collection($records)->response();
    }
}
