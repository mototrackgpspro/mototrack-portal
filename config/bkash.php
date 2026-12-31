<?php

// bKash direct checkout (Tokenized Checkout without agreement). The merchant keys and the sandbox / live choice are on
// Admin > Billing > Payment gateways, not here.
return [
    // bKash has two API versions and gives each merchant keys for one of them. Saving the keys on the admin page tries
    // them in this order and remembers the one that works (see BkashClient::verify). Do not change the keys 'v1', 'v2'.
    'versions' => [
        'v1' => [
            'base'  => '/v1.2.0-beta/tokenized/checkout/',
            'paths' => ['grant' => 'token/grant', 'refresh' => 'token/refresh', 'create' => 'create', 'execute' => 'execute', 'query' => 'payment/status'],
        ],
        'v2' => [
            'base'  => '/v2/tokenized-checkout/',
            'paths' => ['grant' => 'auth/grant-token', 'refresh' => 'auth/refresh-token', 'create' => 'payment/create', 'execute' => 'payment/execute', 'query' => 'query/payment'],
        ],
    ],

    'hosts' => [
        'sandbox' => 'https://tokenized.sandbox.bka.sh',
        'live'    => 'https://tokenized.pay.bka.sh',
    ],

    // User ids that may pay while the environment is "sandbox" (comma separated). A sandbox payment uses fake money but
    // renews the vehicle for real, so nobody else sees bKash until the environment is "live". Empty = nobody.
    'sandbox_users' => array_values(array_filter(array_map('intval', explode(',', (string) env('BKASH_SANDBOX_USERS', ''))))),
];
