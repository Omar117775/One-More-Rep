<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Subscription enforcement (PRODUCT_DECISIONS_R1 #6, #7)
    |--------------------------------------------------------------------------
    |
    | When true, the `subscription.active` middleware blocks subscription-protected
    | writes for trainees and coaches without current access. Disable only for local
    | development or demos; never in production.
    |
    */
    'enforce' => env('SUBSCRIPTIONS_ENFORCE', true),

    /*
    | Currencies a plan may be priced in. Amounts are integer minor units (piastres).
    */
    'currencies' => ['EGP'],

    'default_currency' => 'EGP',

    /*
    | Maximum plan price in minor units (about 1 billion major units).
    */
    'max_price_minor' => 99_999_999_999,
];
