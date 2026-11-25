<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\StoreFoodLogEntryRequest;
use App\Http\Requests\Trainee\UpdateFoodLogEntryRequest;
use App\Http\Resources\FoodLogEntryResource;
use App\Models\FoodLogEntry;
use App\Services\Nutrition\Food\FoodLogService;
use App\Services\Nutrition\Food\FoodLogSummary;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The trainee own food log. Every lookup is scoped to the authenticated user (other users entries are 404). */
class FoodLogController extends Controller
{
    public function __construct(
        private readonly FoodLogService $log,
        private readonly FoodLogSummary $summary,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $date = $this->date($request);
        $entries = $this->log->entriesOn($request->user(), $date)->loadMissing(FoodLogEntry::ARABIC_NAME_RELATIONS);

        return response()->json([
            'data' => [
                'date' => $date,
                'entries' => FoodLogEntryResource::collection($entries)->resolve($request),
                'totals' => $this->log->totals($entries),
            ],
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->summary->forDate($request->user(), $this->date($request))]);
    }

    /** 201 when created, 200 with the existing entry when the same client_entry_id is replayed. */
    public function store(StoreFoodLogEntryRequest $request): JsonResponse
    {
        [$entry, $created] = $this->log->create($request->user(), $request->validated());

        return (new FoodLogEntryResource($entry->loadMissing(FoodLogEntry::ARABIC_NAME_RELATIONS)))->response()->setStatusCode($created ? 201 : 200);
    }

    public function update(UpdateFoodLogEntryRequest $request, int $entry): JsonResponse
    {
        $updated = $this->log->update($request->user(), $entry, $request->validated());

        return (new FoodLogEntryResource($updated->loadMissing(FoodLogEntry::ARABIC_NAME_RELATIONS)))->response();
    }

    public function destroy(Request $request, int $entry): JsonResponse
    {
        $this->log->delete($request->user(), $entry);

        return response()->json(null, 204);
    }

    private function date(Request $request): string
    {
        $data = $request->validate(['date' => ['sometimes', 'date_format:Y-m-d']]);

        return $data['date'] ?? $this->log->today($request->user());
    }
}
