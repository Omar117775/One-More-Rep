<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Strict activation gate (PRODUCT_DECISIONS_R1 H; docs/architecture/ACTIVATION_AND_PROGRESS.md)
    |--------------------------------------------------------------------------
    |
    | When true, a trainee that has not been activated gets 403 `activation_required` on every protected
    | route. Coaches and super admins are exempt. This is an operational kill-switch only: leave it on
    | in production.
    */
    // An empty or unparsable value (e.g. a copied .env.example) keeps the gate ON.
    // Only an explicit false/0/off/no turns it off (env() already turns the string "false" into a boolean).
    'gate_enabled' => ! (env('ACTIVATION_GATE_ENABLED') === false || in_array(strtolower(trim((string) env('ACTIVATION_GATE_ENABLED'))), ['0', 'off', 'no', 'false'], true)),

    /* Failed redemptions allowed per user per hour before 429. */
    'max_failed_redeems_per_hour' => 10,

    /* Registration limits: per IP per hour, per email (HMAC) per day, and a global per-minute breaker. */
    'register' => [
        'per_ip_per_hour' => 5,
        'per_email_per_day' => 3,
        'global_per_minute' => 60,
    ],

    /* Admin-issued code lifetime bounds (days). */
    'admin_code_min_days' => 1,
    'admin_code_max_days' => 90,

    /*
    | Plan-based batch codes (docs/architecture/PLAN_CODES.md): codes per batch, insert chunk size, expiry bounds
    | (days; a batch may also have no expiry) and the size of a bulk revoke by explicit id list.
    */
    'batch' => [
        'max_quantity' => 5000,
        'chunk_size' => 500,
        'min_expiry_days' => 1,
        'max_expiry_days' => 730,
        'max_bulk_revoke_ids' => 500,
    ],
];
