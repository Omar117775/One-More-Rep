<?php

/*
|--------------------------------------------------------------------------
| Cross-Origin Resource Sharing (CORS)
|--------------------------------------------------------------------------
|
| CORS only controls which *browser* origins may read API responses. It is not
| authentication or authorization (every request is still authenticated and
| authorized by Sanctum, roles and policies), and it does not affect the
| mobile app, which is not a browser. The coach and admin dashboards are
| served from the same origin as the API and need no CORS either.
|
| CORS_ALLOWED_ORIGINS: comma-separated exact origins (scheme://host[:port]),
| for example "https://staging.example.com". Never "*" in production
| (`php artisan app:production-check` fails on it).
| Unset: no cross-origin browser access, except localhost / 127.0.0.1 on any
| port in the local and testing environments (Flutter web / dev tooling).
| (QA-20261118-0215 P3-01: the previous config allowed every origin.)
*/

$origins = array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')))));
$isLocal = in_array((string) env('APP_ENV', 'production'), ['local', 'testing'], true);

return [

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => ($origins === [] && $isLocal)
        ? ['#^https?://(localhost|127\.0\.0\.1)(:\d+)?$#']
        : [],

    // The API client sends Accept, Authorization and Content-Type; the rest are standard request headers.
    'allowed_headers' => ['Accept', 'Accept-Language', 'Authorization', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => ['Retry-After'],

    'max_age' => 600,

    // Bearer tokens only: browsers never send cookies cross-origin to the API.
    'supports_credentials' => false,

];
