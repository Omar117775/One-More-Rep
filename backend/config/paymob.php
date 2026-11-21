<?php

/*
|--------------------------------------------------------------------------
| Paymob payment gateway (docs/architecture/PAYMOB_PAYMENT_MIGRATION_PLAN.md)
|--------------------------------------------------------------------------
|
| Secrets come from the environment only and are never logged, returned by the API or sent to clients.
| `public_key` is the only value that appears in a checkout URL (it is designed to be public).
| Paid checkout is unavailable (503 payments_unavailable) until secret_key, public_key, hmac_secret and at least one
| integration id are set; zero-value (100 % voucher) checkout never needs the gateway.
*/

return [
    'base_url' => rtrim((string) env('PAYMOB_BASE_URL', 'https://accept.paymob.com'), '/'),
    'secret_key' => env('PAYMOB_SECRET_KEY'),
    'public_key' => env('PAYMOB_PUBLIC_KEY'),
    'hmac_secret' => env('PAYMOB_HMAC_SECRET'),
    'card_integration_id' => env('PAYMOB_CARD_INTEGRATION_ID'),
    'wallet_integration_id' => env('PAYMOB_WALLET_INTEGRATION_ID'),

    // Public https URLs. Empty means "derive from APP_URL": /api/v1/webhooks/paymob and /payments/paymob/return.
    'notification_url' => env('PAYMOB_NOTIFICATION_URL'),
    'redirection_url' => env('PAYMOB_REDIRECTION_URL'),

    // How long a pending checkout stays payable (also sent to Paymob as the intention expiration).
    'checkout_ttl_minutes' => (int) env('PAYMOB_CHECKOUT_TTL_MINUTES', 30),
    'timeout' => (int) env('PAYMOB_TIMEOUT_SECONDS', 15),

    // Refunds / voids (UNVERIFIED against the sandbox: see docs/architecture/PAYMENTS.md). Paths are relative to base_url.
    // Auth header is `Authorization: {scheme} {key}`; the key defaults to the secret key when refund_auth_key is empty.
    'refund_path' => env('PAYMOB_REFUND_PATH', 'api/acceptance/void_refund/refund'),
    'void_path' => env('PAYMOB_VOID_PATH', 'api/acceptance/void_refund/void'),
    'refund_auth_scheme' => env('PAYMOB_REFUND_AUTH_SCHEME', 'Token'),
    'refund_auth_key' => env('PAYMOB_REFUND_AUTH_KEY'),

    // A refund stuck requested/pending can be resolved (closed as failed) by a super admin after this many minutes.
    'refund_resolve_grace_minutes' => (int) env('PAYMOB_REFUND_RESOLVE_GRACE_MINUTES', 15),

    // A refund the provider ACCEPTED (id or success in its answer) can only be resolved as failed after this many hours.
    'refund_accepted_resolve_grace_hours' => (int) env('PAYMOB_REFUND_ACCEPTED_RESOLVE_GRACE_HOURS', 72),

    // Webhook retry (payments:process-gateway-events): minutes before attempt N+1 (last value repeats) and the cap.
    'retry_backoff_minutes' => [1, 2, 5, 10, 30, 60, 120, 240, 360],
    'retry_max_attempts' => (int) env('PAYMOB_RETRY_MAX_ATTEMPTS', 12),

    // Per-IP webhook rate limit (requests per minute).
    'webhook_per_minute' => (int) env('PAYMOB_WEBHOOK_PER_MINUTE', 120),

    // Retired manual flows (Paymob migration, owner decision "honour until done"). Both default to false: new manual
    // payment submissions and new activation-code issuance answer 410. Existing submitted payments can still be
    // approved or rejected and existing unexpired codes can still be redeemed regardless of these flags.
    'legacy_manual_payments' => (bool) env('LEGACY_MANUAL_PAYMENTS_ENABLED', false),
    'legacy_code_issuance' => (bool) env('LEGACY_CODE_ISSUANCE_ENABLED', false),
];
