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

    'nominatims' => [
        'http://65.108.17.98',
        'http://65.108.17.101'
    ]
];
