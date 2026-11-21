<?php

namespace App\Console\Commands;

use App\Enums\Enums\CoachService;
use App\Enums\Enums\EntitlementSource;
use App\Models\CoachTraineeRelationship;
use App\Models\User;
use App\Services\Relationships\RelationshipService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * D-2: existing active relationships receive no entitlement automatically. This owner-run command grants
 * the WORKOUT service (never nutrition) to relationships started on or before `--before` that have never had any entitlement, with source=grandfather and a
 * recorded reason. Dry run by default; idempotent (a relationship with any entitlement row, in any
 * state, is skipped, so a re-run never undoes a revoke). Every grant is audited by RelationshipService.
 */
class GrandfatherCoachServicesCommand extends Command
{
    public const REASON = 'Grandfathered at multi-coach launch (D-2): pre-existing active relationship, workout service only.';

    protected $signature = 'coaching:grandfather-services
        {--apply : Write the grants (default is a dry run that changes nothing)}
        {--admin= : ID of the super admin recorded as the grantor (required with --apply)}
        {--ends-at= : Optional end date (YYYY-MM-DD) for the grants; default is open-ended}
        {--before= : Required cutoff date (YYYY-MM-DD): only relationships started on or before it}
        {--service=workout : Only "workout" is allowed}';

    protected $description = 'Grant the workout service to active coach relationships that hold none (dry run by default)';

    public function handle(RelationshipService $relationships): int
    {
        $service = (string) $this->option('service');

        if ($service !== CoachService::WORKOUT->value) {
            $this->error('Only the workout service can be grandfathered; nutrition is never granted automatically.');

            return self::FAILURE;
        }

        $endsAt = null;
        if ($this->option('ends-at') !== null && $this->option('ends-at') !== '') {
            try {
                $endsAt = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('ends-at'));
            } catch (Throwable) {
                $endsAt = false;
            }

            if (! $endsAt || $endsAt->toDateString() !== (string) $this->option('ends-at') || $endsAt <= now()) {
                $this->error('--ends-at must be a future date in YYYY-MM-DD format.');

                return self::FAILURE;
            }
        }

        $before = null;
        try {
            $before = $this->option('before') ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('before')) : null;
        } catch (Throwable) {
            $before = null;
        }

        if (! $before || $before->toDateString() !== (string) $this->option('before')) {
            $this->error('--before=YYYY-MM-DD is required: only relationships started on or before that date are grandfathered.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $admin = null;

        if ($apply) {
            $admin = $this->option('admin') !== null ? User::query()->find((int) $this->option('admin')) : null;

            if (! $admin || ! $admin->is_active || ! $admin->isSuperAdmin()) {
                $this->error('--apply requires --admin=<id> of an active super admin.');

                return self::FAILURE;
            }
        }

        $candidates = CoachTraineeRelationship::query()
            ->active()
            // Never touch a relationship that has ever had any entitlement (any service, any state):
            // revoked, expired or nutrition-only relationships were decided deliberately.
            ->whereDoesntHave('services')
            ->where('started_at', '<', $before->addDay())
            ->orderBy('id')
            ->get();

        if ($candidates->isEmpty()) {
            $this->info('Nothing to do: every active relationship already holds the workout service.');

            return self::SUCCESS;
        }

        $this->table(['relationship', 'coach_id', 'trainee_id'], $candidates->map(fn ($r) => [$r->id, $r->coach_id, $r->trainee_id])->all());

        if (! $apply) {
            $this->warn("Dry run: {$candidates->count()} relationship(s) would receive the workout service. Re-run with --apply --admin=<id>.");

            return self::SUCCESS;
        }

        $granted = 0;
        foreach ($candidates as $relationship) {
            try {
                $relationships->grantService($admin, $relationship, CoachService::WORKOUT, null, $endsAt, self::REASON, EntitlementSource::GRANDFATHER);
                $granted++;
            } catch (AuthorizationException) {
                $this->warn("Skipped relationship {$relationship->id}: an admin cannot grant services on their own coach relationship.");
            } catch (ValidationException $e) {
                // A concurrent grant won the race; the row is already covered.
                $this->warn("Skipped relationship {$relationship->id}: ".collect($e->errors())->flatten()->first());
            }
        }

        $this->info("Granted the workout service on {$granted} relationship(s).");

        return self::SUCCESS;
    }
}
