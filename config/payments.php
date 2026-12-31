<?php

// MotoTrack: only Bangladeshi payment methods are offered. The international gateways below are kept in the code
// but hidden ('visible' => 0): they are not listed on Admin > Billing > Payment gateways, on the website or in the apps.
return [
    'paypal' => [
        'logo'         => 'assets/images/payments/paypal.png',
        'visible'      => 0,
        'description'  => '',
        'environments' => [
            'live'    => 'Live',
            'sandbox' => 'Sandbox',
        ],
        'settings'     => [
            'http.ConnectionTimeOut' => 30,
            'log.LogEnabled'         => true,
            'log.FileName'           => storage_path('logs/paypal.log'),
            'log.LogLevel'           => 'ERROR',
        ],
    ],

    'stripe' => [
        'logo'         => 'assets/images/payments/stripe.png',
        'visible'      => 0,
        'description'  => 'Visa, MasterCard, American Express, Diners Club, JCB, and Discover',
        'environments' => [],
    ],

    'braintree' => [
        'logo'         => 'assets/images/payments/braintree.png',
        'visible'      => 0,
        'description'  => 'Visa, Mastercard, Amex, Discover, JCB, Diners, Maestro, UnionPay and Paypal',
        'environments' => [
            'production' => 'Live',
            'sandbox'    => 'Sandbox',
        ],
    ],

    'paydunya' => [
        'logo'         => 'assets/images/payments/paydunya.png',
        'visible'      => 0,
        'description'  => 'Orange Money, Joni Joni, Vitfè, VISA, MasterCard and GIM-UEMOA',
        'environments' => [
            'live' => 'Live',
            'test' => 'Sandbox',
        ],
    ],

    'mobile_direct_debit' => [
        'logo'         => 'assets/images/payments/mobile_direct_debit.png',
        'visible'      => 0,
        'description'  => 'Mobile Direct Debit',
        'environments' => [],
    ],

    'paysera' => [
        'logo'         => 'assets/images/payments/paysera.png',
        'visible'      => 0,
        'description'  => '',
        'environments' => [
            'production' => 'Live',
            'sandbox'    => 'Sandbox',
        ],
    ],

    'twocheckout' => [
        'logo'         => 'assets/images/payments/2checkout.png',
        'visible'      => 0,
        'description'  => '',
    ],

    'kevin' => [
        'logo'         => 'assets/images/payments/kevin.png',
        'visible'      => 0,
        'description'  => '',
    ],

    'asaas' => [
        'logo'         => 'assets/images/payments/asaas.png',
        'visible'      => 0,
        'description'  => '',
        'environments' => [
            'production' => 'Production',
            'sandbox'    => 'Sandbox',
        ],
    ],

    // before dgepay: the first method that is on is the default until one is chosen on the admin page
    'bkash' => [
        'logo'         => 'assets/images/payments/bkash.png',
        'visible'      => 1,
        'description'  => 'bKash',
        'environments' => [
            'sandbox' => 'Sandbox',
            'live'    => 'Live',
        ],
    ],

    'dgepay' => [
        'logo'         => 'assets/images/payments/dgepay.png',
        'visible'      => 1,
        'description'  => 'DGePay - Mobile Financial Services',
        'environments' => [
            'uat'    => 'UAT',
            'live'   => 'Live',
        ],
    ],
];