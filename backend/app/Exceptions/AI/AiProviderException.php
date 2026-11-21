<?php

namespace App\Exceptions\AI;

use App\Exceptions\ApiException;

/** The provider failed (network, timeout, HTTP error): 502 `ai_provider_error`. The message never carries provider detail. */
class AiProviderException extends ApiException
{
    public function __construct(string $message = 'Spartan AI could not complete the request. Please try again.', int $status = 502)
    {
        parent::__construct($status, $message, 'ai_provider_error');
    }
}
