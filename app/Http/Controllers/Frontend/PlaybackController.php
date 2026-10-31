<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use CustomFacades\ModalHelpers\PlaybackModalHelper;
use Formatter;

/**
 * Playback page: pick a device and a time range, then replay its route on the map
 * with an animated marker (play / pause / stop / speed / timeline).
 * Positions come from the same PlaybackModalHelper the mobile API uses (api.get_playback).
 */
class PlaybackController extends Controller
{
    public function index()
    {
        if (! $this->user->perm('history', 'view')) {
            abort(403);
        }

        $devices = $this->user->accessibleDevices()
            ->with('traccar')
            ->orderBy('devices.name', 'asc')
            ->get(['devices.id', 'devices.name', 'devices.imei', 'devices.plate_number', 'devices.sim_number', 'devices.traccar_device_id']);

        $speedUnit = trim(preg_replace('/^[\d.,\s]+/', '', Formatter::speed()->human(0)));

        return view('front::Playback.index', [
            'devices'   => $devices,
            'selected'  => (int) request('device_id'),
            'speedUnit' => $speedUnit ?: 'km/h',
        ]);
    }

    /**
     * JSON: device, range, points [{lat, lng, time, speed, course, ignition, timestamp}, ...]
     */
    public function data()
    {
        return response()->json(PlaybackModalHelper::get());
    }
}
