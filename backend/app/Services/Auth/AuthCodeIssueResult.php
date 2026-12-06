<?php

namespace App\Services\Auth;

/** Outcome of AuthCodeService::issue(): either a plaintext code (to be mailed) or a wait time in seconds. */
final class AuthCodeIssueResult
{
    private function __construct(public readonly ?string $code, public readonly int $retryAfter) {}

    public static function issued(string $code): self
    {
        return new self($code, 0);
    }

    public static function throttled(int $retryAfter): self
    {
        return new self(null, max(1, $retryAfter));
    }

    public function wasIssued(): bool
    {
        return $this->code !== null;
    }
}
