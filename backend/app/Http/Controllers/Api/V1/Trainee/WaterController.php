<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\StoreWaterEntryRequest;
use App\Http\Requests\Trainee\UpdateWaterGoalRequest;
use App\Http\Resources\WaterEntryResource;
use App\Services\Nutrition\Food\FoodLogService;
use App\Services\Nutrition\WaterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The trainee own water log. Every lookup is scoped to the authenticated user (other users entries are 404). */
class WaterController extends Controller
{
    public function __construct(
        private readonly WaterService $water,
        private readonly FoodLogService $log,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);
        $date = $data['date'] ?? $this->log->today($request->user());

        return response()->json(['data' => ['date' => $date, ...$this->water->day($request->user(), $date)]]);
    }

    /** 201 when created, 200 with the existing entry when the same client_entry_id is replayed. */
    public function store(StoreWaterEntryRequest $request): JsonResponse
    {
        $data = $request->validated();
        [$entry, $created] = $this->water->add($request->user(), (int) $data['amount_ml'], $data['date'] ?? null, $data['client_entry_id'] ?? null);

        return (new WaterEntryResource($entry))->response()->setStatusCode($created ? 201 : 200);
    }

    public function destroy(Request $request, int $entry): JsonResponse
    {
        $this->water->delete($request->user(), $entry);

        return response()->json(null, 204);
    }

    public function goal(UpdateWaterGoalRequest $request): JsonResponse
    {
        return response()->json(['data' => ['goal_ml' => $this->water->setGoal($request->user(), (int) $request->validated('goal_ml'))]]);
    }
}
