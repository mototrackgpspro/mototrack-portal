<?php

return [
    'sound' => env('FCM_SOUND', 'default'),
    'channel_id' => env('FCM_CHANNEL_ID'),
    'http' => [
        'sender_id' => env('FCM_SENDER_ID'), // todo: remove after all servers are migrated to v1
        'bridge_url' => 'http://rastreogps.app/api/firebase',
    ],
    'web' => [
        'enabled' => env('FCM_WEB_ENABLED', false),
        'api_key' => env('FCM_WEB_API_KEY'),
        'auth_domain' => env('FCM_WEB_AUTH_DOMAIN'),
        'project_id' => env('FCM_WEB_PROJECT_ID'),
        'storage_bucket' => env('FCM_WEB_STORAGE_BUCKET'),
        'messaging_sender_id' => env('FCM_WEB_MESSAGING_SENDER_ID'),
        'app_id' => env('FCM_WEB_APP_ID'),
        'vapid_key' => env('FCM_WEB_VAPID_KEY'),
    ],
];