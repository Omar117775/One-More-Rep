<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Activation\ActivationService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Marks LEGACY trainee accounts as activated ('grandfathered') so the strict activation gate never locks out an
 * existing legitimate user (owner decision H). Dry run by default; --apply writes. Idempotent: an already activated
 * account is never touched. Migration M1 already grandfathers the accounts that exist when it runs; this command
 * covers accounts created between that migration and the gate going live.
 *
 * Eligibility (owner's no-lockout intent): every existing trainee account is protected, including trainees an admin
 * created before the cutoff, but no newer account can be unlocked by mistake:
 *  - trainee role and not yet activated;
 *  - created before --before (required with --apply, an explicit cutoff chosen by the owner);
 *  - NOT self-registered (no `user.registered` audit row). Admin-created trainees created before --before ARE
 *    grandfathered; those created at or after the cutoff go through the gate.
 * Nothing in subscriptions, entitlements, relationships or payments is read or written.
 */
class GrandfatherActivationCommand extends Command
{
    protected $signature = 'activation:grandfather
        {--apply : Write the changes (default is a dry run that only lists)}
        {--before= : Only accounts created before this date/time (required with --apply)}';

    protected $description = 'Grandfather existing trainee accounts as activated (dry run unless --apply).';

    public function handle(ActivationService $activation): int
    {
        $apply = (bool) $this->option('apply');
        $before = $this->option('before');

        if ($before !== null && $before !== '') {
            try {
                $cutoff = CarbonImmutable::parse((string) $before);
            } catch (Throwable) {
                $this->error('Invalid --before value.');

                return self::FAILURE;
            }
        } elseif ($apply) {
            $this->error('--apply requires --before=<date> (the rollout cutoff), so new accounts are never unlocked by mistake.');

            return self::FAILURE;
        } else {
            $cutoff = CarbonImmutable::now();
        }

        $morph = (new User)->getMorphClass();
        $query = User::query()
            ->whereNull('activated_at')
            ->where('created_at', '<', $cutoff)
            ->whereIn('id', fn ($q) => $q->select('user_roles.user_id')->from('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('roles.name', 'trainee'))
            ->whereNotIn('id', fn ($q) => $q->select('audit_logs.entity_id')->from('audit_logs')->where('audit_logs.action', 'user.registered')->where('audit_logs.entity_type', $morph)->whereNotNull('audit_logs.entity_id'));

        $total = (clone $query)->count();
        $this->line(($apply ? 'APPLY' : 'DRY RUN').": {$total} trainee account(s) eligible (created before {$cutoff->toIso8601String()}).");

        if (! $apply) {
            (clone $query)->orderBy('id')->limit(20)->get(['id', 'created_at'])->each(fn (User $u) => $this->line("  would grandfather user #{$u->id} (created {$u->created_at})"));
            $this->line('Nothing was written. Re-run with --apply --before=<date> to activate them.');

            return self::SUCCESS;
        }

        $done = 0;
        $query->orderBy('id')->chunkById(200, function ($users) use ($activation, &$done): void {
            foreach ($users as $user) {
                DB::transaction(function () use ($activation, $user, &$done): void {
                    if ($activation->grandfather($user)) {
                        $done++;
                    }
                });
            }
        });

        $this->info("Grandfathered {$done} account(s).");

        return self::SUCCESS;
    }
}
