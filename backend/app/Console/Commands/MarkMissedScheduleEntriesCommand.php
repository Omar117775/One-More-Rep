<?php

namespace App\Console\Commands;

use App\Services\Training\ScheduleService;
use Illuminate\Console\Command;

class MarkMissedScheduleEntriesCommand extends Command
{
    protected $signature = 'schedule:mark-missed';

    protected $description = 'Mark scheduled entries as missed once their date has ended in the trainee timezone (idempotent).';

    public function handle(ScheduleService $schedule): int
    {
        $marked = $schedule->markMissed();

        $this->info("Marked {$marked} schedule entries as missed.");

        return self::SUCCESS;
    }
}
