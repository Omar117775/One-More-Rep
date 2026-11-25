<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web (non-API) locale: the visitor's `omr_locale` cookie (set by POST /locale) when it is a supported locale,
 * otherwise config('app.dashboard_locale') (Arabic by default). API requests are handled by SetApiLocale.
 */
class SetWebLocale
{
    public const COOKIE = 'omr_locale';

    public const SUPPORTED = ['ar', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('api/*')) {
            return $next($request);
        }

        $cookie = $request->cookie(self::COOKIE);
        $locale = is_string($cookie) && in_array($cookie, self::SUPPORTED, true)
            ? $cookie
            : (string) config('app.dashboard_locale', 'ar');

        if (! in_array($locale, self::SUPPORTED, true)) {
            $locale = 'ar';
        }

        app()->setLocale($locale);
        Carbon::setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
