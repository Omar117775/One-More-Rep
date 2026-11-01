<?php

namespace App\Console\Commands;

use App\Services\Subscriptions\SubscriptionService;
use Illuminate\Console\Command;

class SyncSubscriptionStatusCommand extends Command
{
    protected $signature = 'subscriptions:sync-status';

    protected $description = 'Expire ended subscriptions and activate scheduled ones that have started (idempotent; access itself is computed from timestamps).';

    public function handle(SubscriptionService $subscriptions): int
    {
        $changed = $subscriptions->syncAll();

        $this->info("Subscription status rows updated: {$changed}");

        return self::SUCCESS;
    }
}
