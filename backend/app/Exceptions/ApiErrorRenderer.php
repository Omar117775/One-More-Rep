<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Q-M9: one API error shape, `{message, code, errors?}`. `message` and `errors` keep their historic
 * meaning; `code` is the additive machine-readable part. Applies to api/* and JSON-expecting requests only.
 */
class ApiErrorRenderer
{
    /** PostgreSQL deadlock_detected / serialization_failure: safe for the client to retry. */
    public const RETRYABLE_SQLSTATES = ['40P01', '40001'];

    private const STATUS_CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        413 => 'payload_too_large',
        419 => 'session_expired',
        422 => 'validation_failed',
        429 => 'too_many_requests',
        503 => 'service_unavailable',
    ];

    public static function wants(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::wants($request)) {
            return null;
        }

        if ($e instanceof ValidationException) {
            return response()->json([
                'message' => $e->getMessage(),
                'code' => 'validation_failed',
                'errors' => $e->errors(),
            ], $e->status);
        }

        if ($e instanceof AuthenticationException) {
            return response()->json(['message' => __('Unauthenticated.'), 'code' => 'unauthenticated'], 401);
        }

        if ($e instanceof QueryException && in_array($e->errorInfo[0] ?? null, self::RETRYABLE_SQLSTATES, true)) {
            return response()->json(['message' => __('The request conflicted with another update. Please retry.'), 'code' => 'conflict_retry'], 409);
        }

        // ModelNotFoundException is converted to NotFoundHttpException before render callbacks run; its message
        // (model class name) must never reach the client.
        if ($e instanceof NotFoundHttpException) {
            return response()->json(['message' => __('Not found.'), 'code' => 'not_found'], 404, $e->getHeaders());
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $text = $e->getMessage() !== '' ? $e->getMessage() : (Response::$statusTexts[$status] ?? 'Error');
            // Messages are normally translated where they are thrown; this also localizes framework texts. A text that
            // happens to name a PHP lang group (e.g. "validation") would translate to an array: keep the original.
            $translated = __($text);
            $message = is_string($translated) ? $translated : $text;
            $code = $e instanceof ApiException ? $e->errorCode : (self::STATUS_CODES[$status] ?? ($status >= 500 ? 'server_error' : 'error'));

            return response()->json(['message' => $message, 'code' => $code] + ($e instanceof ApiException ? $e->extra : []), $status, $e->getHeaders());
        }

        return null;
    }
}
