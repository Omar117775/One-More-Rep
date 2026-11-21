<?php

namespace App\Console\Commands;

use App\Services\Payments\PaymentWebhookService;
use Illuminate\Console\Command;

class ProcessGatewayEventsCommand extends Command
{
    protected $signature = 'payments:process-gateway-events {--limit=50 : Maximum events per run}';

    protected $description = 'Re-run verified gateway callbacks that were stored for retry (payment not found yet, or a transient error).';

    public function handle(PaymentWebhookService $webhooks): int
    {
        $this->info('Processed '.$webhooks->processDueEvents(max(1, (int) $this->option('limit'))).' stored gateway event(s).');

        return self::SUCCESS;
    }
}
