# Scheduler and queue workers

Added 2026-11-18 (post-QA remediation, QA-20261118-0215 P3-04). The application defines its schedule in `backend/routes/console.php`; nothing runs it unless the host starts `php artisan schedule:run` every minute (or `schedule:work`). Defining commands does not mean they run.

## Scheduled commands

| Command | Frequency (UTC) | Why it must run | Overlap guard | Safe to repeat |
|---|---|---|---|---|
| `schedule:mark-missed` | hourly | Marks past schedule entries as missed (adherence) | `withoutOverlapping` | yes (verified: second run changes 0 rows) |
| `subscriptions:sync-status` | hourly | Moves subscriptions to expired / active so access rules match dates | `withoutOverlapping` | yes |
| `activation-codes:sweep-expired` | hourly | Wipes encrypted copies of expired codes | `withoutOverlapping` | yes |
| `payments:expire-checkouts` | every 5 min | Expires pending online checkouts past their expiry and releases voucher slots | `withoutOverlapping` | yes |
| `payments:process-gateway-events` | every minute | Re-runs verified Paymob callbacks stored for retry (payment not found yet, transient error) with back-off 1, 2, 5, 10, 30, 60, 120, 240, 360 min (max 12 attempts, about 26 h), then marks them `failed` and audits `payment.gateway_event_unresolved` | `withoutOverlapping` | yes (same unique claim and payment row lock as the live callback: one activation) |
| `ai:sweep-plan-requests` | every 5 min | Fails stale AI plan requests so users are not stuck | `withoutOverlapping` | yes |
| `ai:warm-model` | every 4 min (only when the AI provider is enabled) | Keeps the local model loaded | `withoutOverlapping` | yes |
| `sanctum:prune-expired --hours=24` | daily | Deletes expired API tokens | `withoutOverlapping` | yes |

Access checks do not depend on the hourly sync to be secure: request-time checks compare dates; the sync keeps stored status, lists and reports consistent. Timezone: `APP_TIMEZONE=UTC` (all expressions are UTC).

Evidence (2026-11-18): every command ran twice against the disposable `one_more_rep_test` database with exit 0 and an idempotent second run (`docs/qa/full-system/runs/QA-20261118-0215/evidence/15-scheduler-commands-testdb.txt`); behaviour is covered by `ScheduleMarkMissedTest`, `SubscriptionLifecycleTest`, `SubscriptionStackingCancellationTest`, `PlanCodesTest`, `PlanCodesFlowTest`, `AiPlanRequestTest`, `WarmAiModelCommandTest`.

### Payment reconciliation (run by an operator or monitoring, not scheduled)

`php artisan payments:reconcile [--days=30] [--grace=15]` is read-only. It lists ids and counts (no personal data) of: gateway events that are `failed` or still retrying past the grace period; pending payments past their expiry that were not closed; late or duplicate successful transactions on non-paid payments (money taken, refund manually in the Paymob dashboard); refunds stuck `requested` / `pending` without provider confirmation. Exit code 1 when anything is listed, 0 when clean. Suggested: run it daily and alert on a non-zero exit. The retry job runs on the scheduler (no queue worker needed); `QUEUE_CONNECTION=database` is unaffected.

## Production (Linux)

Run as the application user (never root), one host only (the overlap guard uses the shared database cache; add `->onOneServer()` before running the scheduler on more than one host).

```cron
* * * * * cd /var/www/one-more-rep/backend && php artisan schedule:run >> /dev/null 2>&1
```

Queue worker (database queue; AI plan generation and mail run here), for example systemd:

```ini
[Service]
User=www-data
WorkingDirectory=/var/www/one-more-rep/backend
ExecStart=/usr/bin/php artisan queue:work --sleep=3 --tries=3 --max-time=3600
Restart=always
```

After each deploy run `php artisan queue:restart`. Monitor failed jobs with `php artisan queue:failed`.

Failure visibility: a scheduled command that exits non-zero is logged by Laravel's scheduler output only if output is captured; to keep a record, replace `/dev/null` with a log file (for example `storage/logs/schedule.log`) and include it in log rotation.

## Local development (Windows)

Either keep a terminal open with:

```powershell
cd D:\FitnessApp\backend
php artisan schedule:work
```

or register a per-user Task Scheduler entry (owner runs this; it was not created automatically):

```powershell
schtasks /Create /SC MINUTE /MO 1 /TN "OneMoreRep schedule:run" /TR "php D:\FitnessApp\backend\artisan schedule:run"
```

Queue worker for local testing: `php artisan queue:work --tries=3` in a terminal.
