<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API locale from the Accept-Language header. Only `ar` and `en` are supported (quality values respected, region
 * subtags such as ar-EG accepted); anything else falls back to config('app.locale').
 */
class SetApiLocale
{
    public const SUPPORTED = ['ar', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->is('api/*')) {
            return $next($request);
        }

        $locale = $this->negotiate((string) $request->header('Accept-Language', ''));

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);
        $response->headers->set('Vary', 'Accept-Language', false);

        return $response;
    }

    private function negotiate(string $header): string
    {
        $best = null;
        $bestQ = -1.0;

        foreach (explode(',', $header) as $part) {
            $segments = explode(';', trim($part));
            $tag = strtolower(trim($segments[0]));
            $q = 1.0;

            foreach (array_slice($segments, 1) as $param) {
                $param = trim($param);
                if (str_starts_with($param, 'q=')) {
                    $q = (float) substr($param, 2);
                }
            }

            $primary = explode('-', $tag)[0];

            if ($q > 0 && in_array($primary, self::SUPPORTED, true) && $q > $bestQ) {
                $best = $primary;
                $bestQ = $q;
            }
        }

        return $best ?? (string) config('app.locale', 'en');
    }
}
