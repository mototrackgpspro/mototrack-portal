<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Transformers\ApiV1\CustomerVehicleTransformer;
use Tobuli\Entities\Device;
use Tobuli\Entities\Event;
use Tobuli\Services\DeviceGeofenceMapService;
use Tobuli\Services\FractalSerializers\WithoutDataArraySerializer;
use FractalTransformer;

class VehiclesController extends Controller
{
    use CachesApiJson;

    /**
     * Vehicle status labels returned in `items[].status`:
     *   Moving      - connected and speed >= device "min moving speed"
     *   Idling      - connected, engine ON, not moving
     *   Engine Off  - connected, engine OFF (or unknown), not moving
     *   Offline     - no data within the online timeout, or blocked
     *   Suspended   - device disabled or its subscription expired (item `active` = false tells them apart; summary
     *                 counts them as `inactive` and `suspended`, like the portal's Inactivated and Expired cards)
     */
    const STATUS_MOVING     = 'Moving';
    const STATUS_IDLING     = 'Idling';
    const STATUS_ENGINE_OFF = 'Engine Off';
    const STATUS_OFFLINE    = 'Offline';
    const STATUS_SUSPENDED  = 'Suspended';

    public function index()
    {
        // MotoTrack: never cached - the status, speed and position of every vehicle are read live on each call
        return $this->buildIndex();
    }

    protected function buildIndex()
    {
        $perPage = (int) request()->input('per_page', 20);
        $perPage = max(1, min($perPage ?: 20, 500));

        $page = max(1, (int) request()->input('page', 1));

        $statusFilter = strtolower(trim(request()->input('status', '')));

        // older app builds used "Engine On" for an idling vehicle
        if ($statusFilter === 'engine on') {
            $statusFilter = strtolower(self::STATUS_IDLING);
        }

        // MotoTrack app (?fast=1, no search, no status filter): read only the requested page from the database, not every
        // device of the account. An Admin / National account has thousands of devices; the app loads them page by page
        // and does not use the summary, so each page costs only its own vehicles.
        $search = trim((string) request()->input('search', ''));
        if (request()->boolean('fast') && $search === '' && $statusFilter === '') {
            return $this->buildFastPage($perPage, $page);
        }

        // Light first pass: only what the summary and the status need (live row + sensors).
        // driver / type / icon are loaded later, for the vehicles of the requested page only.
        $devices = $this->user
            ->apiDevices()
            ->with(['traccar', 'sensors'])
            ->orderBy('devices.name', 'asc')
            ->get();

        $summary = [
            'total'     => $devices->count(),
            'online'    => 0,
            'offline'   => 0,
            'suspended' => 0, // expired (activated devices only, the portal's Expired card)
            'inactive'  => 0, // inactivated by admin (the portal's Inactivated card)
        ];

        // raw status is calculated once per device and used for both the summary and the item label
        $raws = [];

        foreach ($devices as $device) {
            $raw = $device->getLiveStatus(); // same rule as the portal dashboard cards
            $raws[$device->id] = $raw;

            if (!$device->active) {
                $summary['inactive']++;
            } elseif ($device->isExpired()) {
                $summary['suspended']++;
            } elseif (in_array($raw, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK])) {
                $summary['online']++;
            } else {
                $summary['offline']++;
            }
        }

        // optional search by vehicle name or IMEI (partial, case-insensitive);
        // applied after the summary so "summary" still covers all vehicles
        if ($search !== '') {
            $needle = mb_strtolower($search);

            $devices = $devices->filter(function ($device) use ($needle) {
                return mb_strpos(mb_strtolower((string) $device->name), $needle) !== false
                    || mb_strpos(mb_strtolower((string) $device->imei), $needle) !== false;
            })->values();
        }

        // status filter: decided from the status label, before anything is built for the response
        if ($statusFilter !== '') {
            $devices = $devices->filter(function ($device) use ($raws, $statusFilter) {
                return strtolower($this->statusLabel($device, $raws[$device->id])) === $statusFilter;
            })->values();
        }

        $total = $devices->count();

        // only the vehicles of the requested page are turned into API items (the heavy part)
        $pageDevices = $devices->slice(($page - 1) * $perPage, $perPage)->values();

        $labels = [];
        foreach ($pageDevices as $device) {
            $labels[$device->id] = $this->statusLabel($device, $raws[$device->id]);
        }

