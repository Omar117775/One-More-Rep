<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** HTTP exception carrying an explicit machine-readable error code (see ApiErrorRenderer) and optional extra body keys. */
class ApiException extends HttpException
{
    /** @param array<string, mixed> $extra additional top-level keys of the error body (e.g. `feature`); `$headers` are response headers (e.g. Retry-After) */
    public function __construct(int $status, string $message, public readonly string $errorCode, public readonly array $extra = [], array $headers = [])
    {
        parent::__construct($status, $message, null, $headers);
    }
}
