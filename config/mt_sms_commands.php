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
 * Keys must be unique across all groups.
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
            'label'    => 'Point to MotoTrack server (Domain)',
            'commands' => ['SERVER,1,gps.mototrack24.com,6023,0#', 'RESET#'],
            'menu'     => true,
            'note'     => 'Points the tracker to gps.mototrack24.com:6023 (domain mode), then restarts.',
        ],
        'server_ip' => [
            'label'    => 'Point to MotoTrack server (Direct IP)',
            'commands' => ['SERVER,0,104.207.82.75,6023,0#', 'RESET#'],
            'menu'     => true,
            'note'     => 'Points the tracker directly to 104.207.82.75:6023 (bypasses SIM/carrier DNS), then restarts. Use if domain mode does not come online.',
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
        'position' => ['label' => 'Get location link (POSITION)', 'commands' => ['POSITION#'], 'menu' => false, 'note' => 'The tracker replies with its location.'],
        'check_server' => ['label' => 'Check server', 'commands' => ['SERVER#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'check_timer' => ['label' => 'Check upload interval', 'commands' => ['TIMER#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'check_hbt' => ['label' => 'Check heartbeat interval', 'commands' => ['HBT#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'check_distance' => ['label' => 'Check distance interval', 'commands' => ['DISTANCE#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'check_sends' => ['label' => 'Check GPS on-time after stopping', 'commands' => ['SENDS#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'check_angle' => ['label' => 'Check turn (angle) upload', 'commands' => ['ANGLEREP#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'check_sos' => ['label' => 'Check SOS numbers', 'commands' => ['SOS#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'check_center' => ['label' => 'Check center number', 'commands' => ['CENTER#'], 'menu' => false, 'note' => 'Shows the current setting.'],
    ],

    'Tracking intervals' => [
        'timer_10_10' => ['label' => 'Upload every 10 s moving, 10 s parked', 'commands' => ['TIMER,10,10#'], 'menu' => false, 'note' => 'Uses more mobile data while parked.'],
        'timer_10_60' => ['label' => 'Upload every 10 s moving, 60 s parked', 'commands' => ['TIMER,10,60#'], 'menu' => false, 'note' => 'The usual MotoTrack setting.'],
        'timer_30_300' => ['label' => 'Upload every 30 s moving, 5 min parked', 'commands' => ['TIMER,30,300#'], 'menu' => false, 'note' => 'Uses less mobile data.'],
        'distance_100' => ['label' => 'Upload every 100 m', 'commands' => ['DISTANCE,100#'], 'menu' => false, 'note' => 'Sends a point every 100 meters instead of by time.'],
        'distance_300' => ['label' => 'Upload every 300 m', 'commands' => ['DISTANCE,300#'], 'menu' => false, 'note' => 'Sends a point every 300 meters instead of by time.'],
        'distance_off' => ['label' => 'Distance upload off', 'commands' => ['DISTANCE,0#'], 'menu' => false, 'note' => 'Turns off upload by distance.'],
        'angle_on' => ['label' => 'Turn (angle) upload on', 'commands' => ['ANGLEREP,ON#'], 'menu' => false, 'note' => 'Sends an extra point when the vehicle turns, for smoother routes.'],
        'angle_off' => ['label' => 'Turn (angle) upload off', 'commands' => ['ANGLEREP,OFF#'], 'menu' => false, 'note' => 'No extra points on turns.'],
        'sends_5' => ['label' => 'GPS off 5 min after stopping', 'commands' => ['SENDS,5#'], 'menu' => false, 'note' => 'GPS stays on for 5 minutes after the vehicle stops.'],
        'sends_30' => ['label' => 'GPS off 30 min after stopping', 'commands' => ['SENDS,30#'], 'menu' => false, 'note' => 'GPS stays on for 30 minutes after the vehicle stops.'],
    ],

    'Alarms' => [
        'vib_check' => ['label' => 'Vibration alarm: check', 'commands' => ['SENALM#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'vib_on' => ['label' => 'Vibration alarm: on', 'commands' => ['SENALM,ON,0#'], 'menu' => false, 'note' => 'Alerts go to MotoTrack only, the tracker does not call or send SMS.'],
        'vib_off' => ['label' => 'Vibration alarm: off', 'commands' => ['SENALM,OFF#'], 'menu' => false, 'note' => 'Turns the vibration alarm off.'],
        'vib_low' => ['label' => 'Vibration sensitivity: level 2', 'commands' => ['LEVEL,2#'], 'menu' => false, 'note' => 'Levels are 1 to 5. Not every model supports this.'],
        'vib_mid' => ['label' => 'Vibration sensitivity: level 3', 'commands' => ['LEVEL,3#'], 'menu' => false, 'note' => 'Levels are 1 to 5. Not every model supports this.'],
        'vib_high' => ['label' => 'Vibration sensitivity: level 4', 'commands' => ['LEVEL,4#'], 'menu' => false, 'note' => 'Levels are 1 to 5. Not every model supports this.'],
        'defense_1' => ['label' => 'Arm alarm 1 min after ignition off', 'commands' => ['DEFENSE,1#'], 'menu' => false, 'note' => 'Delay before the vibration alarm is armed.'],
        'defense_10' => ['label' => 'Arm alarm 10 min after ignition off', 'commands' => ['DEFENSE,10#'], 'menu' => false, 'note' => 'Delay before the vibration alarm is armed.'],
        'power_check' => ['label' => 'Power cut alarm: check', 'commands' => ['POWERALM#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'power_on' => ['label' => 'Power cut alarm: on', 'commands' => ['POWERALM,ON,0#'], 'menu' => false, 'note' => 'Alerts go to MotoTrack only, the tracker does not call or send SMS.'],
        'power_off' => ['label' => 'Power cut alarm: off', 'commands' => ['POWERALM,OFF#'], 'menu' => false, 'note' => 'You will no longer be told if someone disconnects the tracker.'],
        'bat_check' => ['label' => 'Low battery alarm: check', 'commands' => ['BATALM#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'bat_on' => ['label' => 'Low battery alarm: on', 'commands' => ['BATALM,ON,0#'], 'menu' => false, 'note' => 'Alerts go to MotoTrack only, the tracker does not call or send SMS.'],
        'bat_off' => ['label' => 'Low battery alarm: off', 'commands' => ['BATALM,OFF#'], 'menu' => false, 'note' => 'Turns the low battery alarm off.'],
        'speed_check' => ['label' => 'Overspeed alarm: check', 'commands' => ['SPEED#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'speed_60' => ['label' => 'Overspeed alarm: 60 km/h', 'commands' => ['SPEED,ON,20,60,0#'], 'menu' => false, 'note' => 'Over 60 km/h for 20 seconds. Alerts go to MotoTrack only, the tracker does not call or send SMS.'],
        'speed_80' => ['label' => 'Overspeed alarm: 80 km/h', 'commands' => ['SPEED,ON,20,80,0#'], 'menu' => false, 'note' => 'Over 80 km/h for 20 seconds. Alerts go to MotoTrack only, the tracker does not call or send SMS.'],
        'speed_100' => ['label' => 'Overspeed alarm: 100 km/h', 'commands' => ['SPEED,ON,20,100,0#'], 'menu' => false, 'note' => 'Over 100 km/h for 20 seconds. Alerts go to MotoTrack only, the tracker does not call or send SMS.'],
        'speed_off' => ['label' => 'Overspeed alarm: off', 'commands' => ['SPEED,OFF#'], 'menu' => false, 'note' => 'Turns the overspeed alarm off.'],
        'moving_check' => ['label' => 'Movement alarm: check', 'commands' => ['MOVING#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'moving_300' => ['label' => 'Movement alarm: on (300 m)', 'commands' => ['MOVING,ON,300,0#'], 'menu' => false, 'note' => 'Alerts if the vehicle moves 300 m from where it is now. Alerts go to MotoTrack only, the tracker does not call or send SMS.'],
        'moving_off' => ['label' => 'Movement alarm: off', 'commands' => ['MOVING,OFF#'], 'menu' => false, 'note' => 'Turns the movement alarm off.'],
        'acc_check' => ['label' => 'Ignition alarm: check', 'commands' => ['ACCALM#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'acc_off' => ['label' => 'Ignition alarm: off', 'commands' => ['ACCALM,OFF#'], 'menu' => false, 'note' => 'Turns the ignition alarm off.'],
        'sos_alarm_check' => ['label' => 'SOS alarm: check', 'commands' => ['SOSALM#'], 'menu' => false, 'note' => 'Shows the current setting.'],
        'sos_alarm_off' => ['label' => 'SOS alarm: off', 'commands' => ['SOSALM,OFF#'], 'menu' => false, 'note' => 'Turns the SOS button alarm off.'],
    ],
];
