<?php

namespace App\Services\Relationships;

use App\Enums\Enums\AuditAction;
use App\Enums\Enums\RelationshipStatus;
use App\Enums\Enums\RelationshipType;
use App\Models\CoachTraineeRelationship;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Training\WorkoutProgramService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resolves legacy data where a trainee has more than one active coach relationship.
 * Nothing is deleted: losing rows are ended, their coach's active workout assignments
 * for that trainee are ended, and every ended relationship is audited.
 */
class DuplicateActiveRelationshipResolver
{
    public const REASON = 'duplicate_active_relationship_cleanup';

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly WorkoutProgramService $programs,
    ) {}

    /**
     * Read-only plan, one entry per trainee that currently has several active rows.
     *
     * @return list<array{trainee_id: int, active: list<array{id: int, coach_id: int, type: string}>, retained_id: int, end_ids: list<int>}>
     */
    public function plan(): array
    {
        $traineeIds = CoachTraineeRelationship::query()
            ->where('status', RelationshipStatus::ACTIVE)
            ->select('trainee_id')
            ->groupBy('trainee_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('trainee_id')
            ->pluck('trainee_id');

        $plan = [];

        foreach ($traineeIds as $traineeId) {
            $rows = CoachTraineeRelationship::query()
                ->where('trainee_id', $traineeId)
                ->where('status', RelationshipStatus::ACTIVE)
                ->get();

            $plan[] = $this->describe((int) $traineeId, $rows);
        }

        return $plan;
    }

    /**
     * Apply the cleanup, one transaction per trainee, recomputed under lock.
     *
     * @return int number of relationships ended
     */
    public function apply(): int
    {
        $ended = 0;

        foreach ($this->plan() as $entry) {
            $ended += DB::transaction(fn () => $this->resolveTrainee($entry['trainee_id']), 3);
        }

        return $ended;
    }

    private function resolveTrainee(int $traineeId): int
    {
        // Lock order matches RelationshipService: trainee, then relationships.
        User::query()->whereKey($traineeId)->lockForUpdate()->first();

        $rows = CoachTraineeRelationship::query()
            ->where('trainee_id', $traineeId)
            ->where('status', RelationshipStatus::ACTIVE)
            ->lockForUpdate()
            ->get();

        if ($rows->count() < 2) {
            return 0;
        }

        $retained = $this->retained($rows);
        $count = 0;

        foreach ($rows->where('id', '!=', $retained->id) as $row) {
            $endedAt = now();

            $row->update([
                'status' => RelationshipStatus::ENDED,
                'ended_at' => $endedAt,
            ]);

            // Same coach as the retained row: the trainee keeps that coach, so their assignments stay active.
            if ((int) $row->coach_id !== (int) $retained->coach_id) {
                $this->programs->endActiveForRelationship(null, $row->coach_id, $row->trainee_id);
            }

            $this->auditLogger->log(null, AuditAction::COACH_RELATIONSHIP_DUPLICATE_RESOLVED->value, $row, [
                'trainee_id' => $row->trainee_id,
                'coach_id' => $row->coach_id,
                'relationship_id' => $row->id,
                'relationship_type' => $row->relationship_type?->value,
                'retained_relationship_id' => $retained->id,
                'ended_at' => $endedAt->toIso8601String(),
                'reason' => self::REASON,
                'source' => 'console',
            ]);

            $count++;
        }

        return $count;
    }

    /**
     * @param  Collection<int, CoachTraineeRelationship>  $rows
     */
    private function describe(int $traineeId, Collection $rows): array
    {
        $retained = $this->retained($rows);
        $ordered = $rows->sortBy('id')->values();

        return [
            'trainee_id' => $traineeId,
            'active' => $ordered->map(fn (CoachTraineeRelationship $row) => [
                'id' => $row->id,
                'coach_id' => $row->coach_id,
                'type' => (string) $row->relationship_type?->value,
            ])->all(),
            'retained_id' => $retained->id,
            'end_ids' => $ordered->where('id', '!=', $retained->id)->pluck('id')->values()->all(),
        ];
    }

    /**
     * Prefer primary; then oldest started_at (nulls last), created_at, lowest id.
     *
     * @param  Collection<int, CoachTraineeRelationship>  $rows
     */
    private function retained(Collection $rows): CoachTraineeRelationship
    {
        $primary = $rows->filter(fn (CoachTraineeRelationship $row) => $row->relationship_type === RelationshipType::PRIMARY);
        $candidates = $primary->isNotEmpty() ? $primary : $rows;

        return $candidates->sort(function (CoachTraineeRelationship $a, CoachTraineeRelationship $b) {
            return [$a->started_at === null ? 1 : 0, $a->started_at?->getTimestamp() ?? 0, $a->created_at?->getTimestamp() ?? 0, $a->id]
                <=> [$b->started_at === null ? 1 : 0, $b->started_at?->getTimestamp() ?? 0, $b->created_at?->getTimestamp() ?? 0, $b->id];
        })->first();
    }
}
