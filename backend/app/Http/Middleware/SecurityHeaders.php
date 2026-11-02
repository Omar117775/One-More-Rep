<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline response hardening for web (Blade dashboards) and api (JSON) routes.
 * CSP uses a per-request nonce exposed to views as $cspNonce.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $isApi = $request->is('api/*');
        $nonce = null;

        if (! $isApi) {
            $nonce = base64_encode(random_bytes(16));
            View::share('cspNonce', $nonce);
            Vite::useCspNonce($nonce);
        }

        /** @var Response $response */
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure() && app()->environment('production')) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000'.(config('security.hsts_include_subdomains') ? '; includeSubDomains' : ''));
        }

        if ($isApi) {
            // Every API response (including login/token issuance) is private and uncacheable.
            $headers->set('Cache-Control', 'no-store, private');
        } else {
            if (auth()->guard('web')->check()) {
                $headers->set('Cache-Control', 'no-store, private');
            }
            $mode = (string) config('security.csp_mode', 'enforce');
            if ($nonce !== null && $mode !== 'off') {
                $name = $mode === 'report-only' ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
                $headers->set($name, $this->policy($nonce));
            }
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        $directives = [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'nonce-{$nonce}' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            "img-src 'self' data:",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ];

        if ($uri = config('security.csp_report_uri')) {
            $directives[] = 'report-uri '.$uri;
        }

        return implode('; ', $directives);
    }
}
