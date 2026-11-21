<?php

namespace App\Exceptions\AI;

use App\Exceptions\ApiException;

/** The local model did not answer in time: 504 `ai_timeout`. Nothing is saved and no fallback is invented. */
class AiTimeoutException extends ApiException
{
    public function __construct(string $message = 'Spartan AI took too long to understand that. Please try again or add the food manually.')
    {
        parent::__construct(504, $message, 'ai_timeout');
    }
}
