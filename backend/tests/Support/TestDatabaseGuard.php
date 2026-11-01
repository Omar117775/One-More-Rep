<?php

namespace Tests\Support;

use RuntimeException;

/**
 * Refuses to let a test suite refresh (migrate:fresh / wipe) any database other
 * than its dedicated target. Must be called before RefreshDatabase touches the
 * connection, i.e. from beforeRefreshingDatabase().
 */
final class TestDatabaseGuard
{
    /** Databases that must never be refreshed by any test suite. */
    public const PROTECTED_DATABASES = ['one_more_rep'];

    /**
     * Feature/unit suites: only SQLite in-memory is allowed.
     *
     * @param  array<string, mixed>|null  $connection
     */
    public static function assertSqliteMemory(?array $connection): void
    {
        $connection ??= [];
        $driver = $connection['driver'] ?? null;
        $database = self::effectiveDatabase($connection);

        if ($driver !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException('Feature tests must run on SQLite :memory: only. Refusing to refresh any other database.');
        }
    }

    /**
     * Integration suite: only a PostgreSQL database whose name ends in "_test".
     *
     * @param  array<string, mixed>|null  $connection
     */
    public static function assertPostgresTestDatabase(?array $connection): void
    {
        $connection ??= [];
        $driver = self::effectiveDriver($connection);
        $database = self::effectiveDatabase($connection);

        if ($driver !== 'pgsql') {
            throw new RuntimeException('PostgreSQL integration tests must use the pgsql driver only.');
        }

        if (! is_string($database) || $database === '' || ! str_ends_with($database, '_test')
            || in_array($database, self::PROTECTED_DATABASES, true)) {
            throw new RuntimeException('PostgreSQL integration tests must use a dedicated *_test database. Refusing to refresh ['.(is_string($database) ? $database : 'unknown').'].');
        }
    }

    /**
     * A non-empty "url" overrides host/database in Laravel, so it must be inspected too.
     *
     * @param  array<string, mixed>  $connection
     */
    private static function effectiveDatabase(array $connection): mixed
    {
        $url = $connection['url'] ?? null;

        if (is_string($url) && $url !== '') {
            $path = parse_url($url, PHP_URL_PATH);

            return is_string($path) ? ltrim(urldecode($path), '/') : null;
        }

        return $connection['database'] ?? null;
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    private static function effectiveDriver(array $connection): mixed
    {
        $url = $connection['url'] ?? null;

        if (is_string($url) && $url !== '') {
            $scheme = parse_url($url, PHP_URL_SCHEME);

            return in_array($scheme, ['pgsql', 'postgres', 'postgresql'], true) && ($connection['driver'] ?? null) === 'pgsql'
                ? 'pgsql'
                : $scheme;
        }

        return $connection['driver'] ?? null;
    }
}
