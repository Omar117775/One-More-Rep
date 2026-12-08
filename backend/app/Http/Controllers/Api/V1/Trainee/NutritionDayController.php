<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\SetMealStatusRequest;
use App\Http\Resources\NutritionMealLogResource;
use App\Services\Nutrition\Food\FoodLogService;
use App\Services\Nutrition\NutritionDayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The trainee own nutrition day (meal checklist). Meals outside the trainee active plan day are 404. */
class NutritionDayController extends Controller
{
    public function __construct(
        private readonly NutritionDayService $day,
        private readonly FoodLogService $log,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->day->day($request->user(), $data['date'] ?? $this->log->today($request->user()))]);
    }

    /** 201 when written, 200 with the existing row when the same status is sent again. */
    public function setStatus(SetMealStatusRequest $request, int $meal): JsonResponse
    {
        $data = $request->validated();
        [$row, $created] = $this->day->setStatus($request->user(), $meal, $data['date'], $data['status'], $data['client_entry_id'] ?? null);

        return (new NutritionMealLogResource($row))->response()->setStatusCode($created ? 201 : 200);
    }

    public function undo(Request $request, int $meal): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $this->day->undo($request->user(), $meal, $data['date']);

        return response()->json(null, 204);
    }
}
