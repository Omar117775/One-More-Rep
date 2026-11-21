<?php

namespace App\Exceptions\AI;

use App\Exceptions\ApiException;

/** No usable AI provider is configured: 503 `ai_unavailable`. Responses are never faked. */
class AiUnavailableException extends ApiException
{
    public function __construct(string $message = 'Spartan AI is not available right now.', ?int $retryAfter = null)
    {
        parent::__construct(503, $message, 'ai_unavailable', [], $retryAfter === null ? [] : ['Retry-After' => (string) max(1, $retryAfter)]);
    }
}
