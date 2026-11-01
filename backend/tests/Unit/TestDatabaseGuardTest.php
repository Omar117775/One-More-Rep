<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\TestDatabaseGuard;

class TestDatabaseGuardTest extends TestCase
{
    public function test_sqlite_memory_is_allowed_for_feature_tests(): void
    {
        TestDatabaseGuard::assertSqliteMemory(['driver' => 'sqlite', 'database' => ':memory:', 'url' => null]);

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{0: array<string, mixed>|null}>
     */
    public static function rejectedFeatureConnections(): array
    {
        return [
            'development pgsql' => [['driver' => 'pgsql', 'database' => 'one_more_rep']],
            'sqlite file' => [['driver' => 'sqlite', 'database' => 'database/database.sqlite']],
            'url overrides memory' => [['driver' => 'sqlite', 'database' => ':memory:', 'url' => 'pgsql://u@127.0.0.1/one_more_rep']],
            'missing connection' => [null],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $connection
     */
    #[DataProvider('rejectedFeatureConnections')]
    public function test_feature_guard_rejects_non_memory_connections(?array $connection): void
    {
        $this->expectException(RuntimeException::class);

        TestDatabaseGuard::assertSqliteMemory($connection);
    }

    public function test_postgres_test_database_is_allowed(): void
    {
        TestDatabaseGuard::assertPostgresTestDatabase(['driver' => 'pgsql', 'database' => 'one_more_rep_test', 'url' => null]);
        TestDatabaseGuard::assertPostgresTestDatabase(['driver' => 'pgsql', 'database' => 'ignored', 'url' => 'pgsql://u@127.0.0.1:5432/one_more_rep_test']);

        $this->addToAssertionCount(2);
    }

    /**
     * @return array<string, array{0: array<string, mixed>|null}>
     */
    public static function rejectedIntegrationConnections(): array
    {
        return [
            'development database' => [['driver' => 'pgsql', 'database' => 'one_more_rep']],
            'url points at development' => [['driver' => 'pgsql', 'database' => 'one_more_rep_test', 'url' => 'pgsql://u@127.0.0.1/one_more_rep']],
            'url with other scheme' => [['driver' => 'pgsql', 'database' => 'one_more_rep_test', 'url' => 'mysql://u@127.0.0.1/x_test']],
            'sqlite driver' => [['driver' => 'sqlite', 'database' => 'one_more_rep_test']],
            'empty name' => [['driver' => 'pgsql', 'database' => '']],
            'missing connection' => [null],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $connection
     */
    #[DataProvider('rejectedIntegrationConnections')]
    public function test_integration_guard_rejects_anything_but_a_test_database(?array $connection): void
    {
        $this->expectException(RuntimeException::class);

        TestDatabaseGuard::assertPostgresTestDatabase($connection);
    }
}
