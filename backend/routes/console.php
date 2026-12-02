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

// Hourly: wipe the encrypted plaintext copy of expired plan codes (docs/architecture/PLAN_CODES.md). An expired code
// is already unredeemable and unviewable, so a delayed run only delays the wipe.
Schedule::command('activation-codes:sweep-expired')->hourly()->withoutOverlapping();

// Every 5 minutes: pending checkouts past their expiry become expired and release their voucher slot.
Schedule::command('payments:expire-checkouts')->everyFiveMinutes()->withoutOverlapping();

// Every 5 minutes: fail AI plan requests whose worker died (queued/running older than retry_after x 2).
Schedule::command('ai:sweep-plan-requests')->everyFiveMinutes()->withoutOverlapping();

// Daily cleanup of expired Sanctum tokens (only meaningful when SANCTUM_EXPIRATION is set).
// Never revokes unexpired tokens.
if (config('sanctum.expiration')) {
    Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily()->withoutOverlapping();
}