        $items = FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
            ->collection($pageDevices, CustomerVehicleTransformer::class)
            ->toArray();

        // geofences linked to each device (via alerts or geofences.device_id), for drawing on the map
        $geofences = (new DeviceGeofenceMapService($this->user))
            ->forDevices($pageDevices->pluck('id')->all());

        $paged = array_map(function ($item, $device) use ($labels, $geofences) {
            $item['status'] = $labels[$device->id];
            $item['geofences'] = $geofences[$device->id] ?? [];

            return $item;
        }, $items, $pageDevices->all());

        return response()->json([
            'status'  => 1,
            'summary' => $summary,
            'pagination' => [
                'total'        => $total,
                'per_page'     => $perPage,
                'current_page' => $page,
                'last_page'    => max(1, (int) ceil($total / $perPage)),
            ],
            'items'   => $paged,
        ], 200);
    }

    /**
     * One page of vehicles for the app (?fast=1), read with LIMIT / OFFSET: the same items as the normal list, without
     * reading every device of the account first. `summary` has only the total (the app counts the statuses itself).
     */
    protected function buildFastPage(int $perPage, int $page)
    {
        $total = (clone $this->user->apiDevices())->count('devices.id');
        $lastPage = max(1, (int) ceil($total / $perPage));

        $pageDevices = $this->user
            ->apiDevices()
            ->with(['traccar', 'sensors'])
            ->orderBy('devices.id', 'asc') // after the name order: a stable order, so no vehicle is on two pages
            ->forPage($page, $perPage)
            ->get();

        $labels = [];
        foreach ($pageDevices as $device) {
            $labels[$device->id] = $this->statusLabel($device, $device->getLiveStatus());
        }

        $items = FractalTransformer::setSerializer(WithoutDataArraySerializer::class)
            ->collection($pageDevices, CustomerVehicleTransformer::class)
            ->toArray();

        $geofences = (new DeviceGeofenceMapService($this->user))
            ->forDevices($pageDevices->pluck('id')->all());

        $paged = array_map(function ($item, $device) use ($labels, $geofences) {
            $item['status'] = $labels[$device->id];
            $item['geofences'] = $geofences[$device->id] ?? [];

            return $item;
        }, $items, $pageDevices->all());

        return response()->json([
            'status'  => 1,
            'summary' => ['total' => $total],
            'pagination' => [
                'total'        => $total,
                'per_page'     => $perPage,
                'current_page' => $page,
                'last_page'    => $lastPage,
            ],
            'items'   => $paged,
        ], 200);
    }

    /**
     * GET /api/vehicles/recent-activity?hours=3
     *
     * Every vehicle of the customer that moved in the last N hours (default 3, at most 24), and when it last moved.
     * Same vehicle list as GET /vehicles. A vehicle counts when ANY of these says it moved inside the window:
     *   - a position with speed in the window (read from the positions table, works for every tracker; its clock is
     *     lined up with traccar_devices first, see lastMovingPositionStamp())
     *   - the tracker's own "moved at" time (traccar_devices.moved_at)
     *   - it is moving right now (its last report is in the window)
     *   - an alert in the window that means it moved (move start, overspeed, geofence in / out, ...) or was saved with a
     *     speed (events table, see lastMovingEventStamps())
     *
     * { status: 1, hours: 3, items: [{ id: 5, last_moved_stamp: 1790493116, last_moved_time: '2026-10-12 14:36:35' }] }
     * `last_moved_stamp` is true unix seconds (Traccar's UTC times are read as UTC, see CustomerVehicleTransformer::utcStamp),
     * like `last_position_stamp` in GET /vehicles. Vehicles that did not move are left out. Cached for 10 minutes.
     */
    public function recentActivity()
    {
        $hours = (int) request('hours', 3);
        $hours = max(1, min($hours ?: 3, 24));

        $key = 'vehicles:recent-activity:v6:' . $this->user->id . ':' . $hours;

        // TEMPORARY: ?debug=1 shows what the server sees for each vehicle (no cache). Remove after checking.
        if (request('debug')) {
            return response()->json(['status' => 1, 'debug' => $this->recentActivityDebug($hours)], 200);
        }

        $items = \Illuminate\Support\Facades\Cache::remember($key, 600, function () use ($hours) {
            // Same clock as strtotime() / date() everywhere else in this app (and as the stored position times)
            $sinceStamp = time() - $hours * 3600;
            $since      = date('Y-m-d H:i:s', $sinceStamp);
            $found      = [];

            $devices = $this->user->apiDevices()->with(['traccar', 'sensors'])->get();

            // 4) alerts that mean the vehicle moved, one query for all vehicles
            $eventMoves = $this->lastMovingEventStamps($devices->pluck('id')->all(), $sinceStamp);

            foreach ($devices as $device) {
                if (!$device->active || !$device->traccar) {
                    continue;
                }

                // 1) the newest position in the window with a moving speed
                $lastMoved = $this->lastMovingPositionStamp($device, $sinceStamp);

                // 2) the tracker's own "moved at" time
                $movedAt = (int) CustomerVehicleTransformer::utcStamp($device->traccar->moved_at ?? null);
                $lastMoved = max($lastMoved, $movedAt);

                // 3) moving right now: it moved at its last report
                $speed = (float) $device->getSpeed();
                if ($speed > 0 && $speed >= (float) $device->min_moving_speed) {
                    $lastMoved = max($lastMoved, (int) CustomerVehicleTransformer::utcStamp($device->traccar->time ?? null));
                }

                $lastMoved = max($lastMoved, $eventMoves[(int) $device->id] ?? 0);

                if ($lastMoved >= $sinceStamp) {
                    $found[] = [
                        'id'               => (int) $device->id,
                        'last_moved_stamp' => $lastMoved,
                        'last_moved_time'  => date('Y-m-d H:i:s', $lastMoved),
                    ];
                }
            }

            usort($found, function ($a, $b) {
                return $b['last_moved_stamp'] - $a['last_moved_stamp'];
            });

            return $found;
        });

        return response()->json(['status' => 1, 'hours' => $hours, 'items' => $items], 200);
    }

    /**
     * Unix seconds of the newest position since $sinceStamp whose speed is a moving speed, 0 when there is none.
     *
     * The positions table and traccar_devices can be written in different time zones (positions in UTC, the device
     * row in Bangladesh time), which made a plain "time >= now - 3 hours" miss every position. So the positions'
     * clock is lined up with the device row first: the newest position is the same moment as traccar_devices.time,
     * and the difference between the two (rounded to half an hour) is the offset.
     */
    protected function lastMovingPositionStamp(Device $device, $sinceStamp)
    {
        try {
            $newest = $device->positions()->max('time');
            if (!$newest) {
                return 0;
            }

            $offset = 0;
            // Both written by Traccar in UTC; the offset only corrects a tracker that sends a wrong clock
            $deviceTime = (int) CustomerVehicleTransformer::utcStamp($device->traccar->time ?? null);
            if ($deviceTime) {
                $difference = $deviceTime - (int) CustomerVehicleTransformer::utcStamp((string) $newest);
                $rounded = (int) (round($difference / 1800) * 1800);
                if (abs($rounded) >= 3600) {
                    $offset = $rounded;
                }
            }

            $minSpeed = max(1, (float) $device->min_moving_speed);
            $last = $device->positions()
                ->where('time', '>=', date('Y-m-d H:i:s', $sinceStamp - $offset)) // stored in Bangladesh time
                ->where('speed', '>=', $minSpeed)
                ->max('time');

            return $last ? (int) CustomerVehicleTransformer::utcStamp((string) $last) + $offset : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** Alert types that only happen when a vehicle is moving. */
    const MOVING_EVENT_TYPES = [
        Event::TYPE_MOVE_START,
        Event::TYPE_MOVE_DURATION,
        Event::TYPE_OVERSPEED,
        Event::TYPE_ZONE_IN,
        Event::TYPE_ZONE_OUT,
        Event::TYPE_DISTANCE,
    ];

    /**
     * Newest "it moved" alert per vehicle since $sinceStamp, as [device id => unix seconds].
     * An alert counts when its type means moving (MOVING_EVENT_TYPES) or it was saved with a speed above 0.
     * Uses events.created_at, which Laravel writes with the same clock as time() / date(), so no time zone mix-up.
     */
    protected function lastMovingEventStamps(array $deviceIds, $sinceStamp)
    {
        if (empty($deviceIds)) {
            return [];
        }

        try {
            $rows = Event::query()
                ->selectRaw('device_id, MAX(created_at) AS last_at')
                ->where('user_id', $this->user->id)
                ->whereIn('device_id', $deviceIds)
                ->where('created_at', '>=', date('Y-m-d H:i:s', $sinceStamp))
                ->where(function ($query) {
                    $query->whereIn('type', self::MOVING_EVENT_TYPES)
                        ->orWhere('speed', '>', 0);
                })
                ->groupBy('device_id')
                ->get();
        } catch (\Throwable $e) {
            return [];
        }

        $stamps = [];
        foreach ($rows as $row) {
            $stamps[(int) $row->device_id] = $this->validStamp($row->last_at);
        }

        return $stamps;
    }

    /** TEMPORARY: raw values behind recentActivity(), one row per vehicle. */
    protected function recentActivityDebug($hours)
    {
        $rows = [];
        $sinceStamp = time() - $hours * 3600;

        foreach ($this->user->apiDevices()->with('traccar')->get() as $device) {
            $row = [
                'id'                => (int) $device->id,
                'name'              => $device->name,
                'php_now'           => date('Y-m-d H:i:s'),
                'php_timezone'      => date_default_timezone_get(),
                'traccar_time'      => $device->traccar->time ?? null,
                'traccar_server_time' => $device->traccar->server_time ?? null,
                'traccar_moved_at'  => $device->traccar->moved_at ?? null,
                'traccar_stoped_at' => $device->traccar->stoped_at ?? null,
                'traccar_speed'     => $device->traccar->speed ?? null,
                'min_moving_speed'  => $device->min_moving_speed,
                'get_speed'         => $device->getSpeed(),
            ];

            try {
                $row['positions_newest_time'] = $device->positions()->max('time');
                $row['positions_newest_server_time'] = $device->positions()->max('server_time');
                $latest = $device->positions()->orderBy('time', 'desc')->limit(8)->get(['time', 'server_time', 'speed', 'valid']);
                $row['positions_latest'] = $latest->toArray();
                $row['computed_last_moved'] = $this->lastMovingPositionStamp($device, $sinceStamp);
            } catch (\Throwable $e) {
                $row['positions_error'] = $e->getMessage();
            }

            try {
                $row['events_latest'] = Event::query()
                    ->where('user_id', $this->user->id)
                    ->where('device_id', $device->id)
                    ->orderBy('id', 'desc')
                    ->limit(5)
                    ->get(['type', 'speed', 'time', 'created_at'])
                    ->toArray();
            } catch (\Throwable $e) {
                $row['events_error'] = $e->getMessage();
            }
            $row['computed_event_move'] = $this->lastMovingEventStamps([(int) $device->id], $sinceStamp)[(int) $device->id] ?? 0;

            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Unix seconds of a date-time this Laravel app wrote (events.created_at): in the app's own time zone (Asia/Dhaka).
     * 0 for an empty or broken one (0000-00-00 ...). Times written by Traccar use CustomerVehicleTransformer::utcStamp().
     */
    protected function validStamp($value)
    {
        if (empty($value) || substr((string) $value, 0, 4) === '0000') {
            return 0;
        }

        return (int) (strtotime((string) $value) ?: 0);
    }

    protected function statusLabel(Device $device, $raw)
    {
        // disabled, or the subscription expired: the app's "Expired" tile and filter (same as summary.suspended)
        if (!$device->active || $device->isExpired())
            return self::STATUS_SUSPENDED;

        // offline or blocked (same as summary.offline)
        if (!in_array($raw, [Device::STATUS_ONLINE, Device::STATUS_ENGINE, Device::STATUS_ACK]))
            return self::STATUS_OFFLINE;

        $speed = (float) $device->getSpeed();

        if ($speed >= (float) $device->min_moving_speed && $speed > 0)
            return self::STATUS_MOVING;

        return $this->isEngineOn($device) ? self::STATUS_IDLING : self::STATUS_ENGINE_OFF;
    }

    protected function isEngineOn(Device $device)
    {
        $engine = $device->getEngineStatus();

        if (!is_null($engine))
            return (bool) $engine;

        // no engine detection configured: fall back to the last engine timestamps
        if ($device->traccar) {
            $engineOn  = !empty($device->traccar->engine_on_at) ? strtotime($device->traccar->engine_on_at) : 0;
            $engineOff = !empty($device->traccar->engine_off_at) ? strtotime($device->traccar->engine_off_at) : 0;

            return $engineOn && $engineOn > $engineOff;
        }

        return false;
    }
}
