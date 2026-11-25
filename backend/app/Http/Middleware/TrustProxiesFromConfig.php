<?php

namespace App\Http\Middleware;

use App\Support\TrustedNetworks;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

/** Reads security.trusted_proxies at request time (env is not loaded when the kernel is built). */
class TrustProxiesFromConfig extends TrustProxies
{
    /**
     * Only the client IP and scheme are taken from a trusted proxy. X-Forwarded-Host/Port/Prefix are never trusted:
     * the host stays the request's own Host header (checked by TrustHostsFromConfig). Security review 2026-11-23.
     */
    protected $headers = Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO;

    protected function proxies()
    {
        return parent::proxies() ?: TrustedNetworks::proxies(config('security.trusted_proxies'));
    }
}
