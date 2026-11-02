<?php

namespace App\Http\Middleware;

use App\Support\TrustedNetworks;
use Illuminate\Http\Middleware\TrustProxies;

/** Reads security.trusted_proxies at request time (env is not loaded when the kernel is built). */
class TrustProxiesFromConfig extends TrustProxies
{
    protected function proxies()
    {
        return parent::proxies() ?: TrustedNetworks::proxies(config('security.trusted_proxies'));
    }
}
