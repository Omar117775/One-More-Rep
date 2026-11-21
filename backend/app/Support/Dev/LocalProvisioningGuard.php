<?php

namespace App\Support\Dev;

/**
 * Shared safety check for local-only provisioning commands (dev:provision-test-accounts,
 * dev:provision-qa-accounts). Writing is allowed only when APP_ENV=local and the default
 * connection is SQLite or a loopback host with an allow-listed port and database (config/dev.php).
 */
final class LocalProvisioningGuard
{
    /** Null when it is safe to write; otherwise the reason for refusing. */
    public static function refusalReason(): ?string
    {
        if (! app()->environment('local')) {
            return 'Refusing to run: APP_ENV must be "local".';
        }

        $connection = (string) config('database.default');
        $settings = (array) config("database.connections.{$connection}", []);
        $driver = $settings['driver'] ?? null;

        if (! empty($settings['url'])) {
            return 'Refusing to run: the database connection uses DB_URL; configure host/database explicitly.';
        }

        if ($driver === 'sqlite') {
            return null; // Local file / in-memory database.
        }

        $host = strtolower((string) ($settings['host'] ?? ''));
        if (! in_array($host, (array) config('dev.provisioning.allowed_hosts', []), true)) {
            return 'Refusing to run: database host is not a local loopback host.';
        }

        // A loopback host alone is not enough: an SSH tunnel or port forward bound to
        // 127.0.0.1 can reach a remote server. Require an explicit, allow-listed port.
        $port = trim((string) ($settings['port'] ?? ''));
        if ($port === '' || ! in_array($port, array_map('strval', (array) config('dev.provisioning.allowed_ports', [])), true)) {
            return "Refusing to run: database port [{$port}] is not in DEV_PROVISION_PORTS.";
        }

        $database = (string) ($settings['database'] ?? '');
        if (! in_array($database, (array) config('dev.provisioning.allowed_databases', []), true)) {
            return "Refusing to run: database [{$database}] is not in DEV_PROVISION_DATABASES.";
        }

        return null;
    }
}
