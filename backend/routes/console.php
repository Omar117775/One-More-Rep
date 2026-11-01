<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hourly: day boundaries differ per trainee timezone (PRODUCT_DECISIONS_R1 #1).
Schedule::command('schedule:mark-missed')->hourly()->withoutOverlapping();
