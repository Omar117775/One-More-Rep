<?php

namespace App\Console\Commands;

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
            ['Session cookie is secure', config('session.secure') === true],
            ['Session cookie is http_only', config('session.http_only') === true],
            ['Trusted proxies configured as an explicit IP/CIDR list (not * or **)', $this->explicitProxyList()],
            ['TRUSTED_HOSTS configured', trim((string) config('security.trusted_hosts')) !== '', 'warn'],
            ['CSP mode is enforce', config('security.csp_mode') === 'enforce', 'warn'],
            ['Scheduler commands registered (mark-missed, subscriptions sync)',
                str_contains($scheduled, 'schedule:mark-missed') && str_contains($scheduled, 'subscriptions:sync-status')
                && in_array('schedule:mark-missed', $commands, true) && in_array('subscriptions:sync-status', $commands, true)],
            ['Sanctum token expiration configured', (int) config('sanctum.expiration') > 0],
            ['Private disk is not served', config('filesystems.disks.local.serve') === false],
            ['Log level is not debug', strtolower((string) config('logging.channels.'.$this->logChannel().'.level', 'debug')) !== 'debug'],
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

    private function explicitProxyList(): bool
    {
        $value = trim((string) config('security.trusted_proxies'));

        return $value !== '' && ! in_array($value, ['*', '**'], true);
    }
}
