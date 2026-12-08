<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Local Development Seeder Passwords
    |--------------------------------------------------------------------------
    |
    | These values are used only by DevTestAccountSeeder. The seeder refuses to
    | run outside the local environment and skips account creation when any of
    | these values are blank. Never commit real passwords; set them in your
    | local .env file instead.
    |
    */
    'passwords' => [
        'admin' => env('DEV_ADMIN_PASSWORD'),
        'coach' => env('DEV_COACH_PASSWORD'),
        'trainee' => env('DEV_TRAINEE_PASSWORD'),
    ],

    /*
    | Safety allow-list for `php artisan dev:provision-test-accounts` and
    | `dev:provision-qa-accounts` (APP_ENV=local only). The default connection must
    | point at a loopback host, an allow-listed port (a loopback SSH tunnel or port
    | forward to a remote server usually listens on a different local port) and one
    | of these databases.
    */
    'provisioning' => [
        'allowed_hosts' => ['127.0.0.1', 'localhost', '::1'],
        'allowed_ports' => array_values(array_filter(array_map('trim', explode(',', (string) env('DEV_PROVISION_PORTS', '5432'))))),
        'allowed_databases' => array_values(array_filter(array_map('trim', explode(',', (string) env('DEV_PROVISION_DATABASES', 'one_more_rep'))))),
    ],

    /*
    | Safety allow-list for `php artisan qa:provision-hosted-trainee`: the host of the ACTUAL connection (parsed from
    | DB_URL when set) must end with one of these suffixes. The hosted test database is Neon; a production database
    | (e.g. DigitalOcean) is refused by default. The command also refuses APP_ENV=production.
    */
    'hosted_qa' => [
        'allowed_host_suffixes' => array_values(array_filter(array_map('trim', explode(',', (string) env('QA_HOSTED_HOST_SUFFIXES', '.neon.tech'))))),
    ],
];
