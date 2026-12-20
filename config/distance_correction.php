<?php

/*
 * MotoTrack: per-vehicle km correction, to match a vehicle's dashboard odometer.
 * device id => factor. Every km shown for that vehicle (Playback, reports, app, odometer) is multiplied by it.
 * Vehicles not listed are not changed. Stored positions and hourly totals are not changed: remove the line to undo.
 */
return [
    2 => 0.96,   // DM GA 32-4468, TEST: dashboard 146 km against 152 km GPS (20 Dec 2026)
];
