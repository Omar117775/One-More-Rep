<?php

/*
|--------------------------------------------------------------------------
| Payments
|--------------------------------------------------------------------------
|
| Provider-agnostic. `PAYMENTS_GATEWAY=none` (default) binds UnavailablePaymentGateway: no online payment, only
| zero-value (100 % voucher) purchases activate access. `mock` binds MockPaymentGateway for test environments
| (no real money, completed through MockPaymentService). A real provider needs owner approval.
| Payment tables and records are kept as history.
*/

return [
    // none | mock. Never `mock` in production (php artisan production:check fails on it).
    'gateway' => env('PAYMENTS_GATEWAY', 'none'),

    // How long a signed mock checkout page stays valid (minutes; also bounded by the checkout expiry).
    'mock_signed_url_minutes' => 30,

    // Retired manual flows. Both default to false: new manual payment submissions and new activation-code issuance
    // answer 410. Existing submitted payments can still be approved or rejected and existing unexpired codes can
    // still be redeemed regardless of these flags.
    'legacy_manual_payments' => (bool) env('LEGACY_MANUAL_PAYMENTS_ENABLED', false),
    'legacy_code_issuance' => (bool) env('LEGACY_CODE_ISSUANCE_ENABLED', false),

    // How long a pending checkout stays payable (only relevant if a gateway is ever bound again).
    'checkout_ttl_minutes' => (int) env('PAYMENTS_CHECKOUT_TTL_MINUTES', 30),

    // A refund stuck requested/pending can be closed as failed by a super admin after this many minutes.
    'refund_resolve_grace_minutes' => (int) env('PAYMENTS_REFUND_RESOLVE_GRACE_MINUTES', 15),

    // A refund that was ACCEPTED (provider id or success recorded) can only be closed as failed after this many hours.
    'refund_accepted_resolve_grace_hours' => (int) env('PAYMENTS_REFUND_ACCEPTED_RESOLVE_GRACE_HOURS', 72),
];
