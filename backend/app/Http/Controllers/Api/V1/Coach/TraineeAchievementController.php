<?php

namespace App\Http\Controllers\Api\V1\Coach;

use App\Http\Controllers\Controller;
use App\Http\Resources\CoachAchievementResource;
use App\Models\User;
use App\Services\Achievements\AchievementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TraineeAchievementController extends Controller
{
    public function __construct(private readonly AchievementService $achievements) {}

    public function show(Request $request, User $trainee): JsonResponse
    {
        Gate::authorize('coach-workout-access', $trainee);

        return (new CoachAchievementResource($this->achievements->overviewForCoach($trainee, $request->user())))->response();
    }
}
