<?php

namespace App\Console\Commands;

use App\Services\Payments\CheckoutService;
use Illuminate\Console\Command;

class ExpireCheckoutsCommand extends Command
{
    protected $signature = 'payments:expire-checkouts';

    protected $description = 'Expire pending online checkouts past their expiry time and release their voucher slots.';

    public function handle(CheckoutService $checkouts): int
    {
        $this->info('Expired '.$checkouts->expireStale().' pending checkout(s).');

        return self::SUCCESS;
    }
}
