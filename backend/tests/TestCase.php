<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Password::uncompromised() calls api.pwnedpasswords.com: no test may reach the real network.
        $this->fakePwnedPasswords('');
    }

    /** Replaces the HTTP client with a fake whose only reachable host is the pwned-passwords range API (body as given). */
    protected function fakePwnedPasswords(string $body = '', int $status = 200): void
    {
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response($body, $status)]);
    }
}
