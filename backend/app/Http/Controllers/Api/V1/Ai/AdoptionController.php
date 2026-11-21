<?php

namespace App\Http\Controllers\Api\V1\Ai;

use App\Http\Controllers\Controller;
use App\Http\Resources\NutritionPlanResource;
use App\Http\Resources\WorkoutProgramResource;
use App\Services\AI\PlanAdoptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Saves an assistant plan as the caller's OWN plan. 201 on first save, 200 with the same plan afterwards. */
class AdoptionController extends Controller
{
    public function __construct(private readonly PlanAdoptionService $adoption) {}

    public function workout(Request $request, int $message): JsonResponse
    {
        $result = $this->adoption->adoptWorkout($request->user(), $message);

        return (new WorkoutProgramResource($result['program']))->response()->setStatusCode($result['created'] ? 201 : 200);
    }

    public function nutrition(Request $request, int $message): JsonResponse
    {
        $result = $this->adoption->adoptNutrition($request->user(), $message);

        return (new NutritionPlanResource($result['plan']))->response()->setStatusCode($result['created'] ? 201 : 200);
    }
}
