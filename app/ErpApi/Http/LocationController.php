<?php

namespace App\ErpApi\Http;

use App\ErpApi\Support\DeviceData;
use App\ErpApi\Support\ErpTime;
use Illuminate\Http\Request;
use Tobuli\Entities\Device;

/**
 * GET /erp-api/v1/locations - the latest position of every device, in one call.
 */
class LocationController extends BaseController
{
    public function index(Request $request)
    {
        $devices = $this->devices($request)->orderBy('devices.id')->get();
        \Tobuli\Services\DeviceDistance::instance()->preloadOdometer($devices->pluck('id')->all());

        $items = $devices->map(function (Device $d) {
            return $this->present($d);
        })->values();

        return response()->json([
            'generated_at' => ErpTime::fromTimestamp(time()),
            'count'        => $items->count(),
            'items'        => $items,
        ]);
    }

    private function present(Device $d): array
    {
        $t = $d->traccar;
        $p = $t ? DeviceData::params($t->other) : [];

        $lat = $t && !empty($t->lastValidLatitude) ? (float)$t->lastValidLatitude : null;
        $lng = $t && !empty($t->lastValidLongitude) ? (float)$t->lastValidLongitude : null;

        $heartbeat = $t ? max((int)ErpTime::stamp($t->server_time), (int)ErpTime::stamp($t->ack_time)) : 0;

        $online = $t
            && $d->active
            && !$d->isExpired()
            && $d->getTimeoutStatus() !== Device::STATUS_OFFLINE;

        return [
            'imei'               => $d->imei,
            'lat'                => $lat,
            'lng'                => $lng,
            // time of the GPS fix. Can be old while the device is online (no fix, e.g. under a roof).
            'gps_time'           => $t ? ErpTime::out($t->time) : null,
            // last time the device talked to the server
            'heartbeat_time'     => $heartbeat ? ErpTime::fromTimestamp($heartbeat) : null,
            'speed_kmh'          => $online && $t ? round((float)$t->speed, 1) : 0.0,
            'heading_deg'        => $t && $t->course !== null ? (int)round($t->course) % 360 : null,
            'ignition_on'        => $this->ignition($d, $p),
            'online'             => (bool)$online,
            'odometer_km'        => $t ? \Tobuli\Services\DeviceDistance::instance()->odometerKm($d, false) : DeviceData::odometerKm($p),
            'satellites'         => DeviceData::satellites($p),
            'external_power_on'  => DeviceData::externalPower($p),
            'backup_battery_pct' => DeviceData::backupBatteryPct($p),
        ];
    }

    private function ignition(Device $d, array $p): ?bool
    {
        if (($v = DeviceData::ignition($p)) !== null) {
            return $v;
        }

        return $d->getEngineStatus();
    }
}
