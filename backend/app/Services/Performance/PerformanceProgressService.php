<?php

namespace App\Services\Performance;

use App\Models\PersonalRecord;
use App\Models\User;
use App\Services\Training\PersonalRecordService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Real performance progress (owner decision J). Read-only and always scoped to ONE trainee through
 * workout_sets.trainee_id. Only completed sets of live (not deleted), completed sessions count.
 *
 * Comparisons are made only between equivalent configurations of the SAME exercise (by id, so a deleted and
 * re-created custom exercise is a different exercise): reps are compared at the same weight (40 x 8 then 40 x 9
 * is +1, 40 x 8 then 50 x 6 is not compared), bodyweight reps at the same added load, duration at the same
 * distance. The previous value comes from a window function (LAG) partitioned by the configuration.
 */
class PerformanceProgressService
{
    public const HISTORY_DEFAULT = 30;

    public const HISTORY_MAX = 100;

    public const PERIODS = ['week' => 7, 'month' => 30, '90d' => 90];

    /**
     * Keyset page of completed sets, newest first. The cursor is opaque (performed_at + id of the last row).
     *
     * @return array{data: list<array<string, mixed>>, next_cursor: ?string, per_page: int}
     */
    public function history(User $trainee, int $exerciseId, int $perPage, ?string $cursor): array
    {
        $perPage = max(1, min($perPage, self::HISTORY_MAX));

        $query = DB::table('workout_sets as s')
            ->join('workout_sessions as ws', 'ws.id', '=', 's.workout_session_id')
            ->where('s.trainee_id', $trainee->id)
            ->whereColumn('ws.trainee_id', 's.trainee_id')
            ->where('s.exercise_id', $exerciseId)
            ->where('s.is_completed', true)
            ->whereNotNull('ws.completed_at')
            ->whereNull('ws.deleted_at')
            ->orderByDesc('s.performed_at')
            ->orderByDesc('s.id')
            ->limit($perPage + 1)
            ->select([
                's.id', 's.workout_session_id', 's.exercise_id', 's.exercise_name_snapshot', 's.set_number', 's.metric_type',
                's.weight_kg', 's.added_load_kg', 's.reps', 's.duration_seconds', 's.distance_km', 's.performed_at', 's.notes', 's.revision_count',
                'ws.program_name_snapshot',
            ]);

        if ($cursor !== null) {
            [$at, $id] = $this->decodeCursor($cursor);
            $query->where(fn ($q) => $q->where('s.performed_at', '<', $at)->orWhere(fn ($q2) => $q2->where('s.performed_at', $at)->where('s.id', '<', $id)));
        }

        $rows = $query->get();
        $hasMore = $rows->count() > $perPage;
        $page = $rows->take($perPage);
        $last = $page->last();

        return [
            'data' => $page->map(fn ($r) => [
                'set_id' => (int) $r->id,
                'session_id' => (int) $r->workout_session_id,
                'exercise_id' => (int) $r->exercise_id,
                'exercise_name' => $r->exercise_name_snapshot,
                'program_name' => $r->program_name_snapshot,
                'set_number' => (int) $r->set_number,
                'metric_type' => $r->metric_type,
                'weight_kg' => $this->decimal($r->weight_kg),
                'added_load_kg' => $this->decimal($r->added_load_kg),
                'reps' => $r->reps === null ? null : (int) $r->reps,
                'duration_seconds' => $r->duration_seconds === null ? null : (int) $r->duration_seconds,
                'distance_km' => $this->decimal($r->distance_km),
                'performed_at' => $this->iso($r->performed_at),
                'notes' => $r->notes,
                'revision_count' => (int) $r->revision_count,
            ])->values()->all(),
            'next_cursor' => $hasMore && $last !== null ? $this->encodeCursor((string) $last->performed_at, (int) $last->id) : null,
            'per_page' => $perPage,
        ];
    }

