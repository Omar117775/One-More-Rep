<?php

namespace App\Services\Coaching;

use App\Enums\Enums\CoachService;
use App\Models\User;
use App\Support\RequestMemo;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for "may this coach act on this trainee for this service": an active
 * relationship (coach, trainee) AND a non-revoked entitlement for the service covering the instant.
 * One EXISTS query; no cached state. An ended relationship leaves entitlement rows inert.
 */
class CoachServiceAccess
{
    public function allows(User $coach, User $trainee, CoachService $service, ?CarbonInterface $at = null): bool
    {
        $compute = fn (): bool => $this->query($coach->id, $trainee->id, [$service->value], $at ?? now())->exists();

        // Q-H1: memoised per request (resources and gates repeat the same check); relationship writers flush it.
        return $at === null ? RequestMemo::remember("coach-access:{$coach->id}:{$trainee->id}:{$service->value}", $compute) : $compute();
    }

    /** True when the coach holds at least one live service (used for D-3: measurements and basic profile). */
    public function allowsAny(User $coach, User $trainee, ?CarbonInterface $at = null): bool
    {
        $compute = fn (): bool => $this->query($coach->id, $trainee->id, array_column(CoachService::cases(), 'value'), $at ?? now())->exists();

        return $at === null ? RequestMemo::remember("coach-access:{$coach->id}:{$trainee->id}:any", $compute) : $compute();
    }

    /** Live services the coach holds for the trainee, e.g. ['workout', 'nutrition']. */
    public function services(User $coach, User $trainee, ?CarbonInterface $at = null): array
    {
        return $this->query($coach->id, $trainee->id, array_column(CoachService::cases(), 'value'), $at ?? now())
            ->distinct()
            ->orderBy('relationship_services.service')
            ->pluck('relationship_services.service')
            ->all();
    }

    /**
     * Live services the coach holds, keyed by trainee id, for a roster page (one query).
     *
     * @param  list<int>  $traineeIds
     * @return array<int, list<string>>
     */
    public function servicesForTrainees(User $coach, array $traineeIds, ?CarbonInterface $at = null): array
    {
        $at ??= now();
        $out = [];

        $rows = DB::table('coach_trainee_relationships as r')
            ->join('relationship_services', 'relationship_services.relationship_id', '=', 'r.id')
            ->where('r.coach_id', $coach->id)
            ->whereIn('r.trainee_id', $traineeIds)
            ->where('r.status', 'active')
            ->whereNull('r.ended_at')
            ->whereNull('relationship_services.revoked_at')
            ->where('relationship_services.starts_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('relationship_services.ends_at')->orWhere('relationship_services.ends_at', '>', $at))
            ->select('r.trainee_id', 'relationship_services.service')
            ->distinct()
            ->orderBy('relationship_services.service')
            ->get();

        foreach ($rows as $row) {
            $out[(int) $row->trainee_id][] = $row->service;
        }

        return $out;
    }

    private function query(int $coachId, int $traineeId, array $services, CarbonInterface $at)
    {
        return DB::table('coach_trainee_relationships as r')
            ->join('relationship_services', 'relationship_services.relationship_id', '=', 'r.id')
            ->where('r.coach_id', $coachId)
            ->where('r.trainee_id', $traineeId)
            ->where('r.status', 'active')
            ->whereNull('r.ended_at')
            ->whereIn('relationship_services.service', $services)
            ->whereNull('relationship_services.revoked_at')
            ->where('relationship_services.starts_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('relationship_services.ends_at')->orWhere('relationship_services.ends_at', '>', $at));
    }
}
