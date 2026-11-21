<?php

namespace App\Services\Payments;

use RuntimeException;

/** Internal signal: the client named a plan the code does not belong to. Thrown inside the redemption transaction so nothing is consumed. */
final class PlanCodeMismatch extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The code belongs to a different plan.');
    }
}
