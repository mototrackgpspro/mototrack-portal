<?php

// MotoTrack: vehicles (name, plate or device id, comma separated) whose location is held while parked with the engine
// off. "all" = every vehicle, empty = off. Change it with PARKED_HOLD_DEVICES in .env, then restart gpswox-insert.
return [
    'devices' => env('PARKED_HOLD_DEVICES', 'Bogura LA 15-4717'),
];
