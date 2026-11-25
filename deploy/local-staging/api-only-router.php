<?php

/*
 * One More Rep — router for `php -S` in LOCAL STAGING (used by start-local-staging.ps1 instead of Laravel's server.php).
 * Only the mobile REST API (/api/...) reaches Laravel. Everything else (Blade dashboards, /, static files such as
 * .htaccess, any path traversal attempt) gets a bare 404 without touching Laravel or the filesystem.
 * The working directory must be backend/public (the script starts the server there).
 */

$path = rawurldecode((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?? '/'));

$allowed = str_starts_with($path, '/api/')
    && ! str_contains($path, '..')
    && ! str_contains($path, '\\')
    && ! str_contains($path, "\0");

if (! $allowed) {
    http_response_code(404);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo '{"message":"Not found."}';

    return true;
}

require getcwd().'/index.php';
