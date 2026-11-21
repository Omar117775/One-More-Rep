<?php

namespace App\Exceptions\AI;

use App\Exceptions\ApiException;

/**
 * The model answered with output that failed validation. Nothing is saved. Default 502; adoption re-validation uses 422.
 * `$reason` is an internal, content-free diagnostic code (e.g. `truncated`, `schema`, `all_unmatched`) that is logged
 * for operators and never returned to the client.
 */
class AiInvalidOutputException extends ApiException
{
    public function __construct(
        string $message = 'Spartan AI returned an invalid answer. Please try again.',
        int $status = 502,
        public readonly string $reason = 'unspecified',
    ) {
        parent::__construct($status, $message, 'ai_invalid_output');
    }
}
