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
];
