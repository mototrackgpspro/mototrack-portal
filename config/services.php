<?php

return [

	/*
	|--------------------------------------------------------------------------
	| Third Party Services
	|--------------------------------------------------------------------------
	|
	| This file is for storing the credentials for third party services such
	| as Stripe, Mailgun, Mandrill, and others. This file provides a sane
	| default location for this type of information, allowing packages
	| to have a conventional place to find your various credentials.
	|
	*/

	'mailgun' => [
		'domain' => '',
		'secret' => '',
	],

	'ses' => [
		'key' => '',
		'secret' => '',
		'region' => 'us-east-1',
	],

	'stripe' => [
		'model'  => 'App\User',
		'secret' => '',
	],

    // Amar Team (sales / inventory app) pushes approved sales to api/webhooks/amar-team
    'amar_team' => [
        'webhook_secret' => env('AMAR_TEAM_WEBHOOK_SECRET'),
        'acting_user_id' => env('AMAR_TEAM_ACTING_USER_ID'),   // admin used to create users / devices (default: first admin)
        'device_config_id' => env('AMAR_TEAM_DEVICE_CONFIG_ID'), // activation commands when brand / model do not match

        // device.updated: how Amar Team's expiry_date is applied. extend (default) = only a future date later than the
        // portal's own expiry; set = exactly as sent (a past date expires the device and the customer's account); off = ignored
        'device_expiry_mode' => env('AMAR_TEAM_DEVICE_EXPIRY_MODE', 'extend'),
        // device.updated: make a device (and its customer) that is not in the portal yet, like a sale (false = answer 404)
        'device_create_missing' => env('AMAR_TEAM_DEVICE_CREATE_MISSING', false),
        // device.updated: send the setup SMS (APN + server address) to a device that has never connected (once a day per device)
        'device_server_sms' => env('AMAR_TEAM_DEVICE_SERVER_SMS', true),

        // Device icon for a NEW device from a sale that has no icon_id: the sale's device.vehicle.type -> icon picture
        // (path under public/). Types are matched lower-case with spaces / dashes as "_". Unlisted types keep the default.
        'vehicle_type_icons' => [
            'car'         => 'images/device_icons/rotating/2.png',
            'private_car' => 'images/device_icons/rotating/2.png',
            'sedan'       => 'images/device_icons/rotating/2.png',
            'microbus'    => 'images/device_icons/rotating/1.png',
            'van'         => 'images/device_icons/rotating/1.png',
            'minivan'     => 'images/device_icons/rotating/1.png',
            'pickup'      => 'images/device_icons/rotating/3.png',
            'jeep'        => 'images/device_icons/rotating/5.png',
            'suv'         => 'images/device_icons/rotating/5.png',
            'covered_van' => 'images/device_icons/rotating/7.png',
            'lorry'       => 'images/device_icons/rotating/8.png',
            'truck'       => 'images/device_icons/rotating/9.png',
            'tanker'      => 'images/device_icons/rotating/92.png',
            'bus'         => 'images/device_icons/rotating/94.png',
        ],
    ],

    'streetview' => [
        'default' => env('streetview_default', 0),
    ],

    'snaptoroad' => [
        'key' => env('snaptoroad_key', env('google_api_key'))
    ],

    'google_maps' => [
        'key' => env('google_api_key')
    ],

    'speedlimit' => [
        'key' => env('speedlimit_key', null)
    ],

    // Support tickets of the customer app go to the Amar Team support system (V1\SupportController).
    // url: the Amar Team API, ending with /api/v1. key: the same value as Amar Team's CUSTOMER_TICKETS_KEY.
    'amar_team_support' => [
        'url' => env('AMAR_TEAM_SUPPORT_URL'),
        'key' => env('AMAR_TEAM_SUPPORT_KEY'),
    ],

    // SMS balance shown to admins in the top bar (SmsBalanceController). No key = no badge.
    'sms_balance' => [
        'url' => env('SMS_BALANCE_URL', 'https://api.automas.com.bd/getbalancev3'),
        'key' => env('SMS_BALANCE_API_KEY'),
        'low' => env('SMS_BALANCE_LOW', 100),   // red below this, green from this value up
    ],

    'nominatims' => [
        'http://65.108.17.98',
        'http://65.108.17.101'
    ]
];
