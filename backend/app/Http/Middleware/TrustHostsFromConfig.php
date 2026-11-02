<?php

namespace App\Http\Middleware;

use App\Support\TrustedNetworks;
use Illuminate\Http\Middleware\TrustHosts;

/** Reads security.trusted_hosts at request time. Unset means no host restriction. */
class TrustHostsFromConfig extends TrustHosts
{
    public function hosts()
    {
        return TrustedNetworks::hosts(config('security.trusted_hosts')) ?? [];
    }
}
