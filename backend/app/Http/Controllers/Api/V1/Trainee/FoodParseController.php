<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\ConfirmFoodParseRequest;
use App\Http\Requests\Trainee\ParseFoodTextRequest;
use App\Http\Resources\FoodLogEntryResource;
use App\Models\FoodLogEntry;
use App\Services\AI\FoodParse\FoodParseConfirmService;
use App\Services\AI\FoodParse\FoodParseService;
use App\Services\Nutrition\Food\FoodLogService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/** AI food description: parse (saves nothing) and confirm (the only save). See docs/architecture/AI_FOOD_PARSING.md. */
class FoodParseController extends Controller
{
    public function parse(ParseFoodTextRequest $request, FoodParseService $parser): JsonResponse
    {
        $data = $request->validated();

        return response()->json($parser->parse(
            $request->user(),
            (string) $data['text'],
            $data['meal'] ?? null,
            $data['date'] ?? null,
            (string) $request->attributes->get('request_id'),
        ));
    }

    /** 201 when at least one entry was created, 200 when everything was an idempotent replay. */
    public function confirm(ConfirmFoodParseRequest $request, FoodParseConfirmService $confirmer, FoodLogService $log): JsonResponse
    {
        $result = $confirmer->confirm($request->user(), $request->validated());
        $dayEntries = $log->entriesOn($request->user(), $result['date']);

        return response()->json([
            'data' => [
                'date' => $result['date'],
                'entries' => FoodLogEntryResource::collection(
                    (new Collection($result['entries']))->loadMissing(FoodLogEntry::ARABIC_NAME_RELATIONS)
                )->resolve($request),
                'totals' => $log->totals($dayEntries),
            ],
        ], $result['created'] ? 201 : 200);
    }
}
