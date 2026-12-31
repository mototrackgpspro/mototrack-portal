<?php

// bKash direct checkout (Tokenized Checkout without agreement). The merchant keys and the sandbox / live choice are on
// Admin > Billing > Payment gateways, not here.
return [
    // Path and field names in Tobuli\Helpers\Payments\Bkash\BkashClient follow this version
    'version' => 'v1.2.0-beta',

    'hosts' => [
        'sandbox' => 'https://tokenized.sandbox.bka.sh',
        'live'    => 'https://tokenized.pay.bka.sh',
    ],

    // User ids that may pay while the environment is "sandbox" (comma separated). A sandbox payment uses fake money but
    // renews the vehicle for real, so nobody else sees bKash until the environment is "live". Empty = nobody.
    'sandbox_users' => array_values(array_filter(array_map('intval', explode(',', (string) env('BKASH_SANDBOX_USERS', ''))))),
];
