<?php

namespace App\Exceptions\AI;

use RuntimeException;

/** The plan request was canceled while the model was working: the result is discarded (internal, never rendered). */
class AiPlanCanceledException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The AI plan request was canceled.');
    }
}
