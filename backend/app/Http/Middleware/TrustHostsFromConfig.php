<?php

namespace App\Http\Middleware;

use App\Support\TrustedNetworks;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;

/** Reads security.trusted_hosts at request time. Unset means no host restriction. */
class TrustHostsFromConfig extends TrustHosts
{
    /** The static health route (platform health-check path). */
    public const HEALTH_PATH = '/api/v1/health';

    public function hosts()
    {
        return TrustedNetworks::hosts(config('security.trusted_hosts')) ?? [];
    }

    /**
     * Platform health checkers call the container by its internal address (for example `localhost:10000` or an
     * internal host:port, never the public host), so a strict TRUSTED_HOSTS list would fail every health check and the deploy
     * would never go live. Only GET/HEAD of the static health route skips the list: it builds no URL, reads no input
     * and returns a fixed body. Every other request keeps the strict allow-list.
     */
    public function handle(Request $request, $next)
    {
        if ($this->isHealthProbe($request)) {
            // Trusted host patterns are static: clear any list an earlier request in this process set.
            Request::setTrustedHosts([]);

            return $next($request);
        }

        return parent::handle($request, $next);
    }

    private function isHealthProbe(Request $request): bool
    {
        // The real verb (no _method / X-HTTP-Method-Override) and the exact path: anything else fails closed.
        return in_array($request->getRealMethod(), ['GET', 'HEAD'], true)
            && $request->getPathInfo() === self::HEALTH_PATH;
    }
}
