<?php

namespace App\Exceptions\AI;

/**
 * The HTTP connection to the provider failed (refused, DNS, or timed out). Still a 502 `ai_provider_error` for the
 * assistant; the food parser maps it to 504 `ai_timeout` or 503 `ai_unavailable`.
 */
class AiConnectionFailedException extends AiProviderException
{
    public function __construct(public readonly bool $timedOut = false)
    {
        parent::__construct();
    }
}
