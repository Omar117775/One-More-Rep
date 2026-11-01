<?php

namespace App\Services\Training;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\ExerciseRequestStatus;
use App\Models\Exercise;
use App\Models\ExerciseRequest;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ExerciseRequestService
{
    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * @param  array{name: string, muscle_group: string, equipment?: string|null, instructions?: string|null, justification?: string|null}  $data
     */
    public function submit(User $coach, array $data): ExerciseRequest
    {
        $name = trim((string) $data['name']);

        $this->assertNoPublicDuplicate($name, 'name');

        $pendingDuplicate = ExerciseRequest::query()
            ->where('requested_by', $coach->id)
            ->where('status', ExerciseRequestStatus::PENDING->value)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($pendingDuplicate) {
            throw ValidationException::withMessages([
                'name' => 'You already have a pending request for this exercise.',
            ]);
        }

        try {
            return $this->createPending($coach, $data, $name);
        } catch (UniqueConstraintViolationException) {
            // Lost a race with an identical concurrent submission (partial unique index).
            throw ValidationException::withMessages([
                'name' => 'You already have a pending request for this exercise.',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createPending(User $coach, array $data, string $name): ExerciseRequest
    {
        return DB::transaction(function () use ($coach, $data, $name) {
            $request = new ExerciseRequest;
            $request->fill([...Arr::only($data, ['muscle_group', 'equipment', 'instructions', 'justification']), 'name' => $name]);
            $request->requested_by = $coach->id;
            $request->status = ExerciseRequestStatus::PENDING;
            $request->save();

            $this->auditLogger->log($coach, AuditAction::EXERCISE_REQUEST_SUBMITTED->value, $request, [
                'request_id' => $request->id,
                'status' => ExerciseRequestStatus::PENDING->value,
            ]);

            return $request->fresh();
        });
    }

    /**
     * Approve a pending request, creating the public exercise. The request row is locked so
     * concurrent or repeated approvals can never create a second exercise.
     *
     * @param  array{name?: string, muscle_group?: string, equipment?: string|null, instructions?: string|null}  $overrides
     */
    public function approve(User $admin, ExerciseRequest $request, array $overrides = []): ExerciseRequest
    {
        return DB::transaction(function () use ($admin, $request, $overrides) {
            $locked = $this->lockPending($request);

            $content = [
                'name' => $locked->name,
                'muscle_group' => $locked->muscle_group,
                'equipment' => $locked->equipment,
                'instructions' => $locked->instructions,
                ...Arr::only($overrides, ['name', 'muscle_group', 'equipment', 'instructions']),
            ];
            $content['name'] = trim((string) $content['name']);

            // Two different pending requests may share a name; serialise their approvals.
            ExerciseService::lockPublicName($content['name']);
            $this->assertNoPublicDuplicate($content['name'], 'name');

            $exercise = Exercise::create([
                ...$content,
                'created_by' => $admin->id,
                'is_public' => true,
            ]);

            $locked->status = ExerciseRequestStatus::APPROVED;
            $locked->reviewed_by = $admin->id;
            $locked->reviewed_at = now();
            $locked->approved_exercise_id = $exercise->id;
            $locked->save();

            $this->auditLogger->log($admin, AuditAction::EXERCISE_REQUEST_APPROVED->value, $locked, [
                'request_id' => $locked->id,
                'exercise_id' => $exercise->id,
                'requested_by' => $locked->requested_by,
                'status' => ExerciseRequestStatus::APPROVED->value,
            ]);

            return $locked->fresh();
        });
    }

    public function reject(User $admin, ExerciseRequest $request, string $reason): ExerciseRequest
    {
        $reason = trim($reason);

        if ($reason === '' || mb_strlen($reason) > 1000) {
            throw ValidationException::withMessages([
                'reason' => 'A rejection reason of at most 1000 characters is required.',
            ]);
        }

        return DB::transaction(function () use ($admin, $request, $reason) {
            $locked = $this->lockPending($request);

            $locked->status = ExerciseRequestStatus::REJECTED;
            $locked->reviewed_by = $admin->id;
            $locked->reviewed_at = now();
            $locked->rejection_reason = $reason;
            $locked->save();

            $this->auditLogger->log($admin, AuditAction::EXERCISE_REQUEST_REJECTED->value, $locked, [
                'request_id' => $locked->id,
                'requested_by' => $locked->requested_by,
                'status' => ExerciseRequestStatus::REJECTED->value,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array{status?: string, requested_by?: int}  $filters
     */
    public function listQuery(array $filters): Builder
    {
        return ExerciseRequest::query()
            ->when(isset($filters['requested_by']), fn (Builder $q) => $q->where('requested_by', $filters['requested_by']))
            ->when(isset($filters['status']), fn (Builder $q) => $q->where('status', $filters['status']))
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    private function lockPending(ExerciseRequest $request): ExerciseRequest
    {
        $locked = ExerciseRequest::query()->lockForUpdate()->findOrFail($request->id);

        if ($locked->status !== ExerciseRequestStatus::PENDING) {
            throw new ConflictHttpException('This exercise request has already been reviewed.');
        }

        return $locked;
    }

    private function assertNoPublicDuplicate(string $name, string $field): void
    {
        $exists = Exercise::query()
            ->where('is_public', true)
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                $field => 'An approved exercise with this name already exists.',
            ]);
        }
    }
}
