<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * D26 (found by PHPStan level 0, 2026-11-14): config/sanctum.php declared `token_prefix` twice; the second
 * declaration (default '') silently overrode the intended 'omr_' default whenever SANCTUM_TOKEN_PREFIX was unset,
 * so production tokens lost the secret-scanning prefix.
 */
class SanctumConfigTest extends TestCase
{
    public function test_token_prefix_is_declared_once_with_the_omr_default(): void
    {
        $source = (string) file_get_contents(__DIR__.'/../../config/sanctum.php');

        $this->assertSame(1, substr_count($source, "'token_prefix' =>"));
        $this->assertStringContainsString("'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'omr_')", $source);
    }
}
