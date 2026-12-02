<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Tobuli\Entities\Device;
use Tobuli\Entities\Event;
use Tobuli\Entities\Slider;

class DashboardController extends Controller
{
    private $dashboardRedisUnavailable = false;

    /** live (uncached) geocoder lookups still allowed while building one dashboard snapshot */
    private $dashboardGeoBudget = 25;

    /** coordinates with no cached address yet: looked up after the page has been sent (see queueAddressLookups) */
    private $dashboardGeoPending = [];

    public function index()
    {
        if (!$this->user->perm('reports', 'view')) {
            return redirect()->route('objects.index');
        }

        // Load the devices ONCE for the whole page (was 3 separate queries). "sensors" is eager-loaded because
        // getStatus() reads it for every device - without it that was one extra query per device (~2000 queries).
        $devices = $this->user->accessibleDevices()->with(['traccar', 'sensors'])->get();

        $data = $this->dashboardSnapshot($devices);

        // MotoTrack: vehicle status is never cached - counts and the offline list are read live on every load
        $data = array_merge($data, $this->buildStatusData($devices));

        // Devices by Region: also live (it has online / offline counts). Cheap: one query + a loop over the devices.
        $canSeeRegions = $this->user->isAdmin() || $this->user->perm('dashboard_region', 'view');
        $data['regionStats'] = $canSeeRegions ? $this->regionStats($devices) : [];

        // addresses not known yet are looked up after the page is sent, so the page never waits for the geocoder
        $this->queueAddressLookups();

        // user dashboard shows the app sliders in place of the "Vehicle Overview" banner (not cached: edits show at once)
        $data['sliders'] = ($this->user->isAdmin() || $this->user->isManager()) ? collect() : $this->dashboardSliders();

        return view('admin::Reports.dashboard', $data);
    }

    /** snapshot older than this is rebuilt in the background (seconds) */
    const SNAPSHOT_REFRESH = 120;

    /** a snapshot is kept this long, so a visitor practically never waits for a rebuild (seconds) */
    const SNAPSHOT_KEEP = 7 * 24 * 60 * 60;

    /**
     * The slow part of the dashboard (power-cut map, distance chart) - "stale while revalidate":
     * the saved snapshot is shown at once, and when it is older than SNAPSHOT_REFRESH it is rebuilt AFTER the page
     * has been sent, so the next load has fresh data. Only the very first load of a user (no snapshot yet) waits.
     * A non-admin whose device list changed gets a fresh build right away (never shows devices he can't see).
     */
    private function dashboardSnapshot($devices)
    {
        $deviceIds = $devices->pluck('id')->all();
        sort($deviceIds);
        $devHash = sha1(json_encode($deviceIds));

        $key = 'dashboard:snap:v3:' . $this->user->id . ':' . sha1(json_encode([
            $this->user->isAdmin(), $this->user->isManager(),
            $this->user->perm('dashboard_region', 'view'), \Language::iso(),
            settings('main_settings.default_object_online_timeout'),
            settings('main_settings.geocoders.primary'),
        ]));

        $cache = null;
        $snap  = null;
        try {
            $cache = \Illuminate\Support\Facades\Cache::store('redis');
            $snap  = $cache->get($key);
        } catch (\Exception $e) {
            $cache = null;
        }

        $usable = is_array($snap) && isset($snap['data'], $snap['at'], $snap['dev'])
            && ($snap['dev'] === $devHash || $this->user->isAdmin());

        if (!$usable) {
            $data = $this->buildDashboardData($devices);
            $this->saveSnapshot($cache, $key, $data, $devHash);
            return $data;
        }

        $stale = time() - (int) $snap['at'] > self::SNAPSHOT_REFRESH
            || $snap['dev'] !== $devHash
            || date('Y-m-d', (int) $snap['at']) !== date('Y-m-d');   // new day: new month chart / 24 h window

        if ($stale && $cache) {
            try {
                // one rebuild at a time per user
                if ($cache->add($key . ':rebuilding', 1, 120)) {
                    app()->terminating(function () use ($cache, $key, $devices, $devHash) {
                        try {
                            $this->saveSnapshot($cache, $key, $this->buildDashboardData($devices), $devHash);
                        } catch (\Throwable $e) {
                            \Log::error('Dashboard snapshot rebuild failed: ' . $e->getMessage());
                        } finally {
                            try { $cache->forget($key . ':rebuilding'); } catch (\Exception $e) {}
                        }
                    });
                }
            } catch (\Exception $e) {}
        }

        return $snap['data'];
    }

