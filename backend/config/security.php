<?php

return [
    /*
    | Trusted proxies: comma list of IPs/CIDRs, or '*' (only if the app is reachable solely via the proxy).
    | Empty = trust none (X-Forwarded-* ignored). Read at request time through config so config:cache works.
    */
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    /*
    | Optional comma list of exact allowed Host values. Empty = no host restriction.
    */
    'trusted_hosts' => env('TRUSTED_HOSTS'),

    /*
    | Content-Security-Policy for Blade dashboards: enforce | report-only | off.
    | Uses a per-request nonce on inline <style>/<script> tags.
    */
    'csp_mode' => env('SECURITY_CSP_MODE', 'enforce'),

    // Optional CSP violation report endpoint (absolute URL or path). Unset = no reporting.
    'csp_report_uri' => env('SECURITY_CSP_REPORT_URI'),

    // Add includeSubDomains to HSTS. Leave off unless EVERY subdomain is HTTPS-only.
    'hsts_include_subdomains' => (bool) env('SECURITY_HSTS_INCLUDE_SUBDOMAINS', false),
];
