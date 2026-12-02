<?php

namespace App\Console\Commands;

use App\Services\Auth\LoginService;
use App\Support\Uploads;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;

class ProductionCheckCommand extends Command
{
    protected $signature = 'app:production-check';

    protected $description = 'Read-only production configuration self-check (prints PASS/WARN/FAIL, never secret values)';

    public function handle(Schedule $schedule): int
    {
        $url = (string) config('app.url');
        $scheduled = collect($schedule->events())->map(fn ($e) => (string) $e->command)->implode("\n");
        $commands = array_keys(Artisan::all());

        $checks = [
            ['APP_DEBUG is false', ! config('app.debug')],
            ['APP_KEY is set', (string) config('app.key') !== ''],
            ['APP_URL uses https', str_starts_with(strtolower($url), 'https://')],
            ['ACTIVATION_CODE_PEPPER is set', (string) config('activation_codes.pepper') !== ''],
            ['SUBSCRIPTIONS_ENFORCE is true', config('subscriptions.enforce') === true],
            ['Mail driver is not log/array', ! in_array(config('mail.default'), ['log', 'array'], true)],
            ['Queue connection is not sync', config('queue.default') !== 'sync', 'warn'],
            ['Cache store is shared (not array/null/file): rate limits (login, voucher, checkout) and the voucher distinct-account counters must be visible to every API instance and queue worker (the file store is only a warning outside production, e.g. a staging instance whose database must be able to sleep)', ! in_array(config('cache.default'), ['array', 'null', 'file'], true), (config('cache.default') === 'file' && ! app()->environment('production')) ? 'warn' : null],
            ['Session cookie is secure', config('session.secure') === true],
            ['Session cookie is http_only', config('session.http_only') === true],
            ['CORS does not allow every origin (no "*"; set CORS_ALLOWED_ORIGINS to exact origins or leave it empty)', ! in_array('*', (array) config('cors.allowed_origins', []), true) && (array) config('cors.allowed_origins_patterns', []) === []],
            ['Trusted proxies configured as an explicit IP/CIDR list (not * or **); the per-IP login, password and register limiters depend on it', $this->explicitProxyList()],
            ['TRUSTED_HOSTS configured', trim((string) config('security.trusted_hosts')) !== '', 'warn'],
            ['CSP mode is enforce', config('security.csp_mode') === 'enforce', 'warn'],
            ['Scheduler commands registered (mark-missed, subscriptions sync)',
                str_contains($scheduled, 'schedule:mark-missed') && str_contains($scheduled, 'subscriptions:sync-status')
                && in_array('schedule:mark-missed', $commands, true) && in_array('subscriptions:sync-status', $commands, true)],
            ['Payment scheduler command registered (expire-checkouts)',
                str_contains($scheduled, 'payments:expire-checkouts')
                && in_array('payments:expire-checkouts', $commands, true)],
            ['LEGACY_MANUAL_PAYMENTS_ENABLED is false (retired manual payment submissions must stay closed)', config('payments.legacy_manual_payments') !== true],
            ['LEGACY_CODE_ISSUANCE_ENABLED is false (retired activation-code issuance must stay closed)', config('payments.legacy_code_issuance') !== true],
            ['PAYMENTS_GATEWAY is not mock (test payments must never run in production; a warning outside production)', config('payments.gateway') !== 'mock', app()->environment('production') ? null : 'warn'],
            ['DB_SSLMODE is require, verify-ca or verify-full when the database host is not local', $this->databaseTransportSecure()],
            ['UPLOADS_ENABLED=true needs a persistent disk: on an ephemeral disk (Render free tier) uploads vanish on restart, set UPLOADS_ENABLED=false there', ! Uploads::enabled(), 'warn'],
            ['Sanctum token expiration configured', (int) config('sanctum.expiration') > 0],
            ['Private disk is not served', config('filesystems.disks.local.serve') === false],
            ['Log level is not debug', strtolower((string) config('logging.channels.'.$this->logChannel().'.level', 'debug')) !== 'debug'],
            ['Session driver is database (account deletion revokes browser sessions only for this driver)', config('session.driver') === 'database', 'warn'],
            ['BCRYPT_ROUNDS matches the constant dummy hash cost (timing parity for unknown emails)', (int) config('hashing.bcrypt.rounds', 12) === LoginService::dummyHashCost()],
        ];

        $failed = 0;
        foreach ($checks as $check) {
            [$label, $ok] = $check;
            $warnOnly = ($check[2] ?? null) === 'warn';
            $status = $ok ? 'PASS' : ($warnOnly ? 'WARN' : 'FAIL');
            if ($status === 'FAIL') {
                $failed++;
            }
            $this->line(sprintf('[%s] %s', $status, $label));
        }

        $this->newLine();
        $this->line($failed === 0 ? 'Result: all required checks passed.' : "Result: {$failed} required check(s) FAILED.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function logChannel(): string
    {
        $default = (string) config('logging.default');
        if ($default === 'stack') {
            $first = (array) config('logging.channels.stack.channels', ['single']);

            return (string) ($first[0] ?? 'single');
        }

        return $default;
    }

    /** True for a local database (or a non-PostgreSQL driver) or a PostgreSQL connection that enforces TLS. */
    private function databaseTransportSecure(): bool
    {
        $connection = (array) config('database.connections.'.config('database.default'), []);

        if (($connection['driver'] ?? null) !== 'pgsql') {
            return true;
        }

        $host = strtolower(trim((string) ($connection['host'] ?? '')));
        $local = in_array($host, ['', 'localhost', '127.0.0.1', '::1', 'postgres', 'db', 'host.docker.internal'], true);

        return $local || in_array((string) ($connection['sslmode'] ?? 'prefer'), ['require', 'verify-ca', 'verify-full'], true);
    }

    private function explicitProxyList(): bool
    {
        $value = trim((string) config('security.trusted_proxies'));

        return $value !== '' && ! in_array($value, ['*', '**'], true);
    }
}
