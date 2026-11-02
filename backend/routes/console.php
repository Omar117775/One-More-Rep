<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hourly: day boundaries differ per trainee timezone (PRODUCT_DECISIONS_R1 #1).
Schedule::command('schedule:mark-missed')->hourly()->withoutOverlapping();

// Hourly status maintenance for subscriptions (PRODUCT_DECISIONS_R1 #6-#8). Access is computed
// from timestamps, so a delayed run never extends or removes access.
Schedule::command('subscriptions:sync-status')->hourly()->withoutOverlapping();

// Daily cleanup of expired Sanctum tokens (only meaningful when SANCTUM_EXPIRATION is set).
// Never revokes unexpired tokens.
if (config('sanctum.expiration')) {
    Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily()->withoutOverlapping();
}
