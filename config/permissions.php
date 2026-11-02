<?php

return [
    'modes' => [
        'view' => 1,
        'edit' => 1,
        'remove' => 1
    ],

    'list' => [
        'devices' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 1,
        ],
        'beacons' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 1,
        ],
        'alerts' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 1,
        ],
        'events' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 1,
        ],
        'geofences' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 1,
        ],
        'routes' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 1,
        ],
        'poi' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 1,
        ],
        'reports' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'drivers' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'custom_events' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'user_gprs_templates' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'user_sms_templates' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'sms_gateway' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'send_command' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'history' => [
            'view' => 1,
            'edit' => 0,
            'remove' => 1,
        ],
        'maintenance' => [
            'view' => 1,
            'edit' => 0,
            'remove' => 0,
        ],
        'camera' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'device_camera' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'tasks' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'task_sets' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'chat' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 0,
        ],
        'media_categories' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        // Off by default; granted to admins by the blog permission migration
        // and to other users through the role/permission screens.
        'blog' => [
            'view'  => 0,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'forwards' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'device.imei' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.sim_number' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.forward' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.protocol' => [
            'view' => 1,
            'edit' => 0,
            'remove' => 0,
        ],
        'device.expiration_date' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.installation_date' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.sim_activation_date' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.sim_expiration_date' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.msisdn' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.custom_fields' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.device_type_id' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.authentication' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'device.model_id' => [
            'view' => 1,
            'edit' => 1,
            'remove' => 0,
        ],
        'sharing' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'checklist_template' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'checklist' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'checklist_activity' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 0,
        ],
        'checklist_qr_code' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'checklist_qr_pre_start_only' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'checklist_optional_image' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'device_configuration' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'device_route_types' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'device_expenses' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'call_actions' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'widget_template_webhook' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'custom_device_add' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'external_url' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'users' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 1,
        ],
        'user.login_token' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 0,
        ],
        'user.client_id' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 0,
        ],
        'user.login_periods' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 0,
        ],
        'user.only_one_session' => [
            'view'  => 1,
            'edit'  => 1,
            'remove'  => 0,
        ],
        'dashboard_region' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'device_certificate' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_daily' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_monthly' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_hourly' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_location' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_engine' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_speed' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_trip' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_lastlocation' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_activity' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_movement' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_alert' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_fuel_alert' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_device_activation' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_payment' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
        'rpt_due' => [
            'view'  => 1,
            'edit'  => 0,
            'remove'  => 0,
        ],
    ],

    'restricted' => [
        'user' => [
            'device.expiration_date' => [
                'view' => 1,
                'edit' => 0,
                'remove' => 0
            ],
            'users' => [
                'view' => 0,
                'edit' => 0,
                'remove' => 0
            ],
        ]
    ],
];