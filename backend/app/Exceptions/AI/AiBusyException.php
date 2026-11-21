<?php

namespace App\Exceptions\AI;

use App\Exceptions\ApiException;

/** All model slots are in use: 429 `ai_busy` with Retry-After. */
class AiBusyException extends ApiException
{
    public function __construct(int $retryAfter = 5)
    {
        parent::__construct(429, 'Spartan AI is busy right now. Please try again in a few seconds.', 'ai_busy', [], ['Retry-After' => (string) $retryAfter]);
    }
}
