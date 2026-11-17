<?php

/**
 * MotoTrack: SMS commands for GT06 / Concox trackers, sent from the Devices table
 * (Actions menu -> SMS command). Each entry is sent to the device's SIM number by SMS,
 * one SMS per line, in this order.
 *
 * label    text shown in the menu and in the command list
 * commands SMS texts that are sent
 * menu     true = shown directly in the Actions menu (the rest are in "All SMS commands...")
 * danger   true = the confirm window shows a red warning
 * note     short help text shown in the confirm window
 */
return [

    'Settings' => [
        'update_settings' => [
            'label'    => 'Update settings',
            'commands' => ['TIMER,10,60#', 'HBT,1#', 'SENDS,30#', 'RESET#'],
            'menu'     => true,
            'note'     => 'Every 10 s while moving, every 60 s while parked, heartbeat every minute, GPS on for 30 min after stopping, then restart.',
        ],
        'server' => [
            'label'    => 'Point to MotoTrack server',
            'commands' => ['SERVER,1,gps.mototrack24.com,6023,0#', 'RESET#'],
            'menu'     => true,
            'note'     => 'Use when the tracker sends to a wrong server or was moved to another platform.',
        ],
        'timezone' => [
            'label'    => 'Set Bangladesh time zone',
            'commands' => ['GMT,E,6,0#'],
            'menu'     => false,
            'note'     => 'Sets the tracker clock to UTC+6.',
        ],
        'restart' => [
            'label'    => 'Restart tracker',
            'commands' => ['RESET#'],
            'menu'     => true,
            'note'     => 'Restarts the tracker. Use after changing settings or when it is stuck.',
        ],
    ],

    // MotoTrack: mobile data APN of the tracker's SIM. Without the right APN the tracker has no internet and never
    // reaches the server. The tracker restarts so the new APN is used at once.
    'APN (mobile data)' => [
        'apn_banglalink' => [
            'label'    => 'APN: Banglalink (blweb)',
            'commands' => ['APN,blweb#', 'RESET#'],
            'menu'     => false,
            'note'     => 'For a Banglalink SIM (019 / 014). Sets the APN to blweb, then restarts the tracker.',
        ],
        'apn_gp' => [
            'label'    => 'APN: Grameenphone (gpinternet)',
            'commands' => ['APN,gpinternet#', 'RESET#'],
            'menu'     => false,
            'note'     => 'For a Grameenphone SIM (017 / 013). Sets the APN to gpinternet, then restarts the tracker.',
        ],
        'apn_robi' => [
            'label'    => 'APN: Robi / Airtel (internet)',
            'commands' => ['APN,internet#', 'RESET#'],
            'menu'     => false,
            'note'     => 'For a Robi or Airtel SIM (018 / 016). Sets the APN to internet, then restarts the tracker.',
        ],
    ],

    'Engine' => [
        'engine_cut' => [
            'label'    => 'Engine cut',
            'commands' => ['RELAY,1#'],
            'menu'     => true,
            'danger'   => true,
            'note'     => 'Stops the engine (only if a relay is fitted). Make sure the vehicle is not moving.',
        ],
        'engine_restore' => [
            'label'    => 'Engine restore',
            'commands' => ['RELAY,0#'],
            'menu'     => true,
            'note'     => 'Lets the engine start again.',
        ],
        'engine_cut_old' => [
            'label'    => 'Engine cut (older GT06)',
            'commands' => ['DYD,000000#'],
            'menu'     => false,
            'danger'   => true,
            'note'     => 'For older GT06 versions that do not accept RELAY. 000000 is the default tracker password.',
        ],
        'engine_restore_old' => [
            'label'    => 'Engine restore (older GT06)',
            'commands' => ['HFYD,000000#'],
            'menu'     => false,
            'note'     => 'For older GT06 versions that do not accept RELAY.',
        ],
    ],

    'Check (the reply goes to the SMS gateway phone)' => [
        'param' => [
            'label'    => 'Check settings',
            'commands' => ['PARAM#'],
            'menu'     => true,
            'note'     => 'The tracker replies with its settings (TIMER, HBT, SENDS ...) to the SMS gateway number.',
        ],
        'status' => [
            'label'    => 'Check status',
            'commands' => ['STATUS#'],
            'menu'     => true,
            'note'     => 'GPS fix, GSM signal, ignition and power. The reply goes to the SMS gateway number.',
        ],
        'where' => [
            'label'    => 'Get location',
            'commands' => ['WHERE#'],
            'menu'     => false,
            'note'     => 'The reply goes to the SMS gateway number.',
        ],
        'url' => [
            'label'    => 'Get Google Maps link',
            'commands' => ['URL#'],
            'menu'     => false,
            'note'     => 'The reply goes to the SMS gateway number.',
        ],
        'gprsset' => [
            'label'    => 'Check APN / server',
            'commands' => ['GPRSSET#'],
            'menu'     => false,
            'note'     => 'Shows APN and server settings. The reply goes to the SMS gateway number.',
        ],
        'version' => [
            'label'    => 'Check firmware version',
            'commands' => ['VERSION#'],
            'menu'     => false,
            'note'     => 'The reply goes to the SMS gateway number.',
        ],
    ],
];
