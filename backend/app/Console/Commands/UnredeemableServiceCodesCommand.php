<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentService;
use Illuminate\Console\Command;

/**
 * Read-only report: approved coaching service payments whose live activation code can no longer be redeemed
 * (relationship ended, coach inactive or no longer a coach). It changes nothing and moves no money.
 * Remediation is manual: revoke the code with a reason and record the refund per PRODUCT_DECISIONS_R1 #14.
 */
class UnredeemableServiceCodesCommand extends Command
{
    protected $signature = 'payments:unredeemable-service-codes';

    protected $description = 'List approved service payments whose activation code can no longer be redeemed (read-only)';

    public function handle(PaymentService $payments): int
    {
        $rows = $payments->unredeemableServiceQuery()->get()->map(fn ($p) => [
            $p->id,
            $p->user_id,
            $p->service?->value,
            $p->relationship_id,
            $p->receipt?->number ?? '-',
            $p->final_minor,
            $p->currency,
        ])->all();

        if ($rows === []) {
            $this->info('No unredeemable service codes.');

            return self::SUCCESS;
        }

        $this->table(['Payment', 'Trainee', 'Service', 'Relationship', 'Receipt', 'Final (minor)', 'Currency'], $rows);
        $this->warn(count($rows).' payment(s) need manual remediation: revoke the code with a reason and record the refund. Nothing was changed.');

        return self::SUCCESS;
    }
}
