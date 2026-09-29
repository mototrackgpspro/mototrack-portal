<?php

namespace Staff;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Device;

/**
 * Live status of vehicles for the Sales "Live Status" page:
 * where the vehicle is now and, in plain words, what is wrong with it
 * (offline, power cut, engine blocked, no GPS fix, expired, deactivated ...).
 */
class VehicleDiagnosis
{
    const NO_GPS_MINUTES = 30;   // online but last GPS fix older than this = GPS problem
    const EVENT_HOURS = 24;      // power-cut events looked at

    const STATUSES = [
        'moving'   => ['Moving',               '#2e7d32'],
        'engine'   => ['Engine on (idle)',     '#1976d2'],
        'stopped'  => ['Stopped',              '#00838f'],
        'power'    => ['Power cut',            '#ef6c00'],
        'blocked'  => ['Engine blocked',       '#6a1b9a'],
        'nogps'    => ['No GPS signal',        '#f9a825'],
        'offline'  => ['Offline',              '#d32f2f'],
        'never'    => ['Never connected',      '#616161'],
        'expired'  => ['Subscription expired', '#8e0000'],
        'inactive' => ['Deactivated',          '#9e9e9e'],
    ];

    /**
     * @param \Illuminate\Support\Collection $devices  devices with 'traccar' loaded
     * @param array $owners  [device_id => User]
     */
    public static function build($devices, array $owners = []): array
    {
        $ids = $devices->pluck('id')->map('intval')->all();
        $cutEvents = self::powerCutEvents($ids);

        $rows = [];
        foreach ($devices as $device) {
            $rows[] = self::one($device, $owners[$device->id] ?? null, $cutEvents[(int) $device->id] ?? null);
        }

        return $rows;
    }

    public static function one(Device $device, $owner = null, $cutEvent = null): array
    {
        $t = $device->traccar;
        $params = [];
        try {
            $params = array_change_key_case((array) $device->getParameters(), CASE_LOWER);
        } catch (\Throwable $e) {}

        $serverTime = self::time(optional($t)->server_time);
        $gpsTime    = self::time(optional($t)->time);
        $lat = (float) (optional($t)->lastValidLatitude ?? 0);
        $lng = (float) (optional($t)->lastValidLongitude ?? 0);

        $status = 'offline';
        try { $status = $device->getStatus(); } catch (\Throwable $e) {}

        $expired = false;
        try { $expired = $device->isExpired(); } catch (\Throwable $e) {}

        $speed = 0.0;
        try { $speed = round((float) $device->getSpeed(), 1); } catch (\Throwable $e) {}

        $powerCut = false;
        try { $powerCut = $device->isPowerCut(); } catch (\Throwable $e) {}
        if (!$powerCut && $cutEvent) {
            $powerCut = true;
        }

        $blocked = $status === Device::STATUS_BLOCKED || self::isTrue($params['blocked'] ?? null);
        $ignition = array_key_exists('ignition', $params) ? self::isTrue($params['ignition']) : (array_key_exists('acc', $params) ? self::isTrue($params['acc']) : null);

        $problems = [];
        $key = 'stopped';

        if (!$device->active) {
            $key = 'inactive';
            $problems[] = ['bad', 'The device is deactivated in MotoTrack (usually because the subscription was not renewed). Tracking is stopped until it is activated again.'];
        } elseif ($expired) {
            $key = 'expired';
            $problems[] = ['bad', 'Subscription expired on ' . self::human($device->expiration_date) . '. Renew to start tracking again.'];
        }

        if (!$serverTime) {
            if ($key === 'stopped') $key = 'never';
            $problems[] = ['bad', 'The tracker has never sent data. Check the installation, the SIM card (balance / data pack) and the server settings on the device.'];
        } elseif (!in_array($status, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK, Device::STATUS_BLOCKED], true) && $device->active && !$expired) {
            $key = 'offline';
            $problems[] = ['bad', 'No data for ' . $serverTime->diffForHumans(null, true) . ' (last seen ' . self::human(optional($t)->server_time) . '). Possible causes: SIM has no balance / data, no mobile network in the area, tracker power removed and backup battery empty, or the tracker was removed.'];
        }

        if ($powerCut) {
            if (in_array($key, ['stopped'], true)) $key = 'power';
            $when = $cutEvent ? ' (reported ' . self::human($cutEvent->time ?: $cutEvent->created_at) . ')' : '';
            $problems[] = ['warn', 'External power is disconnected' . $when . '. The tracker is running on its backup battery. Check the power wire / fuse / vehicle battery.'];
        }

        if ($blocked) {
            if (in_array($key, ['stopped', 'power'], true)) $key = 'blocked';
            $problems[] = ['warn', 'The engine is blocked (engine cut relay is active). The vehicle cannot start until it is unblocked.'];
        }

