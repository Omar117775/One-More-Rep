<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Enums\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\StoreCardioSessionRequest;
use App\Http\Requests\Trainee\UpdateCardioSessionRequest;
use App\Http\Resources\CardioSessionResource;
use App\Models\CardioSession;
use App\Services\Audit\AuditLogger;
use App\Services\Subscriptions\WorkoutFeatureGate;
use App\Services\Training\PlannedCardioLinkService;
use App\Support\Pagination\PaginationConfig;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CardioSessionController extends Controller
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly PlannedCardioLinkService $plannedLinks,
        private readonly WorkoutFeatureGate $workoutFeature,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        [$from, $to] = $this->dateRange($filters);

        $sessions = CardioSession::query()
            ->where('trainee_id', $request->user()->id)
            ->when($from !== null, fn ($query) => $query->whereBetween('performed_at', [$from->startOfDay(), $to->endOfDay()]))
            ->orderByDesc('performed_at')
            ->orderByDesc('id')
            ->paginate(PaginationConfig::perPage($filters['per_page'] ?? null));

        return CardioSessionResource::collection($sessions)->response();
    }

    public function store(StoreCardioSessionRequest $request): JsonResponse
    {
        $trainee = $request->user();
        $data = $request->validated();
        $clientId = isset($data['client_entry_id']) ? strtolower((string) $data['client_entry_id']) : null;
        $data['client_entry_id'] = $clientId;

        // Replay lookup runs before the feature gate and assertLinkable, so a valid retry never gets 403/422.
        if ($clientId !== null && ($existing = $this->findByClientId($trainee->id, $clientId))) {
            return $this->replay($existing, $data);
        }

        try {
            $session = DB::transaction(function () use ($trainee, $data) {
                if (isset($data['workout_day_cardio_item_id'])) {
                    $this->plannedLinks->assertLinkable($trainee, (int) $data['workout_day_cardio_item_id'], (int) $data['schedule_entry_id']);
                    $this->workoutFeature->assertForProgram($trainee, $this->plannedLinks->programForEntry((int) $data['schedule_entry_id']));
                } else {
                    $this->workoutFeature->assert($trainee); // standalone cardio needs the workout feature
                }

                $session = CardioSession::create([
                    ...$data,
                    'trainee_id' => $trainee->id,
                ]);

                $this->auditLogger->log($trainee, AuditAction::CARDIO_SESSION_CREATED->value, $session, [
                    'activity_type' => $session->activity_type->value,
                    'duration_seconds' => $session->duration_seconds,
                    'workout_day_cardio_item_id' => $session->workout_day_cardio_item_id,
                    'schedule_entry_id' => $session->schedule_entry_id,
                ]);

                return $session;
            });
        } catch (QueryException $exception) {
            // Concurrent completion of the same planned item hit the partial unique index.
            if (str_contains($exception->getMessage(), 'cardio_sessions_planned_unique')) {
                throw ValidationException::withMessages([
                    'workout_day_cardio_item_id' => __('This planned cardio item has already been completed for this schedule entry.'),
                ]);
            }

            // Concurrent first attempts with the same key: the loser re-reads the winner's row.
            if ($exception instanceof UniqueConstraintViolationException
                && $clientId !== null
                && ($existing = $this->findByClientId($trainee->id, $clientId))) {
                return $this->replay($existing, $data);
            }

            // Non-pgsql drivers use a plain unique index, so a soft-deleted row still holds the key: no live
            // row to replay, and never a false 200.
            if ($exception instanceof UniqueConstraintViolationException && $clientId !== null) {
                throw $this->keyConflict();
            }

            throw $exception;
        }

        return (new CardioSessionResource($session))->response()->setStatusCode(201);
    }

    private function findByClientId(int $traineeId, string $clientId): ?CardioSession
    {
        return CardioSession::query()
            ->where('trainee_id', $traineeId)
            ->where('client_entry_id', $clientId)
            ->first();
    }

    /** 200 with the existing row, or 422 when the key was already used for a different request. */
    private function replay(CardioSession $existing, array $data): JsonResponse
    {
        $sameDistance = ! isset($data['distance_km'])
            || ($existing->distance_km !== null && abs((float) $existing->distance_km - (float) $data['distance_km']) < 0.005);

        if ($existing->activity_type->value !== $data['activity_type']
            || $existing->duration_seconds !== (int) $data['duration_seconds']
            || $existing->performed_at?->getTimestamp() !== CarbonImmutable::parse($data['performed_at'])->getTimestamp()
            || (int) $existing->workout_day_cardio_item_id !== (int) ($data['workout_day_cardio_item_id'] ?? 0)
            || (int) $existing->schedule_entry_id !== (int) ($data['schedule_entry_id'] ?? 0)
            || ! $sameDistance) {
            throw $this->keyConflict();
        }

        return (new CardioSessionResource($existing))->response();
    }

    private function keyConflict(): ValidationException
    {
        return ValidationException::withMessages([
            'client_entry_id' => __('This client_entry_id was already used for a different request.'),
        ]);
    }

    public function show(Request $request, CardioSession $cardio): JsonResponse
    {
        $owned = $this->findOwned($request, $cardio);

        return (new CardioSessionResource($owned))->response();
    }

    public function update(UpdateCardioSessionRequest $request, CardioSession $cardio): JsonResponse
    {
        $owned = $this->findOwned($request, $cardio);
        $data = $request->validated();

        if ($owned->workout_day_cardio_item_id === null || $owned->schedule_entry_id === null) {
            $this->workoutFeature->assert($request->user());
        } else {
            $this->workoutFeature->assertForProgram($request->user(), $this->plannedLinks->programForEntry((int) $owned->schedule_entry_id));
        }

        DB::transaction(function () use ($request, $owned, $data) {
            $owned->update($data);

            $this->auditLogger->log($request->user(), AuditAction::CARDIO_SESSION_UPDATED->value, $owned, [
                'activity_type' => $owned->activity_type->value,
                'fields' => array_keys($data),
            ]);
        });

        return (new CardioSessionResource($owned->fresh()))->response();
    }

    public function destroy(Request $request, CardioSession $cardio): JsonResponse
    {
        $owned = $this->findOwned($request, $cardio);

        DB::transaction(function () use ($request, $owned) {
            $this->auditLogger->log($request->user(), AuditAction::CARDIO_SESSION_DELETED->value, $owned, [
                'activity_type' => $owned->activity_type->value,
                'trainee_id' => $owned->trainee_id,
            ]);

            // Soft delete (PRODUCT_DECISIONS_R1 #18): the record is preserved.
            $owned->softDeleteBy($request->user()->id);
        });

        return response()->json(null, 204);
    }

    private function findOwned(Request $request, CardioSession $session): CardioSession
    {
        return CardioSession::query()
            ->where('trainee_id', $request->user()->id)
            ->findOrFail($session->id);
    }

    /**
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable|null}
     */
    private function dateRange(array $filters): array
    {
        if (! isset($filters['from']) && ! isset($filters['to'])) {
            return [null, null];
        }

        $to = isset($filters['to'])
            ? CarbonImmutable::parse($filters['to'])->startOfDay()
            : CarbonImmutable::today();
        $from = isset($filters['from'])
            ? CarbonImmutable::parse($filters['from'])->startOfDay()
            : $to->subDays(29);

        if ($from->gt($to)) {
            throw ValidationException::withMessages([
                'from' => __('The start date must be before or equal to the end date.'),
            ]);
        }

        if ($from->diffInDays($to) + 1 > 366) {
            throw ValidationException::withMessages([
                'from' => __('The cardio range cannot exceed 366 days.'),
            ]);
        }

        return [$from, $to];
    }
}
