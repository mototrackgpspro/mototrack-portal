<?php
/*
 * MotoTrack: vehicle pictures for the device list / device panel.
 *
 * The type is found from the device name + plate number (or the group name).
 * Pictures live in public/images/mt-vehicles/<type>_<state>.webp
 * with state = running (green), idle (yellow), stopped (red), offline (grey).
 *
 * A type is used only when all 4 of its pictures exist; until then its
 * "fallback" picture is shown (car / truck / bike), so nothing shows broken.
 *
 * Rules are checked from top to bottom - the first match wins.
 * To add a type: add a line here and put its 4 .webp files in the folder.
 */

if ( ! function_exists('mt_vehicle_rules')) {

    function mt_vehicle_rules()
    {
        return [
            // type          label            fallback   keywords (whole words, plural "S"/"ES" also match)
            'ambulance'   => ['Ambulance',    'car',   ['AMBULANCE']],
            'easy_bike'   => ['Easy bike',    'car',   ['EASY BIKE', 'EASYBIKE', 'AUTO BIKE', 'AUTOBIKE']],
            'rickshaw'    => ['Auto rickshaw', 'car',  ['AUTO RICKSHAW', 'AUTORICKSHAW', 'RICKSHAW']],
            'bike'        => ['Bike',         null,    ['BIKE', 'MOTOR CYCLE', 'MOTORCYCLE', 'MOTORBIKE', 'MOTOR BIKE', 'SCOOTY', 'SCOOTER']],
            'cng'         => ['CNG',          'car',   ['CNG', 'TEMPO']],
            'microbus'    => ['Microbus',     'car',   ['MICROBUS', 'MICRO BUS', 'MICRO', 'HIACE', 'NOAH', 'VOXY']],
            'minibus'     => ['Minibus',      'truck', ['MINIBUS', 'MINI BUS']],
            'bus'         => ['Bus',          'truck', ['BUS', 'COACH']],
            'tanker'      => ['Tanker',       'truck', ['TANKER', 'OIL TANKER']],
            'covered_van' => ['Covered van',  'truck', ['COVERED VAN', 'COVERED', 'VAN']],
            'pickup'      => ['Pickup',       'truck', ['PICKUP', 'PICK UP']],
            'tractor'     => ['Tractor',      'truck', ['TRACTOR']],
            'truck'       => ['Truck',        null,    ['TRUCK', 'LORRY', 'TRAILER', 'DUMP TRUCK']],
            'jeep'        => ['Jeep',         'car',   ['JEEP', 'SUV', 'PRADO', 'PAJERO']],
            'car'         => ['Car',          null,    ['CAR', 'PRIVATE', 'SEDAN']],
        ];
    }

    // plate number series (checked after the keywords above, same as before)
    function mt_vehicle_plate_rules()
    {
        return [
            'bike'  => ['HA', 'LA'],
            'bus'   => ['BA'],
            'truck' => ['TA', 'DA', 'NA', 'MA', 'THA', 'JA', 'JHA'],
        ];
    }

    // types whose 4 pictures are all present
    function mt_vehicle_available()
    {
        static $available = null;

        if ($available === null) {
            $available = [];
            foreach (array_keys(mt_vehicle_rules()) as $type) {
                $ok = true;
                foreach (['running', 'idle', 'stopped', 'offline'] as $state) {
                    if ( ! is_file(public_path('images/mt-vehicles/' . $type . '_' . $state . '.webp'))) {
                        $ok = false;
                        break;
                    }
                }
                if ($ok) $available[] = $type;
            }
        }

        return $available;
    }

    function mt_vehicle_text($text)
    {
        return ' ' . strtoupper(preg_replace('/[^A-Za-z0-9]+/', ' ', (string) $text)) . ' ';
    }

    // vehicle type from free text (name + plate); null when nothing matches and $default is null
    function mt_vehicle_type($text, $withPlates = true, $default = 'car')
    {
        $t = mt_vehicle_text($text);

        foreach (mt_vehicle_rules() as $type => $rule) {
            $words = implode('|', array_map(function ($w) { return preg_quote($w, '/'); }, $rule[2]));
            if (preg_match('/ (' . $words . ')(?:S|ES)? /', $t)) return $type;
        }

        if ($withPlates) {
            foreach (mt_vehicle_plate_rules() as $type => $codes) {
                if (preg_match('/ (' . implode('|', $codes) . ') /', $t)) return $type;
            }
        }

        return $default;
    }

    // the picture type really shown (falls back while a type has no pictures yet)
    function mt_vehicle_shown($type)
    {
        $rules = mt_vehicle_rules();

        if (in_array($type, mt_vehicle_available(), true)) return $type;

        $fallback = $rules[$type][1] ?? null;

        return $fallback ?: 'car';
    }

    // type of a device: the type chosen in the device form wins, otherwise found from name + plate
    function mt_vehicle_manual($device)
    {
        $set = (string) ($device->vehicle_type ?? '');

        return ($set !== '' && isset(mt_vehicle_rules()[$set])) ? $set : null;
    }

    function mt_vehicle_type_of($device)
    {
        return mt_vehicle_manual($device) ?: mt_vehicle_type($device->name . ' ' . $device->plate_number);
    }

    // choices for the "Vehicle type" select (empty value = automatic)
    function mt_vehicle_options($device = null)
    {
        $auto = 'Automatic';
        if ($device && ($device->name || $device->plate_number)) {
            $detected = mt_vehicle_type($device->name . ' ' . $device->plate_number);
            $auto .= ' (detected: ' . mt_vehicle_rules()[$detected][0] . ')';
        }

        $options = ['' => $auto];
        foreach (mt_vehicle_rules() as $type => $rule) {
            $options[$type] = $rule[0];
        }

        return $options;
    }

    // rules for the browser (same order)
    function mt_vehicle_js_config()
    {
        $rules = [];
        foreach (mt_vehicle_rules() as $type => $rule) {
            $rules[] = ['type' => $type, 'label' => $rule[0], 'fallback' => $rule[1], 'words' => $rule[2]];
        }

        return [
            'rules'     => $rules,
            'plates'    => mt_vehicle_plate_rules(),
            'available' => mt_vehicle_available(),
        ];
    }
}
