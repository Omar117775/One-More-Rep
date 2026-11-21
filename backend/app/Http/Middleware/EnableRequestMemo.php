<?php

namespace App\Http\Middleware;

use App\Support\RequestMemo;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Switches RequestMemo on for the life of one HTTP request and discards it in terminate(), so memoised access
 * checks can never outlive the request (tests keep the last request bound, queue/console never enable it).
 */
class EnableRequestMemo
{
    public function handle(Request $request, Closure $next): Response
    {
        RequestMemo::activate($request);

        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        RequestMemo::deactivate($request);
    }
}
