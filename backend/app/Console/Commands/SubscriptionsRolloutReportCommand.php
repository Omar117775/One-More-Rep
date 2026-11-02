<?php

namespace App\Console\Commands;

use App\Enums\Enums\SubscriptionAccountType;
use App\Enums\Enums\SubscriptionStatus;
use App\Models\WorkoutAssignment;
use App\Services\Subscriptions\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Strictly read-only rollout measurement (docs/architecture/SUBSCRIPTIONS_ROLLOUT.md): aggregate
 * counts only (no names, emails or ids), no writes, no audit rows, no row locks. Roles are
 * resolved with the same rule as SubscriptionAccountTypeResolver, expressed as set queries.
 */
class SubscriptionsRolloutReportCommand extends Command
{
    protected $signature = 'subscriptions:rollout-report {--json : Print the counts as JSON}';

    protected $description = 'Read-only counts of subscription coverage, ambiguous multi-role accounts and trainee assignments that enforcement would hide.';

    public function handle(SubscriptionService $subscriptions): int
    {
        $report = $this->build($subscriptions);

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return self::SUCCESS;
        }

        $this->line('Subscription rollout report (read-only, counts only)');
        $this->line('Enforcement (SUBSCRIPTIONS_ENFORCE): '.($report['enforcement_enabled'] ? 'ON' : 'OFF'));
        $this->line("Generated at: {$report['generated_at']}");
        $this->table(['Account type', 'With current access', 'Without access'], [
            ['coach', $report['coach']['with_access'], $report['coach']['without_access']],
            ['trainee', $report['trainee']['with_access'], $report['trainee']['without_access']],
        ]);
        $this->line("Ambiguous accounts (coach+trainee, or super_admin with either): {$report['ambiguous_accounts']}");
        $this->line("Trainee-role accounts without access that would lose sight of coach assignments: {$report['trainees_with_hidden_assignments']}");
        $this->line("Coach assignments that would be hidden: {$report['hidden_assignments']}");

        return self::SUCCESS;
    }

    /** @return array<string, mixed> */
    private function build(SubscriptionService $subscriptions): array
    {
        $now = CarbonImmutable::now();

        $coaches = $this->usersWithRole('coach');
        $trainees = $this->usersWithRole('trainee');
        $admins = $this->usersWithRole('super_admin');

        // Same rule as SubscriptionAccountTypeResolver: pure super_admin exempt; coach+trainee or super_admin+either = ambiguous.
        $unambiguous = fn (Builder $q, string $role) => $q
            ->whereNotIn('users.id', $admins)
            ->whereNotIn('users.id', $role === 'coach' ? $trainees : $coaches);

        $coachBase = fn () => $unambiguous(DB::table('users')->whereIn('users.id', $coaches), 'coach');
        $traineeBase = fn () => $unambiguous(DB::table('users')->whereIn('users.id', $trainees), 'trainee');

        $covered = fn (Builder $q, SubscriptionAccountType $type) => $q->whereExists(
            fn (Builder $sub) => $this->coveringSubscription($sub, $type, $now)
        );

        $coachWith = $covered($coachBase(), SubscriptionAccountType::COACH)->count();
        $traineeWith = $covered($traineeBase(), SubscriptionAccountType::TRAINEE)->count();

        // Coach+trainee, or super_admin combined with coach and/or trainee (SubscriptionAccountTypeResolver).
        $ambiguous = DB::table('users')
            ->where(function (Builder $q) use ($coaches, $trainees, $admins): void {
                $q->where(fn (Builder $both) => $both->whereIn('users.id', $coaches)->whereIn('users.id', $trainees))
                    ->orWhere(fn (Builder $adminPlus) => $adminPlus->whereIn('users.id', $admins)
                        ->where(fn (Builder $any) => $any->whereIn('users.id', $coaches)->orWhereIn('users.id', $trainees)));
            })
            ->count();

        // Trainee-role accounts (unambiguous trainees and ambiguous accounts, which hold no access)
        // that lack current access, evaluated with the exact visibility query enforcement uses.
        $visible = $subscriptions->restrictToHistoricalAccess(
            WorkoutAssignment::query()->select('workout_assignments.id')
        );
        $hiddenAssignments = fn () => WorkoutAssignment::query()
            ->whereNotIn('workout_assignments.id', $visible->toBase());

        $noAccessTraineeRole = DB::table('users')
            ->whereIn('users.id', $trainees)
            ->whereNotExists(function (Builder $sub) use ($now, $coaches, $admins): void {
                $this->coveringSubscription($sub, SubscriptionAccountType::TRAINEE, $now);
                // An ambiguous account never holds access, even with a trainee subscription row.
                $sub->whereNotIn('subscriptions.user_id', $coaches)->whereNotIn('subscriptions.user_id', $admins);
            });

        $traineesHidden = (clone $noAccessTraineeRole)
            ->whereIn('users.id', $hiddenAssignments()->select('workout_assignments.trainee_id')->toBase())
            ->count();
        $hiddenCount = $hiddenAssignments()
            ->whereIn('workout_assignments.trainee_id', (clone $noAccessTraineeRole)->select('users.id'))
            ->count();

        return [
            'enforcement_enabled' => $subscriptions->enforced(),
            'generated_at' => $now->utc()->toIso8601String(),
            'coach' => ['with_access' => $coachWith, 'without_access' => $coachBase()->count() - $coachWith],
            'trainee' => ['with_access' => $traineeWith, 'without_access' => $traineeBase()->count() - $traineeWith],
            'ambiguous_accounts' => $ambiguous,
            'trainees_with_hidden_assignments' => $traineesHidden,
            'hidden_assignments' => $hiddenCount,
        ];
    }

    private function usersWithRole(string $role): Builder
    {
        return DB::table('user_roles')
            ->join('roles', 'roles.id', '=', 'user_roles.role_id')
            ->where('roles.name', $role)
            ->select('user_roles.user_id');
    }

    private function coveringSubscription(Builder $sub, SubscriptionAccountType $type, CarbonImmutable $now): Builder
    {
        return $sub->selectRaw('1')
            ->from('subscriptions')
            ->whereColumn('subscriptions.user_id', 'users.id')
            ->where('subscriptions.account_type', $type->value)
            ->where('subscriptions.status', '!=', SubscriptionStatus::CANCELED->value)
            ->where('subscriptions.starts_at', '<=', $now)
            ->where('subscriptions.ends_at', '>', $now);
    }
}