    private function saveSnapshot($cache, $key, $data, $devHash)
    {
        if (!$cache || $data === null) return;
        try {
            $cache->put($key, ['data' => $data, 'at' => time(), 'dev' => $devHash], Carbon::now()->addSeconds(self::SNAPSHOT_KEEP));
        } catch (\Exception $e) {}
    }

    private function dashboardSliders()
    {
        try {
            return Slider::where('active', 1)
                ->whereNotNull('image')
                ->where('image', '!=', '')
                ->orderBy('order')
                ->orderBy('id')
                ->get();
        } catch (\Throwable $e) {
            // no sliders table yet: keep the normal banner
            return collect();
        }
    }

    private function buildDashboardData($devices)
    {
        // vehicle status (online / offline / expired counts and the offline list) is not part of this cached
        // snapshot: index() reads it live on every load, see buildStatusData()

        $recentPositions = [];
        $lastLocations = [];

        // only the 15 most recent are shown, so look up addresses for those only (not for every device)
        $recentCandidates = [];
        foreach ($devices->where('active', true) as $device) {
            if (!$device->traccar) continue;
            $st = $device->traccar->server_time;
            if (!$st || substr($st, 0, 4) === '0000') continue;
            $recentCandidates[] = ['device' => $device, 'ts' => strtotime($st)];
        }
        // the Last Locations / Recent Activity tables were removed from the dashboard (page speed): nothing to build
        $recentCandidates = [];

        foreach ($recentCandidates as $__cand) {
            $device = $__cand['device'];
            if (!$device->traccar) continue;

            $serverTime = $device->traccar->server_time;
            if (!$serverTime || substr($serverTime, 0, 4) === '0000') continue;

            $lat = $device->traccar->lastValidLatitude ?? null;
            $lng = $device->traccar->lastValidLongitude ?? null;
            $nearby = '-';
            if ($lat && $lng && ($lat != 0 || $lng != 0)) {
                try {
                    $geo = $this->dashboardAddress($lat, $lng);
                    if ($geo) {
                        $arr = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                        $nearby = isset($arr['address']) && $arr['address'] ? $arr['address'] : '-';
                    }
                } catch (\Exception $e) {}
            }

            $status = $device->getStatus();
            $timeoutMinutes = (int) settings('main_settings.default_object_online_timeout');
            if ($timeoutMinutes < 1) $timeoutMinutes = 5;

            if ($status !== 'online' && $serverTime && substr($serverTime, 0, 4) !== '0000') {
                try {
                    $srvCarbon = Carbon::parse($serverTime);
                    if ($srvCarbon->diffInMinutes(Carbon::now()) <= $timeoutMinutes) {
                        $status = 'online';
                    }
                } catch (\Exception $e) {}
            }

            $lastLocations[] = [
                'device'     => $device->name,
                'plate'      => $device->plate_number ?: '-',
                'status'     => $status,
                'last_time'  => $serverTime,
                'nearby'     => $nearby,
                'speed'      => $device->traccar->speed ?? 0,
            ];

            $recentPositions[] = [
                'device'    => $device->name,
                'plate'     => $device->plate_number ?: '-',
                'last_time' => $serverTime,
                'lat'       => $lat,
                'lng'       => $lng,
                'speed'     => $device->traccar->speed ?? 0,
            ];
        }

        usort($lastLocations, function ($a, $b) {
            return strtotime($b['last_time']) - strtotime($a['last_time']);
        });

        usort($recentPositions, function ($a, $b) {
            return strtotime($b['last_time']) - strtotime($a['last_time']);
        });

        $lastLocations = array_slice($lastLocations, 0, 15);
        $recentPositions = array_slice($recentPositions, 0, 15);

        $dailyData = [];
        $monthStart = Carbon::now()->startOfMonth()->startOfDay();
        $monthEnd   = Carbon::now()->endOfDay();

        foreach ($devices->where('active', true)->take(10) as $device) {
            if (!$device->traccar) continue;

            $positions = $device->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $monthStart)
                ->where('time', '<=', $monthEnd)
                ->selectRaw('DATE(time) AS d, SUM(distance) AS km')
                ->groupBy('d')
                ->orderBy('d')
                ->get();

            foreach ($positions as $pos) {
                $dailyData[$pos->d][] = [
                    'device' => $device->name,
                    'km'     => round((float) $pos->km, 2),
                ];
            }
        }

