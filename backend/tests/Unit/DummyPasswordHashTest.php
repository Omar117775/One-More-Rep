<?php

namespace Tests\Unit;

use App\Services\Auth\LoginService;
use PHPUnit\Framework\TestCase;

/** The unknown-account path checks against ONE constant bcrypt hash: no per-request Hash::make, same cost as production. */
class DummyPasswordHashTest extends TestCase
{
    public function test_dummy_hash_is_a_constant_valid_bcrypt_hash_at_cost_12(): void
    {
        $hash = LoginService::dummyHash();

        $this->assertSame(LoginService::DUMMY_HASH, $hash);
        $this->assertSame($hash, LoginService::dummyHash());

        $info = password_get_info($hash);
        $this->assertSame('bcrypt', $info['algoName']);
        $this->assertSame(12, $info['options']['cost']);
        $this->assertSame(60, strlen($hash));
        $this->assertFalse(password_verify('anything', $hash));
        $this->assertFalse(password_verify('', $hash));
    }
}