        if ($serverTime && in_array($status, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK], true)
            && (!$gpsTime || $gpsTime->lt(now()->subMinutes(self::NO_GPS_MINUTES)))) {
            if ($key === 'stopped') $key = 'nogps';
            $problems[] = ['warn', 'The tracker is online but has no GPS fix' . ($gpsTime ? ' since ' . self::human(optional($t)->time) : '') . '. The location shown may be old. Check the GPS antenna / placement (should see the sky).'];
        }

        // normal states when nothing more important was found
        if ($key === 'stopped') {
            if ($status === Device::STATUS_ONLINE && $speed > 0) {
                $key = 'moving';
            } elseif ($status === Device::STATUS_ENGINE || $ignition === true) {
                $key = 'engine';
            }
        }

        $battery = self::first($params, ['batterylevel', 'battery_level', 'battery']);
        $voltage = self::first($params, ['power', 'adc1', 'externalvoltage']);
        $gsm     = self::first($params, ['rssi', 'gsm', 'signal']);
        $sats    = self::first($params, ['sat', 'satellites', 'sats']);

        if ($battery !== null && is_numeric($battery) && (float) $battery <= 20 && $powerCut) {
            $problems[] = ['bad', 'Backup battery is low (' . $battery . '%). The tracker will go offline soon unless external power is restored.'];
        }

        if (!$problems) {
            $problems[] = ['ok', 'No problem found. The tracker is working normally.'];
        }

        [$label, $color] = self::STATUSES[$key];

        return [
            'id'          => (int) $device->id,
            'name'        => $device->name,
            'plate'       => $device->plate_number ?: '',
            'imei'        => $device->imei,
            'owner'       => $owner ? $owner->email : '',
            'owner_phone' => $owner ? ($owner->phone_number ?: '') : '',
            'lat'         => $lat,
            'lng'         => $lng,
            'has_pos'     => (bool) ($lat || $lng),
            'speed'       => $speed,
            'course'      => (int) (optional($t)->course ?? 0),
            'status'      => $key,
            'label'       => $label,
            'color'       => $color,
            'last_seen'   => $serverTime ? self::human(optional($t)->server_time) : 'Never',
            'last_ago'    => $serverTime ? $serverTime->diffForHumans() : '-',
            'gps_time'    => $gpsTime ? self::human(optional($t)->time) : '-',
            'ignition'    => $ignition === null ? '-' : ($ignition ? 'ON' : 'OFF'),
            'power'       => $powerCut ? 'Disconnected' : (array_key_exists('charge', $params) ? 'Connected' : '-'),
            'engine'      => $blocked ? 'Blocked' : 'Not blocked',
            'battery'     => $battery !== null ? $battery . (is_numeric($battery) && (float) $battery <= 100 ? '%' : '') : '-',
            'voltage'     => $voltage !== null ? $voltage . (is_numeric($voltage) ? ' V' : '') : '-',
            'gsm'         => $gsm !== null ? (string) $gsm : '-',
            'satellites'  => $sats !== null ? (string) $sats : '-',
            'expiry'      => (empty($device->expiration_date) || substr((string) $device->expiration_date, 0, 4) === '0000') ? 'Unlimited' : self::human($device->expiration_date),
            'problems'    => $problems,
        ];
    }

    /** [device_id => latest power-cut event] in the last EVENT_HOURS, only if no "power restored" event came after it. */
    private static function powerCutEvents(array $ids): array
    {
        if (!$ids) {
            return [];
        }

        $since = now()->subHours(self::EVENT_HOURS)->format('Y-m-d H:i:s');

        try {
            $cuts = DB::table('events')
                ->whereIn('device_id', $ids)
                ->where('created_at', '>=', $since)
                ->where(function ($q) {
                    $q->where('type', 'unplugged')
                        ->orWhere(function ($q) {
                            $q->where('type', 'custom')->where(function ($q) {
                                $q->where('message', 'like', '%power cut%')->orWhere('message', 'like', '%power disconnected%');
                            });
                        });
                })
                ->orderBy('id', 'desc')
                ->get(['id', 'device_id', 'time', 'created_at']);

            $restored = DB::table('events')
                ->whereIn('device_id', $ids)
                ->where('created_at', '>=', $since)
                ->where(function ($q) {
                    $q->where('type', 'plugged_in')
                        ->orWhere(function ($q) {
                            $q->where('type', 'custom')->where(function ($q) {
                                $q->where('message', 'like', '%power connected%')
                                    ->orWhere('message', 'like', '%power restored%')
                                    ->orWhere('message', 'like', '%power reconnected%');
                            });
                        });
                })
                ->groupBy('device_id')
                ->selectRaw('device_id, MAX(id) as last_id')
                ->pluck('last_id', 'device_id');
        } catch (\Throwable $e) {
            \Log::error('[staff] power cut lookup failed: ' . $e->getMessage());
            return [];
        }

        $out = [];
        foreach ($cuts as $cut) {
            if (isset($out[$cut->device_id])) {
                continue;
            }
            if (isset($restored[$cut->device_id]) && (int) $restored[$cut->device_id] > (int) $cut->id) {
                $out[$cut->device_id] = null;
                continue;
            }
            $out[$cut->device_id] = $cut;
        }

        return array_filter($out);
    }

    private static function first(array $params, array $keys)
    {
        foreach ($keys as $k) {
            if (array_key_exists($k, $params) && is_scalar($params[$k]) && $params[$k] !== '') {
                return $params[$k];
            }
        }

        return null;
    }

    private static function isTrue($v): bool
    {
        if (is_bool($v)) return $v;
        if (!is_scalar($v)) return false;

        return in_array(strtolower(trim((string) $v)), ['true', '1', 'on', 'yes'], true);
    }

    private static function time($value): ?Carbon
    {
        if (empty($value) || substr((string) $value, 0, 4) === '0000') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function human($value): string
    {
        if (empty($value) || substr((string) $value, 0, 4) === '0000') {
            return '-';
        }

        try {
            return \Formatter::time()->human($value);
        } catch (\Throwable $e) {
            return (string) $value;
        }
    }
}
