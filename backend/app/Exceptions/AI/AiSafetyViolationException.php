<?php

namespace App\Exceptions\AI;

use RuntimeException;

/** Structurally valid model output that is unsafe (medical claim, drugs, extreme deficit). Internal: converted to a refusal. */
class AiSafetyViolationException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct('Unsafe AI output: '.$reason);
    }
}
