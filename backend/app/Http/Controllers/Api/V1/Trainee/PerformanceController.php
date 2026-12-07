<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\WorkoutSet;
use App\Services\Performance\PerformanceProgressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Performance progress of the signed-in trainee only (owner decision J). Every query is scoped by the caller's id;
 * there is no way to ask for another trainee's numbers. Reads stay open after subscription expiry.
 */
class PerformanceController extends Controller
{
    public function __construct(private readonly PerformanceProgressService $performance) {}

    public function history(Request $request, int $exercise): JsonResponse
    {
        $this->exerciseFor($request, $exercise);

        $params = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.PerformanceProgressService::HISTORY_MAX],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $page = $this->performance->history($request->user(), $exercise, (int) ($params['per_page'] ?? PerformanceProgressService::HISTORY_DEFAULT), $params['cursor'] ?? null);

        return response()->json([
            'data' => $page['data'],
            'meta' => ['per_page' => $page['per_page'], 'next_cursor' => $page['next_cursor']],
        ]);
    }

    public function progress(Request $request, int $exercise): JsonResponse
    {
        $this->exerciseFor($request, $exercise);

        $params = $request->validate(['sessions' => ['sometimes', 'integer', 'min:1', 'max:50']]);

        return response()->json(['data' => $this->performance->progress($request->user(), $exercise, (int) ($params['sessions'] ?? 10))]);
    }

    /** Latest completed performance per requested exercise (pre-fill). Always the caller's own data. */
    public function last(Request $request): JsonResponse
    {
        $params = $request->validate([
            'exercise_ids' => ['required', 'array', 'min:1', 'max:50'],
            'exercise_ids.*' => ['required', 'integer', 'min:1'],
        ]);

        return response()->json(['data' => $this->performance->lastPerformance($request->user(), $params['exercise_ids'])]);
    }

    public function summary(Request $request): JsonResponse
    {
        $params = $request->validate(['period' => ['sometimes', Rule::in(array_keys(PerformanceProgressService::PERIODS))]]);

        return response()->json(['data' => $this->performance->summary($request->user(), $params['period'] ?? 'week')]);
    }

    /** 404 for an exercise the trainee neither may see nor ever logged (no oracle for other users' private exercises). */
    private function exerciseFor(Request $request, int $id): Exercise
    {
        $exercise = Exercise::query()->find($id);

        $logged = WorkoutSet::query()->where('trainee_id', $request->user()->id)->where('exercise_id', $id)->exists();

        if ($exercise === null || (! $logged && ! Gate::forUser($request->user())->allows('view', $exercise))) {
            abort(404);
        }

        return $exercise;
    }
}