        $chartLabels = [];
        $chartData   = [];
        $daysInMonth = Carbon::now()->daysInMonth;
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $dateStr = Carbon::now()->startOfMonth()->copy()->day($day)->format('Y-m-d');
            $chartLabels[] = Carbon::now()->startOfMonth()->copy()->day($day)->format('d');
            $totalKm = 0;
            if (isset($dailyData[$dateStr])) {
                foreach ($dailyData[$dateStr] as $entry) {
                    $totalKm += $entry['km'];
                }
            }
            $chartData[] = round($totalKm, 2);
        }

        // Admin / manager dashboard: power cut map + stats card instead of the distance chart
        $isAdminDashboard = $this->user->isAdmin() || $this->user->isManager();
        $powerCuts = $isAdminDashboard ? $this->powerCuts($devices) : [];
        $powerCutCount = count($powerCuts);
        // MotoTrack: the card counts only vehicles whose power is STILL cut (restored ones stay on the map)
        $powerCutActive = count(array_filter($powerCuts, function ($p) { return empty($p['restored']); }));

        return compact(
            'lastLocations', 'recentPositions',
            'chartLabels', 'chartData',
            'isAdminDashboard', 'powerCuts', 'powerCutCount', 'powerCutActive'
        );
    }

    /**
     * MotoTrack: live vehicle status for the dashboard cards (never cached): total / active / inactive / expired /
     * expiring soon / online / offline counts and the list shown when the Offline card is clicked.
     */
    private function buildStatusData($devices)
    {
        // phones / emails of the customers are needed only for offline vehicles: one query for all of them
        $statuses = [];
        $offlineIds = [];
        foreach ($devices as $device) {
            // MotoTrack: an expired vehicle counts only as Expired, never Online / Offline (same as the app's summary)
            if ($device->active && !$device->isExpired()) {
                $statuses[$device->id] = $this->liveStatus($device);
                if ($statuses[$device->id] === Device::STATUS_OFFLINE || $statuses[$device->id] === Device::STATUS_BLOCKED) {
                    $offlineIds[] = $device->id;
                }
            }
        }
        $usersByDevice = [];
        if ($offlineIds) {
            try {
                foreach (array_chunk($offlineIds, 1000) as $chunk) {
                    \DB::table('user_device_pivot')
                        ->join('users', 'users.id', '=', 'user_device_pivot.user_id')
                        ->whereIn('user_device_pivot.device_id', $chunk)
                        ->get(['user_device_pivot.device_id', 'users.phone_number', 'users.email'])
                        ->each(function ($row) use (&$usersByDevice) {
                            $usersByDevice[$row->device_id][] = $row;
                        });
                }
            } catch (\Exception $e) {}
        }

        $total = $devices->count();
        $activated = $devices->where('active', true)->count();
        $inactivated = $devices->where('active', false)->count();

        $expired = 0;
        $expiringSoon = 0;
        $online = 0;
        $offline = 0;
        $offlineDevices = [];

        foreach ($devices as $device) {
            if ($device->active) {
                if ($device->isExpired()) {
                    $expired++;
                } elseif ($device->expiration_date && $device->expiration_date !== '0000-00-00' && $device->expiration_date !== '0000-00-00 00:00:00') {
                    $expiresAt = $device->expiresAt(); // 12 PM (BD) on the expiry date
                    if ($expiresAt->isFuture() && $expiresAt->diffInDays(Carbon::now()) <= 7) {
                        $expiringSoon++;
                    }
                }

                $status = $statuses[$device->id] ?? null; // null = expired
                if ($status === Device::STATUS_ONLINE || $status === Device::STATUS_ENGINE || $status === Device::STATUS_ACK) {
                    $online++;
                } elseif ($status === Device::STATUS_OFFLINE || $status === Device::STATUS_BLOCKED) {
                    $offline++;

                    // list shown when the Offline card is clicked
                    $lastSeen = $device->traccar ? $device->traccar->server_time : null;
                    if (!$lastSeen || substr($lastSeen, 0, 4) === '0000') $lastSeen = null;
                    $ago = '-';
                    if ($lastSeen) {
                        try { $ago = Carbon::parse($lastSeen)->diffForHumans(); } catch (\Exception $e) {}
                    }

                    // last known position = where the device went offline
                    $offLat = $device->traccar->lastValidLatitude ?? null;
                    $offLng = $device->traccar->lastValidLongitude ?? null;
                    $offAddress = '';
                    if ($offLat && $offLng && ($offLat != 0 || $offLng != 0)) {
                        try {
                            $geo = $this->cachedAddress($offLat, $offLng);
                            if ($geo) {
                                $arr = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                                $offAddress = !empty($arr['address']) ? $arr['address'] : '';
                            }
                        } catch (\Exception $e) {}
                    } else {
                        $offLat = $offLng = null;
                    }

                    // customer phone numbers / emails, used by the modal search
                    $offPhones = [];
                    try {
                        foreach (($usersByDevice[$device->id] ?? []) as $u) {
                            if (!empty($u->phone_number)) $offPhones[] = $u->phone_number;
                            if (!empty($u->email)) $offPhones[] = $u->email;
                        }
                    } catch (\Exception $e) {}

                    $offlineDevices[] = [
                        'customer'  => implode(' ', array_unique($offPhones)),
                        'lat'       => $offLat ? (float) $offLat : null,
                        'lng'       => $offLng ? (float) $offLng : null,
                        'address'   => $offAddress,
                        'device'    => $device->name,
                        'plate'     => $device->plate_number ?: '-',
                        'imei'      => $device->imei,
                        'last_seen' => $lastSeen ?: 'Never',
                        'ago'       => $ago,
                        'ts'        => $lastSeen ? strtotime($lastSeen) : 0,
                    ];
                }
            }
        }

        // longest offline first
        usort($offlineDevices, function ($a, $b) { return $a['ts'] - $b['ts']; });

        return compact(
            'total', 'activated', 'inactivated', 'expired', 'expiringSoon',
            'online', 'offline', 'offlineDevices'
        );
    }

    private function dashboardRemember($key, $seconds, callable $callback)
    {
        $cache = null;
        if (!$this->dashboardRedisUnavailable) {
            try {
                $cache = \Illuminate\Support\Facades\Cache::store('redis');
                $value = $cache->get($key);
                if ($value !== null) return $value;
            } catch (\Exception $e) {
                $this->dashboardRedisUnavailable = true;
                $cache = null;
            }
        }

        // Keep computation outside the Redis catch: never rerun it on a write failure.
        $value = $callback();
        if ($cache && !$this->dashboardRedisUnavailable && $value !== null) {
            try {
                $cache->put($key, $value, Carbon::now()->addSeconds($seconds));
            } catch (\Exception $e) {
                $this->dashboardRedisUnavailable = true;
            }
        }
        return $value;
    }

    private function dashboardAddressKey($lat, $lng)
    {
        return 'dashboard:address:v1:' . sha1(json_encode([
            \Language::iso(), settings('main_settings.geocoders.primary'),
            round($lat, 6), round($lng, 6),
        ]));
    }

    /**
     * Address from the cache only - never calls the geocoder while the page is being built.
     * Unknown coordinates are queued and looked up after the response is sent (next load shows them;
     * until then the page shows the coordinates, as before).
     */
    private function cachedAddress($lat, $lng)
    {
        $key = $this->dashboardAddressKey($lat, $lng);
        if ($this->dashboardRedisUnavailable) return null;
        try {
            $known = \Illuminate\Support\Facades\Cache::store('redis')->get($key);
        } catch (\Exception $e) {
            $this->dashboardRedisUnavailable = true;
            return null;
        }
        if ($known !== null) {
            // '' = looked up before, the geocoder had no address: don't ask again
            return $known === '' ? null : (object) ['address' => $known];
        }
        $this->dashboardGeoPending[$key] = [$lat, $lng];
        return null;
    }

    /** After the page is sent: geocode up to $dashboardGeoBudget queued coordinates and cache the result. */
    private function queueAddressLookups()
    {
        if (!$this->dashboardGeoPending || $this->dashboardRedisUnavailable) return;

        $pending = array_slice($this->dashboardGeoPending, 0, $this->dashboardGeoBudget, true);
        $this->dashboardGeoPending = [];

        app()->terminating(function () use ($pending) {
            foreach ($pending as $key => $coords) {
                try {
                    $address = null;
                    try {
                        $geo = \CustomFacades\GeoLocation::byCoordinates($coords[0], $coords[1]);
                        if ($geo) {
                            $data = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                            $address = !empty($data['address']) ? $data['address'] : null;
                        }
                    } catch (\Exception $e) {}

                    // found: keep 30 days. Not found / geocoder error: remember for 1 day so it isn't retried on every load
                    \Illuminate\Support\Facades\Cache::store('redis')->put(
                        $key, $address === null ? '' : $address,
                        Carbon::now()->addSeconds($address === null ? 24 * 60 * 60 : 30 * 24 * 60 * 60)
                    );
                } catch (\Exception $e) {
                    return; // redis down: stop
                }
            }
        });
    }

    private function dashboardAddress($lat, $lng, $budgeted = false)
    {
        $key = $this->dashboardAddressKey($lat, $lng);
        if ($budgeted) {
            // already known? use it. Otherwise only do a live lookup while the per-snapshot budget lasts,
            // the rest fill in on the next loads (keeps the page fast)
            try {
                $known = \Illuminate\Support\Facades\Cache::store('redis')->get($key);
                if ($known !== null) return (object) ['address' => $known];
            } catch (\Exception $e) {}
            if ($this->dashboardGeoBudget <= 0) return null;
            $this->dashboardGeoBudget--;
        }
        $address = $this->dashboardRemember($key, 30 * 24 * 60 * 60, function () use ($lat, $lng) {
            $geo = \CustomFacades\GeoLocation::byCoordinates($lat, $lng);
            if (!$geo) return null;
            $data = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
            return !empty($data['address']) ? $data['address'] : null;
        });
        return $address === null ? null : (object) ['address' => $address];
    }

    /**
     * Vehicles whose power was cut in the last POWER_CUT_HOURS hours (latest event per vehicle),
     * with the location where it happened.
     *
     * Power cuts are stored as events: the built-in "unplugged" event, or the custom events
     * "Power Cut Alarm", "External Power Disconnected", "Vehicle Power Disconnected".
     */
    const POWER_CUT_HOURS = 24;

    /**
     * Device counts per region (admin dashboard).
     * A device's region is the region of its first non-admin user that has one; otherwise "No region".
     * Activated / inactive / expired / offline use the same rules as the stats cards.
     */
    private function regionStats($devices)
    {
        try {
            $deviceIds = $devices->pluck('id')->all();
            $regionOf  = [];   // device id => region title

            foreach (array_chunk($deviceIds, 1000) as $chunk) {
                $rows = \DB::table('user_device_pivot')
                    ->join('users', 'users.id', '=', 'user_device_pivot.user_id')
                    ->join('regions', 'regions.id', '=', 'users.region_id')
                    ->whereIn('user_device_pivot.device_id', $chunk)
                    ->where('users.group_id', '!=', 1)
                    ->orderBy('users.id')
                    ->get(['user_device_pivot.device_id', 'regions.title']);

                foreach ($rows as $row) {
                    if (!isset($regionOf[$row->device_id])) {
                        $regionOf[$row->device_id] = $row->title;
                    }
                }
            }

            $noRegion = 'No region';
            $stats = [];

            foreach ($devices as $device) {
                $region = $regionOf[$device->id] ?? $noRegion;

                if (!isset($stats[$region])) {
                    $stats[$region] = ['region' => $region, 'total' => 0, 'activated' => 0, 'inactive' => 0, 'expired' => 0, 'offline' => 0, 'online' => 0];
                }

                $stats[$region]['total']++;

                if (!$device->active) {
                    $stats[$region]['inactive']++;
                    continue;
                }

                $stats[$region]['activated']++;

                if ($device->isExpired()) {
                    $stats[$region]['expired']++;
                    continue; // expired: not online / offline, like the stats cards and the app
                }

                $status = $device->getStatus();
                if ($status === Device::STATUS_OFFLINE || $status === Device::STATUS_BLOCKED) {
                    $stats[$region]['offline']++;
                } elseif ($status === Device::STATUS_ONLINE || $status === Device::STATUS_ENGINE || $status === Device::STATUS_ACK) {
                    $stats[$region]['online']++;
                }
            }

            // biggest regions first, "No region" last
            uasort($stats, function ($a, $b) use ($noRegion) {
                if ($a['region'] === $noRegion) return 1;
                if ($b['region'] === $noRegion) return -1;
                return $b['total'] <=> $a['total'] ?: strcmp($a['region'], $b['region']);
            });

            return array_values($stats);
        } catch (\Exception $e) {
            \Log::error('Dashboard region stats failed: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Current device status, treating a device that reported to the server within the
     * online timeout as online (same rule as the "Last locations" table).
     */
    private function liveStatus($device)
    {
        $status = $device->getStatus();

        if ($status === Device::STATUS_OFFLINE && $device->traccar) {
            $serverTime = $device->traccar->server_time;

            if ($serverTime && substr($serverTime, 0, 4) !== '0000') {
                $timeoutMinutes = (int) settings('main_settings.default_object_online_timeout');
                if ($timeoutMinutes < 1) $timeoutMinutes = 5;

                try {
                    if (Carbon::parse($serverTime)->diffInMinutes(Carbon::now()) <= $timeoutMinutes) {
                        $status = Device::STATUS_ONLINE;
                    }
                } catch (\Exception $e) {}
            }
        }

        return $status;
    }

    private function powerCuts($devices)
    {
        try {
            $devicesById = $devices->keyBy('id');

            $query = Event::query()
                ->where('events.created_at', '>=', Carbon::now()->subHours(self::POWER_CUT_HOURS))
                ->where(function ($q) {
                    $q->where('events.type', Event::TYPE_UNPLUGGED)
                        ->orWhere(function ($q) {
                            $q->where('events.type', Event::TYPE_CUSTOM)
                                ->where(function ($q) {
                                    $q->where('events.message', 'like', '%power cut%')
                                        ->orWhere('events.message', 'like', '%power disconnected%');
                                });
                        });
                })
                ->orderBy('events.id', 'desc');

            // managers only see their own devices; admins see all
            if (!$this->user->isAdmin()) {
                $query->whereIn('events.device_id', $devicesById->keys()->all());
            }

            // Latest "power restored" event per vehicle. A cut counts as restored only by a LATER
            // restore event - not by the vehicle being online, because trackers keep reporting on
            // their backup battery after the main power is cut.
            $restoredAfter = $this->powerRestoreEvents($devicesById);

            $rows = [];

            foreach ($query->limit(2000)->get(['id', 'device_id', 'message', 'latitude', 'longitude', 'speed', 'address', 'time', 'created_at']) as $event) {
                if (array_key_exists($event->device_id, $rows)) {
                    continue; // keep only the latest power cut per vehicle
                }

                $device = $devicesById->get($event->device_id);

                if (!$device || !$event->latitude || !$event->longitude) {
                    continue;
                }

                // power came back after this cut -> show when it was restored
                $restore = $restoredAfter[$event->device_id] ?? null;
                $restored = $restore && $restore['id'] > $event->id;

                $cutAt = (string) ($event->time ?: $event->created_at);

                // No "power restored" event (no restore alert set up / tracker doesn't send one):
                // fall back to the tracker's live power data reported after the cut.
                if (!$restored) {
                    $liveRestoredAt = $this->livePowerRestoredAt($device, $cutAt);
                    if ($liveRestoredAt) {
                        $restored = true;
                        $restore  = ['id' => 0, 'time' => $liveRestoredAt];
                    }
                }

                // address: stored on the event, otherwise look it up from the coordinates
                $address = (string) ($event->address ?: '');
                if ($address === '') {
                    try {
                        $geo = $this->cachedAddress($event->latitude, $event->longitude);
                        if ($geo) {
                            $arr = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                            $address = !empty($arr['address']) ? $arr['address'] : '';
                        }
                    } catch (\Exception $e) {}
                }

                $duration = '';
                try {
                    $end = $restored ? Carbon::parse($restore['time']) : Carbon::now();
                    $duration = Carbon::parse($cutAt)->diffForHumans($end, true);
                } catch (\Exception $e) {}

                $rows[$event->device_id] = [
                    'device_id' => $device->id,
                    'device'    => $device->name,
                    'plate'     => $device->plate_number ?: '-',
                    'imei'      => $device->imei,
                    'lat'       => (float) $event->latitude,
                    'lng'       => (float) $event->longitude,
                    'message'   => strip_tags((string) $event->message),
                    'speed'     => round((float) $event->speed, 1),
                    'address'     => $address,
                    'time'        => $cutAt,
                    'restored'    => $restored,
                    'restored_at' => $restored ? $restore['time'] : null,
                    'duration'    => $duration,
                ];
            }

            return array_values(array_filter($rows));
        } catch (\Exception $e) {
            \Log::error('Dashboard power cuts failed: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * Read external power state from a tracker parameter array.
     * true = main power connected, false = cut, null = tracker doesn't report it.
     */
    private function powerStateFromParams(array $p): ?bool
    {
        $p = array_change_key_case($p, CASE_LOWER);

        if (isset($p['alarm'])) {
            $alarm = strtolower((string) $p['alarm']);
            if (str_contains($alarm, 'powerrestored')) return true;
            if (str_contains($alarm, 'powercut') || str_contains($alarm, 'powerdisconnected')) return false;
        }

        if (array_key_exists('charge', $p)) {
            $v = strtolower(trim((string) $p['charge']));
            if (in_array($v, ['true', '1'], true)) return true;
            if (in_array($v, ['false', '0'], true)) return false;
        }

        if (isset($p['power']) && is_numeric($p['power'])) {
            // external (vehicle) voltage
            return (float) $p['power'] >= 6;
        }

        return null;
    }

    /**
     * Time the main power came back after $cutAt according to the tracker's own data,
     * or null if it is still cut / unknown.
     */
    private function livePowerRestoredAt($device, string $cutAt): ?string
    {
        try {
            $traccar = $device->traccar;
            if (!$traccar) {
                return null;
            }

            $lastTime = (string) ($traccar->time ?: $traccar->server_time);
            if ($lastTime === '' || substr($lastTime, 0, 4) === '0000') {
                return null;
            }

            $cut = Carbon::parse($cutAt);
            if (!Carbon::parse($lastTime)->gt($cut)) {
                return null; // nothing reported since the cut
            }

            $state = $this->powerStateFromParams($device->getParameters());

            if ($state === false) {
                return null; // tracker says the main power is still cut
            }

            // MotoTrack: trackers that don't report "power connected" - the cut is over when the
            // latest data (sent after the cut) no longer shows a power cut. Same rule as the
            // power-cut colour in the device list.
            if ($state === null && $device->isPowerCut()) {
                return null;
            }

            // find the first report after the cut that shows power on (exact restore time)
            try {
                $positions = $device->positions()
                    ->where('time', '>', $cut->format('Y-m-d H:i:s'))
                    ->orderBy('time', 'asc')
                    ->limit(500)
                    ->get(['time', 'other']);

                foreach ($positions as $pos) {
                    $params = $pos->other ? (array) parseXMLToArray($pos->other) : [];
                    if ($this->powerStateFromParams($params) === true) {
                        return (string) $pos->time;
                    }
                }
            } catch (\Exception $e) {}

            return $lastTime;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * [device_id => ['id' => .., 'time' => ..]] of the latest "power restored / connected" event in the same time window.
     * Matches the built-in "plugged" event (if this GPSWox version has it) and custom events such as
     * "Power Connected", "External Power Connected", "Power Restored", "Power Reconnected".
     */
    private function powerRestoreEvents($devicesById): array
    {
        $query = Event::query()
            ->where('events.created_at', '>=', Carbon::now()->subHours(self::POWER_CUT_HOURS))
            ->where(function ($q) {
                if (defined(Event::class . '::TYPE_PLUGGED_IN')) {
                    $q->where('events.type', constant(Event::class . '::TYPE_PLUGGED_IN'));
                }
                $q->orWhere(function ($q) {
                    $q->where('events.type', Event::TYPE_CUSTOM)
                        ->where(function ($q) {
                            $q->where('events.message', 'like', '%power connected%')
                                ->orWhere('events.message', 'like', '%power restored%')
                                ->orWhere('events.message', 'like', '%power reconnected%')
                                ->orWhere('events.message', 'like', '%power on%');
                        });
                });
            });

        if (!$this->user->isAdmin()) {
            $query->whereIn('events.device_id', $devicesById->keys()->all());
        }

        try {
            $ids = $query->toBase()
                ->groupBy('events.device_id')
                ->selectRaw('events.device_id, MAX(events.id) as last_id')
                ->pluck('last_id', 'device_id')
                ->all();

            if (!$ids) {
                return [];
            }

            $events = Event::whereIn('id', array_values($ids))->get(['id', 'device_id', 'time', 'created_at']);

            $result = [];
            foreach ($events as $e) {
                $result[$e->device_id] = [
                    'id'   => (int) $e->id,
                    'time' => (string) ($e->time ?: $e->created_at),
                ];
            }

            return $result;
        } catch (\Exception $e) {
            \Log::error('Dashboard power restore lookup failed: ' . $e->getMessage());

            return []; // still show the cuts
        }
    }
}
