<?php

namespace App\Http\Controllers\Api\V1\Trainee;

use App\Enums\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trainee\StoreBodyMeasurementRequest;
use App\Http\Requests\Trainee\UpdateBodyMeasurementRequest;
use App\Http\Resources\BodyMeasurementResource;
use App\Models\BodyMeasurement;
use App\Services\Audit\AuditLogger;
use App\Support\Pagination\PaginationConfig;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProgressController extends Controller
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = PaginationConfig::perPage($request->integer('per_page') ?: null);

        $measurements = BodyMeasurement::query()
            ->where('trainee_id', $request->user()->id)
            ->orderByDesc('measured_on')
            ->orderByDesc('id')
            ->paginate($perPage);

        return BodyMeasurementResource::collection($measurements)->response();
    }

    public function store(StoreBodyMeasurementRequest $request): JsonResponse
    {
        $trainee = $request->user();
        $data = $request->validated();
        $clientId = isset($data['client_entry_id']) ? strtolower((string) $data['client_entry_id']) : null;
        $data['client_entry_id'] = $clientId;

        if ($clientId !== null && ($existing = $this->findByClientId($trainee->id, $clientId))) {
            return $this->replay($existing, $data);
        }

        try {
            $measurement = DB::transaction(function () use ($request, $trainee, $data) {
                $measurement = BodyMeasurement::create([
                    ...$data,
                    'trainee_id' => $trainee->id,
                ]);

                $this->auditLogger->log($trainee, AuditAction::BODY_MEASUREMENT_CREATED->value, $measurement, [
                    'trainee_id' => $trainee->id,
                    'fields' => array_keys($request->validated()),
                ]);

                return $measurement;
            });
        } catch (UniqueConstraintViolationException $exception) {
            // Concurrent first attempts with the same key: the loser re-reads the winner's row.
            if ($clientId !== null && ($existing = $this->findByClientId($trainee->id, $clientId))) {
                return $this->replay($existing, $data);
            }

            // Non-pgsql drivers use a plain unique index, so a soft-deleted row still holds the key: no live
            // row to replay, and never a false 200.
            if ($clientId !== null) {
                throw $this->keyConflict();
            }

            throw $exception;
        }

        return (new BodyMeasurementResource($measurement))->response()->setStatusCode(201);
    }

    private function findByClientId(int $traineeId, string $clientId): ?BodyMeasurement
    {
        return BodyMeasurement::query()
            ->where('trainee_id', $traineeId)
            ->where('client_entry_id', $clientId)
            ->first();
    }

    /** 200 with the existing row, or 422 when the key was already used for a different request. */
    private function replay(BodyMeasurement $existing, array $data): JsonResponse
    {
        $same = $existing->measured_on?->toDateString() === CarbonImmutable::parse($data['measured_on'])->toDateString();

        foreach (['weight_kg', 'body_fat_percentage', 'waist_cm', 'chest_cm', 'arm_cm'] as $field) {
            $sent = $data[$field] ?? null;
            $stored = $existing->{$field};
            $same = $same && ($sent === null || $stored === null
                ? $sent === null && $stored === null
                : abs((float) $stored - (float) $sent) < 0.005);
        }

        if (! $same) {
            throw $this->keyConflict();
        }

        return (new BodyMeasurementResource($existing))->response();
    }

    private function keyConflict(): ValidationException
    {
        return ValidationException::withMessages([
            'client_entry_id' => __('This client_entry_id was already used for a different request.'),
        ]);
    }

    public function show(Request $request, BodyMeasurement $measurement): JsonResponse
    {
        $this->assertOwned($request, $measurement);

        return (new BodyMeasurementResource($measurement))->response();
    }

    public function update(UpdateBodyMeasurementRequest $request, BodyMeasurement $measurement): JsonResponse
    {
        $this->assertOwned($request, $measurement);

        $data = $request->validated();
        $measurementFields = ['weight_kg', 'body_fat_percentage', 'waist_cm', 'chest_cm', 'arm_cm'];

        $merged = array_merge(
            $measurement->only($measurementFields),
            array_intersect_key($data, array_flip($measurementFields)),
        );

        if (count(array_filter($merged, fn ($value) => $value !== null)) === 0) {
            throw ValidationException::withMessages([
                'measurements' => __('At least one measurement value is required.'),
            ]);
        }

        DB::transaction(function () use ($request, $measurement, $data, $measurementFields) {
            $measurement->update($data);

            $this->auditLogger->log($request->user(), AuditAction::BODY_MEASUREMENT_UPDATED->value, $measurement, [
                'trainee_id' => $measurement->trainee_id,
                'fields' => array_values(array_intersect(array_keys($data), $measurementFields)),
            ]);
        });

        return (new BodyMeasurementResource($measurement->fresh()))->response();
    }

    public function destroy(Request $request, BodyMeasurement $measurement): JsonResponse
    {
        $this->assertOwned($request, $measurement);

        DB::transaction(function () use ($request, $measurement) {
            $this->auditLogger->log($request->user(), AuditAction::BODY_MEASUREMENT_DELETED->value, $measurement, [
                'trainee_id' => $measurement->trainee_id,
            ]);

            // Soft delete (PRODUCT_DECISIONS_R1 #18): the record is preserved.
            $measurement->softDeleteBy($request->user()->id);
        });

        return response()->json(null, 204);
    }

    private function assertOwned(Request $request, BodyMeasurement $measurement): void
    {
        abort_unless($measurement->trainee_id === $request->user()->id, 404);
    }
}
