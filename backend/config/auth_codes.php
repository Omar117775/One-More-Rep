<?php

return [
    /* Six-digit email codes (email verification and password reset). Limits are DB-backed (auth_codes rows). */
    'ttl_minutes' => (int) env('AUTH_CODE_TTL_MINUTES', 15),
    'max_attempts' => (int) env('AUTH_CODE_MAX_ATTEMPTS', 5),
    'resend_cooldown_seconds' => (int) env('AUTH_CODE_RESEND_COOLDOWN_SECONDS', 60),
    'max_per_hour' => (int) env('AUTH_CODE_MAX_PER_HOUR', 5),

    /* Per-account caps over a rolling 24 h (DB-backed): failed attempts summed over all codes, and codes issued, per purpose. */
    'max_failed_per_day' => (int) env('AUTH_CODE_MAX_FAILED_PER_DAY', 10),
    'max_issues_per_day' => (int) env('AUTH_CODE_MAX_ISSUES_PER_DAY', 10),

    /* Forgot-password response-time floor (milliseconds) so an unknown account is not told apart by timing. 0 in tests. */
    'forgot_password_min_response_ms' => (int) env('AUTH_FORGOT_MIN_RESPONSE_MS', 1500),
];
