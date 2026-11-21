<?php

namespace App\Console\Commands;

use App\Services\Payments\ActivationCodeBatchService;
use Illuminate\Console\Command;

class SweepExpiredActivationCodesCommand extends Command
{
    protected $signature = 'activation-codes:sweep-expired';

    protected $description = 'Wipe the encrypted plaintext copy of expired, unredeemed plan codes (idempotent; redeemed and revoked codes are wiped at that moment).';

    public function handle(ActivationCodeBatchService $batches): int
    {
        $wiped = $batches->sweepExpiredCopies();

        $this->info("Encrypted code copies wiped: {$wiped}");

        return self::SUCCESS;
    }
}
