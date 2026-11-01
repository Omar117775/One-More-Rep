<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Enums\Enums\WorkoutAssignmentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\WorkoutAssignmentResource;
use App\Models\WorkoutAssignment;
use App\Services\Subscriptions\SubscriptionService;
use App\Support\Pagination\PaginationConfig;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Without a current subscription a trainee only sees coach assignments created while they had
 * access, plus those they already logged sessions against (PRODUCT_DECISIONS_R1 #6: no access to
 * "new coach programs"). See docs/architecture/SUBSCRIPTIONS.md.
 */
class WorkoutAssignmentController extends Controller
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::enum(WorkoutAssignmentStatus::class)],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $assignments = $this->visibleAssignments($request)
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->with(['program.days.exercises.exercise', 'program.days.cardioItems'])
            ->orderByDesc('id')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return WorkoutAssignmentResource::collection($assignments)->response();
    }

    public function show(Request $request, WorkoutAssignment $assignment): JsonResponse
    {
        $owned = $this->visibleAssignments($request)
            ->with(['program.days.exercises.exercise', 'program.days.cardioItems'])
            ->findOrFail($assignment->id);

        return (new WorkoutAssignmentResource($owned))->response();
    }

    private function visibleAssignments(Request $request): Builder
    {
        $user = $request->user();

        return $this->subscriptions->applyTraineeVisibility(
            WorkoutAssignment::query()->where('trainee_id', $user->id),
            $user,
        );
    }
}
