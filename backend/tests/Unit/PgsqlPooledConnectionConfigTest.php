<?php

namespace Tests\Unit;

use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 2026-12-04: registration returned 500 on Vercel with SQLSTATE 25P02. Neon's pooled host shares server connections
 * (PgBouncer transaction mode), so PDO's named server-side prepared statements collide; pdo_pgsql hides the 42P05
 * and retries, which aborts an open transaction. The pooled host must use emulated prepares.
 */
class PgsqlPooledConnectionConfigTest extends TestCase
{
    private const KEYS = ['DB_URL', 'DB_HOST', 'DB_EMULATE_PREPARES'];

    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::KEYS as $key) {
            $this->saved[$key] = getenv($key);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $key => $value) {
            $this->setEnv($key, $value === false ? null : $value);
        }
        parent::tearDown();
    }

    private function setEnv(string $key, ?string $value): void
    {
        if ($value === null) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);

            return;
        }
        putenv("{$key}={$value}");
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }

    /** @param array<string, string|null> $env */
    private function emulates(array $env): bool
    {
        foreach (self::KEYS as $key) {
            $this->setEnv($key, $env[$key] ?? null);
        }

        $config = require config_path('database.php');

        return $config['connections']['pgsql']['options'][PDO::ATTR_EMULATE_PREPARES];
    }

    /** @return array<string, array{0: array<string, string|null>, 1: bool}> */
    public static function cases(): array
    {
        return [
            'neon pooled url' => [['DB_URL' => 'postgresql://u:p@ep-x-pooler.eu-central-1.aws.neon.tech/db?sslmode=require'], true],
            'neon pooled host' => [['DB_HOST' => 'ep-x-pooler.eu-central-1.aws.neon.tech'], true],
            'neon direct url (migrations, imports)' => [['DB_URL' => 'postgresql://u:p@ep-x.eu-central-1.aws.neon.tech/db?sslmode=require'], false],
            'local postgres' => [['DB_HOST' => '127.0.0.1'], false],
            'nothing set' => [[], false],
            'explicit on for another pooler' => [['DB_HOST' => 'db.internal', 'DB_EMULATE_PREPARES' => 'true'], true],
            'explicit off wins over the host' => [['DB_HOST' => 'ep-x-pooler.eu-central-1.aws.neon.tech', 'DB_EMULATE_PREPARES' => 'false'], false],
        ];
    }

    #[DataProvider('cases')]
    public function test_the_pooled_neon_host_uses_emulated_prepares(array $env, bool $expected): void
    {
        $this->assertSame($expected, $this->emulates($env));
    }
}
