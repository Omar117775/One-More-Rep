<?php

namespace App\Exceptions\AI;

/**
 * The provider answered with an HTTP error. `upstreamStatus` is the provider's status; `exhausted` is true when a 401/402/403
 * body says credits, quota or billing are used up (never stored or returned: only this flag survives). Carries no provider detail.
 */
class AiUpstreamException extends AiProviderException
{
    public function __construct(public readonly int $upstreamStatus, public readonly bool $exhausted = false, string $message = 'Spartan AI could not complete the request. Please try again.', int $status = 502, string $errorCode = 'ai_provider_error')
    {
        parent::__construct($message, $status, $errorCode);
    }

    /** Worth trying the secondary provider: rate limit, provider-side failure, payment required or exhausted credits. */
    public function isTransient(): bool
    {
        return $this->upstreamStatus === 429
            || $this->upstreamStatus >= 500
            || $this->upstreamStatus === 402
            || (in_array($this->upstreamStatus, [401, 403], true) && $this->exhausted);
    }
}
