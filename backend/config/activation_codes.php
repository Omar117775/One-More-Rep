<?php

return [
    /*
    | HMAC-SHA256 pepper for activation-code hashes. Falls back to the application key when empty.
    | Rotating it invalidates every unredeemed code (they must be reissued).
    */
    'pepper' => env('ACTIVATION_CODE_PEPPER'),

    /* Days an unredeemed code stays valid after issue (PRODUCT_DECISIONS_R1 #13). */
    'expiry_days' => 30,
];