    /**
     * "Last time" pre-fill: per requested exercise, the sets of the most recent COMPLETED session (live, not deleted)
     * of this trainee. In-progress sessions (completed_at NULL) are excluded. One query: DENSE_RANK over the sessions
     * of each exercise (newest completion first, session id as tie-break) keeps rank 1. Exercises never done are omitted.
     *
     * @param  list<int>  $exerciseIds
     * @return list<array<string, mixed>>
     */
    public function lastPerformance(User $trainee, array $exerciseIds): array
    {
        $exerciseIds = array_values(array_unique(array_map('intval', $exerciseIds)));

        if ($exerciseIds === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($exerciseIds), '?'));

        $rows = DB::select(
            "SELECT t.* FROM (
                SELECT s.id, s.workout_session_id, s.exercise_id, s.set_number, s.metric_type, s.weight_kg, s.added_load_kg,
                    s.reps, s.duration_seconds, s.distance_km, s.performed_at, ws.completed_at AS session_completed_at,
                    DENSE_RANK() OVER (PARTITION BY s.exercise_id ORDER BY ws.completed_at DESC, ws.id DESC) AS rnk
                FROM workout_sets s
                INNER JOIN workout_sessions ws ON ws.id = s.workout_session_id AND ws.trainee_id = s.trainee_id
                WHERE s.trainee_id = ? AND s.exercise_id IN ({$in}) AND s.is_completed = ?
                    AND ws.completed_at IS NOT NULL AND ws.deleted_at IS NULL
            ) t WHERE t.rnk = 1 ORDER BY t.exercise_id, t.set_number, t.id",
            [$trainee->id, ...$exerciseIds, true],
        );

        $grouped = [];
        foreach ($rows as $r) {
            $grouped[(int) $r->exercise_id]['session_id'] = (int) $r->workout_session_id;
            $grouped[(int) $r->exercise_id]['performed_at'] = $this->iso($r->session_completed_at);
            $grouped[(int) $r->exercise_id]['sets'][] = [
                'set_number' => (int) $r->set_number,
                'metric_type' => $r->metric_type,
                'weight_kg' => $this->decimal($r->weight_kg),
                'added_load_kg' => $this->decimal($r->added_load_kg),
                'reps' => $r->reps === null ? null : (int) $r->reps,
                'duration_seconds' => $r->duration_seconds === null ? null : (int) $r->duration_seconds,
                'distance_km' => $this->decimal($r->distance_km),
                'performed_at' => $this->iso($r->performed_at),
            ];
        }

        $out = [];
        foreach ($grouped as $exerciseId => $g) {
            $out[] = ['exercise_id' => $exerciseId] + $g;
        }

        return $out;
    }

    /**
     * Per-session aggregates of the last `$sessions` sessions (oldest first), each with deltas against the previous
     * session that has the SAME configuration.
     *
     * @return array<string, mixed>
     */
    public function progress(User $trainee, int $exerciseId, int $sessions): array
    {
        $sessions = max(1, min($sessions, 50));

        // One row per (session, configuration), restricted in SQL to the last N+1 sessions that contain the exercise
        // (the extra one gives the oldest returned session its previous value). A configuration last done more than N
        // sessions earlier therefore has no delta.
        $rows = DB::select(
            'SELECT t.*,
                LAG(t.best_reps) OVER (PARTITION BY t.cfg ORDER BY t.started_at, t.session_id) AS prev_reps,
                LAG(t.best_duration) OVER (PARTITION BY t.cfg ORDER BY t.started_at, t.session_id) AS prev_duration
             FROM (
                SELECT s.workout_session_id AS session_id, ws.started_at AS started_at, ws.program_name_snapshot AS program_name,
                    s.metric_type AS metric_type, s.weight_kg AS weight_kg, s.added_load_kg AS added_load_kg, s.distance_km AS distance_km,
                    s.metric_type || \'|\' || COALESCE(CAST(s.weight_kg AS TEXT), \'\') || \'|\' || COALESCE(CAST(s.added_load_kg AS TEXT), \'\') || \'|\' || COALESCE(CAST(s.distance_km AS TEXT), \'\') AS cfg,
                    COUNT(*) AS sets, MAX(s.reps) AS best_reps, SUM(COALESCE(s.reps, 0)) AS total_reps,
                    MAX(s.duration_seconds) AS longest_duration, MIN(s.duration_seconds) AS best_duration,
                    SUM(COALESCE(s.reps, 0) * COALESCE(s.weight_kg, 0)) AS weight_volume,
                    SUM(COALESCE(s.reps, 0) * COALESCE(s.added_load_kg, 0)) AS load_volume,
                    MAX(CASE WHEN s.metric_type = \'weight_reps\' AND s.weight_kg > 0 AND s.reps BETWEEN ? AND ? THEN s.weight_kg * (30 + s.reps) / 30.0 END) AS e1rm
                FROM workout_sets s
                JOIN workout_sessions ws ON ws.id = s.workout_session_id
                WHERE s.trainee_id = ? AND ws.trainee_id = s.trainee_id AND s.exercise_id = ? AND s.is_completed = ?
                    AND ws.completed_at IS NOT NULL AND ws.deleted_at IS NULL
                    AND s.workout_session_id IN (
                        SELECT ws2.id FROM workout_sessions ws2
                        WHERE ws2.trainee_id = ? AND ws2.completed_at IS NOT NULL AND ws2.deleted_at IS NULL
                            AND EXISTS (SELECT 1 FROM workout_sets s2 WHERE s2.workout_session_id = ws2.id AND s2.trainee_id = ws2.trainee_id AND s2.exercise_id = ? AND s2.is_completed = ?)
                        ORDER BY ws2.started_at DESC, ws2.id DESC LIMIT ?
                    )
                GROUP BY s.workout_session_id, ws.started_at, ws.program_name_snapshot, s.metric_type, s.weight_kg, s.added_load_kg, s.distance_km
             ) t
             ORDER BY t.started_at, t.session_id',
            [PersonalRecordService::EPLEY_MIN_REPS, PersonalRecordService::EPLEY_MAX_REPS, $trainee->id, $exerciseId, true, $trainee->id, $exerciseId, true, $sessions + 1],
        );

        // Group the configuration rows by session (chronological).
        $bySession = [];
        foreach ($rows as $row) {
            $bySession[$row->session_id]['session_id'] = (int) $row->session_id;
            $bySession[$row->session_id]['performed_at'] = $this->iso($row->started_at);
            $bySession[$row->session_id]['program_name'] = $row->program_name;
            $bySession[$row->session_id]['rows'][] = $row;
        }

        $list = array_values($bySession);
        $window = array_slice($list, -$sessions);
        $previous = null;
        $out = [];

        // The session before the window is needed for the session-level max-weight / 1RM deltas.
        $beforeWindow = count($list) > $sessions ? $list[count($list) - $sessions - 1] : null;
        $previous = $beforeWindow === null ? null : $this->sessionTotals($beforeWindow['rows']);

        foreach ($window as $session) {
            $totals = $this->sessionTotals($session['rows']);

            $out[] = [
                'session_id' => $session['session_id'],
                'performed_at' => $session['performed_at'],
                'program_name' => $session['program_name'],
                'sets' => $totals['sets'],
                'volume_kg' => $totals['volume_kg'],
                'max_weight_kg' => $totals['max_weight_kg'],
                'max_weight_delta_kg' => $this->delta($totals['max_weight_kg'], $previous['max_weight_kg'] ?? null),
                'estimated_1rm_kg' => $totals['estimated_1rm_kg'],
                'estimated_1rm_delta_kg' => $this->delta($totals['estimated_1rm_kg'], $previous['estimated_1rm_kg'] ?? null),
                'configurations' => array_map(fn ($row) => $this->configuration($row), $session['rows']),
            ];

            $previous = $totals;
        }

        $records = PersonalRecord::query()->with('exercise:id,name')->where('trainee_id', $trainee->id)->where('exercise_id', $exerciseId)->orderBy('record_type')->get();

        return [
            'exercise_id' => $exerciseId,
            'sessions' => $out,
            'personal_records' => $records->map(fn (PersonalRecord $r) => [
                'record_type' => $r->record_type->value,
                'value' => $r->value,
                'reps' => $r->reps,
                'workout_session_id' => $r->workout_session_id,
                'workout_set_id' => $r->workout_set_id,
                'achieved_at' => $r->achieved_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /**
     * Totals for a rolling period: sets, reps, volume, frequency and the personal records achieved in it.
     *
     * @return array<string, mixed>
     */
    public function summary(User $trainee, string $period): array
    {
        $days = self::PERIODS[$period] ?? throw ValidationException::withMessages(['period' => __('The period must be week, month or 90d.')]);
        $now = CarbonImmutable::now();
        $from = $now->subDays($days);

        $base = fn () => DB::table('workout_sets as s')
            ->join('workout_sessions as ws', 'ws.id', '=', 's.workout_session_id')
            ->where('s.trainee_id', $trainee->id)
            ->whereColumn('ws.trainee_id', 's.trainee_id')
            ->where('s.is_completed', true)
            ->whereNotNull('ws.completed_at')
            ->whereNull('ws.deleted_at')
            ->where('s.performed_at', '>=', $from)
            ->where('s.performed_at', '<=', $now);

        $totals = $base()->selectRaw('COUNT(*) as sets, COALESCE(SUM(s.reps), 0) as reps, COALESCE(SUM(COALESCE(s.reps, 0) * (COALESCE(s.weight_kg, 0) + COALESCE(s.added_load_kg, 0))), 0) as volume, COUNT(DISTINCT s.workout_session_id) as sessions')->first();

        $dates = $base()->select('s.performed_at')->get()->map(fn ($r) => substr($this->iso($r->performed_at) ?? '', 0, 10))->unique()->count();

        $byExercise = $base()
            ->groupBy('s.exercise_id')
            ->selectRaw('s.exercise_id as exercise_id, MAX(s.exercise_name_snapshot) as exercise_name, COUNT(*) as sets, COALESCE(SUM(s.reps), 0) as reps, COALESCE(SUM(COALESCE(s.reps, 0) * (COALESCE(s.weight_kg, 0) + COALESCE(s.added_load_kg, 0))), 0) as volume')
            ->orderByRaw('volume DESC, sets DESC, s.exercise_id')
            ->limit(10)
            ->get();

        $records = PersonalRecord::query()->with('exercise:id,name')
            ->where('trainee_id', $trainee->id)
            ->where('achieved_at', '>=', $from)
            ->orderByDesc('achieved_at')->orderBy('id')->limit(50)->get();

        return [
            'period' => $period,
            'from' => $from->toIso8601String(),
            'to' => $now->toIso8601String(),
            'sets' => (int) $totals->sets,
            'reps' => (int) $totals->reps,
            'volume_kg' => round((float) $totals->volume, 2),
            'sessions' => (int) $totals->sessions,
            'active_days' => $dates,
            'sessions_per_week' => round(((int) $totals->sessions) / ($days / 7), 2),
            'top_exercises' => $byExercise->map(fn ($r) => [
                'exercise_id' => (int) $r->exercise_id,
                'exercise_name' => $r->exercise_name,
                'sets' => (int) $r->sets,
                'reps' => (int) $r->reps,
                'volume_kg' => round((float) $r->volume, 2),
            ])->all(),
            'personal_records' => $records->map(fn (PersonalRecord $r) => [
                'exercise_id' => $r->exercise_id,
                'exercise_name' => $r->exercise?->name,
                'record_type' => $r->record_type->value,
                'value' => $r->value,
                'reps' => $r->reps,
                'achieved_at' => $r->achieved_at?->toIso8601String(),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function configuration(object $row): array
    {
        $type = $row->metric_type;
        $repsDelta = $row->prev_reps === null || $row->best_reps === null ? null : (int) $row->best_reps - (int) $row->prev_reps;
        $durationDelta = $row->prev_duration === null || $row->best_duration === null ? null : (int) $row->best_duration - (int) $row->prev_duration;

        return [
            'metric_type' => $type,
            'weight_kg' => $this->decimal($row->weight_kg),
            'added_load_kg' => $this->decimal($row->added_load_kg),
            'distance_km' => $this->decimal($row->distance_km),
            'sets' => (int) $row->sets,
            'best_reps' => $row->best_reps === null ? null : (int) $row->best_reps,
            'total_reps' => (int) $row->total_reps,
            // Reps at the same weight (or added load): +1 for 40 x 8 then 40 x 9; null when never done at this load before.
            'reps_delta' => in_array($type, ['weight_reps', 'bodyweight_reps'], true) ? $repsDelta : null,
            // Duration: for distance_duration the best (shortest) time at the same distance, negative is faster;
            // for plain duration the longest hold, positive is longer.
            'best_duration_seconds' => $type === 'distance_duration' ? ($row->best_duration === null ? null : (int) $row->best_duration) : ($row->longest_duration === null ? null : (int) $row->longest_duration),
            'duration_delta_seconds' => $type === 'distance_duration' ? $durationDelta : null,
            'volume_kg' => round((float) $row->weight_volume + (float) $row->load_volume, 2),
        ];
    }

    /**
     * @param  list<object>  $rows
     * @return array{sets: int, volume_kg: float, max_weight_kg: ?float, estimated_1rm_kg: ?float}
     */
    private function sessionTotals(array $rows): array
    {
        $weights = array_filter(array_map(fn ($r) => $r->metric_type === 'weight_reps' && $r->weight_kg !== null ? (float) $r->weight_kg : null, $rows), fn ($w) => $w !== null && $w > 0);
        $e1rms = array_filter(array_map(fn ($r) => $r->e1rm === null ? null : (float) $r->e1rm, $rows), fn ($v) => $v !== null);

        return [
            'sets' => (int) array_sum(array_map(fn ($r) => (int) $r->sets, $rows)),
            'volume_kg' => round((float) array_sum(array_map(fn ($r) => (float) $r->weight_volume + (float) $r->load_volume, $rows)), 2),
            'max_weight_kg' => $weights === [] ? null : round(max($weights), 2),
            'estimated_1rm_kg' => $e1rms === [] ? null : round(max($e1rms), 2),
        ];
    }

    private function delta(?float $current, ?float $previous): ?float
    {
        return $current === null || $previous === null ? null : round($current - $previous, 2);
    }

    private function decimal(mixed $value): ?string
    {
        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }

    private function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value, 'UTC')->toIso8601String();
    }

    private function encodeCursor(string $performedAt, int $id): string
    {
        return rtrim(strtr(base64_encode(json_encode(['t' => $performedAt, 'i' => $id], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }

    /**
     * Strict: base64url JSON {t: "Y-m-d H:i:s", i: positive int}. The timestamp is parsed and must round-trip to the
     * same string, so tampered or malformed values are a 422 and never reach the query.
     *
     * @return array{0: string, 1: int}
     */
    private function decodeCursor(string $cursor): array
    {
        $invalid = ValidationException::withMessages(['cursor' => __('The cursor is invalid.')]);

        if (preg_match('/^[A-Za-z0-9_-]{1,200}$/', $cursor) !== 1) {
            throw $invalid;
        }

        $decoded = json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true);

        if (! is_array($decoded) || ! is_string($decoded['t'] ?? null) || ! is_int($decoded['i'] ?? null) || $decoded['i'] < 1) {
            throw $invalid;
        }

        try {
            $at = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $decoded['t'], 'UTC');
        } catch (\Throwable) {
            throw $invalid;
        }

        if ($at === false || $at->format('Y-m-d H:i:s') !== $decoded['t'] || $at->year < 2000 || $at->year > 2100) {
            throw $invalid;
        }

        return [$decoded['t'], $decoded['i']];
    }
}
