<?php namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Event;

/**
 * Alert Report: every alert (event) raised for the user's vehicles in a period,
 * with vehicle, alert type, time, speed and location.
 */
class AlertReportController extends Controller
{
    const PER_PAGE = 50;
    const MAX_DAYS = 31;

    public function index()
    {
        $search   = trim((string) request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);          // 0 = all vehicles
        $type     = (string) request('alert_type', '');     // '' = all types

        // When the server runs in local time (e.g. Asia/Dhaka) stored times are already local,
        // so the user offset must not be added again (same rule as the Trip Report).
        $local = date_default_timezone_get() !== 'UTC';

        $today  = $local ? date('Y-m-d') : \Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d');
        $defDay = Carbon::parse($today)->startOfDay();

        $fromDay  = $this->dateParts('from', $defDay);
        $toDay    = $this->dateParts('to', $defDay);
        $fromTime = $this->timeParam('from_time', '00:00');
        $toTime   = $this->timeParam('to_time', '23:59');

        if ($fromDay->gt($toDay)) {
            list($fromDay, $toDay) = [$toDay, $fromDay];
        }
        if ($fromDay->diffInDays($toDay) >= self::MAX_DAYS) {
            $fromDay = $toDay->copy()->subDays(self::MAX_DAYS - 1);
        }

        $dbFrom = $fromDay->format('Y-m-d') . ' ' . $fromTime . ':00';
        $dbTo   = $toDay->format('Y-m-d') . ' ' . $toTime . ':59';
        if (!$local) {
            $dbFrom = \Formatter::time()->reverse($dbFrom);
            $dbTo   = \Formatter::time()->reverse($dbTo);
        }

        $allDevices = $this->user->accessibleDevices()->get(['id', 'name', 'plate_number', 'imei'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();
        $devicesById = $allDevices->keyBy('id');

        $selectedDevice = $deviceId ? $devicesById->get($deviceId) : null;
        if ($deviceId && !$selectedDevice) $deviceId = 0;

        $typeOptions = $this->typeOptions();
        if ($type !== '' && !isset($typeOptions[$type])) $type = '';

        $rows = [];
        $summary = ['total' => 0, 'vehicles' => 0, 'types' => 0, 'top' => '-', 'top_count' => 0, 'by_type' => []];

        $ids = $deviceId ? [$deviceId] : $allDevices->pluck('id')->all();

        $cache = null;
        $cacheKey = 'alert-report:rows:v1:' . $this->user->id . ':' . sha1(json_encode([
            $ids, $dbFrom, $dbTo, $type, $search, $local, \Language::iso(), $this->user->timezone,
            $allDevices->map(function ($device) { return [$device->id, $device->name, $device->plate_number, $device->imei]; })->all(),
        ]));
        $cachedRows = null;
        try {
            $cache = \Illuminate\Support\Facades\Cache::store('redis');
            $cachedRows = $cache->get($cacheKey);
        } catch (\Exception $ex) {
            $cache = null;
        }
        $querySucceeded = false;
        if ($cachedRows !== null) $rows = $cachedRows;

        if ($ids && $cachedRows === null) {
            try {
                // one row per real alert: the same alert is stored once per user who receives it
                $sub = DB::table('events')
                    ->selectRaw('MIN(id) AS id')
                    ->whereIn('device_id', $ids)
                    ->where('time', '>=', $dbFrom)
                    ->where('time', '<=', $dbTo)
                    ->where(function ($q) { $q->whereNull('deleted')->orWhere('deleted', 0); });

                if ($type !== '') {
                    $sub->where('type', $type);
                }

                if ($search !== '') {
                    $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
                    // spaces and dashes are ignored: "11-0392" finds "CM BA 11- 0392"
                    $plain = function ($value) {
                        return strtolower(preg_replace('/[\s\-]+/', '', (string) $value));
                    };
                    $needle = $plain($search);
                    $matchIds = $allDevices->filter(function ($d) use ($needle, $plain) {
                        return $needle !== '' && (str_contains($plain($d->name), $needle)
                            || str_contains($plain($d->plate_number), $needle)
                            || str_contains($plain($d->imei), $needle));
                    })->pluck('id')->all();

                    $sub->where(function ($q) use ($like, $matchIds) {
                        $q->where('message', 'like', $like)->orWhere('type', 'like', $like);
                        if ($matchIds) $q->orWhereIn('device_id', $matchIds);
                    });
                }

                $sub->groupBy('device_id', 'type', 'time', 'message')->limit(20000);

                $eventIds = $sub->pluck('id')->all();

                if ($eventIds) {
                    $events = Event::whereIn('id', $eventIds)
                        ->orderBy('time', 'desc')->orderBy('id', 'desc')
                        ->get(['id', 'device_id', 'alert_id', 'type', 'message', 'latitude', 'longitude', 'speed', 'address', 'time', 'additional']);

                    foreach ($events as $e) {
                        $device = $devicesById->get($e->device_id);
                        if (!$device) continue;

                        $attrs = $e->getAttributes();
                        $rawMessage = trim(strip_tags((string) ($attrs['message'] ?? '')));
                        $label = $this->typeLabel($e->type, $rawMessage);

                        // Defer model message formatting (which can query related data) until pagination.
                        $detail = $rawMessage !== $label ? $rawMessage : '';

                        $time = (string) $e->time;
                        if (!$local && $time) $time = \Formatter::time()->convert($time, 'Y-m-d H:i:s');

                        $rows[] = [
                            'id'       => $e->id,
                            'time'     => $time,
                            'device'   => $device->name,
                            'plate'    => $device->plate_number ?: '-',
                            'imei'     => $device->imei,
                            'type'     => $e->type,
                            'label'    => $label,
                            'detail'   => $detail,
                            'speed'    => round((float) $e->speed, 1),
                            'lat'      => $e->latitude ? (float) $e->latitude : null,
                            'lng'      => $e->longitude ? (float) $e->longitude : null,
                            'address'  => (string) $e->address,
                        ];
                    }
                }
                $querySucceeded = true;
            } catch (\Exception $ex) {
                \Log::error('Alert report failed: ' . $ex->getMessage());
            }
        }
        if ($cache && $querySucceeded) {
            try {
                $cache->put($cacheKey, $rows, Carbon::now()->addSeconds(60));
            } catch (\Exception $ex) {
                $cache = null;
            }
        }

        // ---- summary ----
        $byType = [];
        $vehicles = [];
        foreach ($rows as $r) {
            $byType[$r['label']] = ($byType[$r['label']] ?? 0) + 1;
            $vehicles[$r['device']] = true;
        }
        arsort($byType);
        $summary['total']    = count($rows);
        $summary['vehicles'] = count($vehicles);
        $summary['types']    = count($byType);
        $summary['by_type']  = $byType;
        if ($byType) {
            $summary['top']       = array_key_first($byType);
            $summary['top_count'] = reset($byType);
        }

        // ---- page ----
        $perPage = (int) request('per_page', self::PER_PAGE);
        if (!in_array($perPage, [25, 50, 100, 200])) $perPage = self::PER_PAGE;

        $page   = Paginator::resolveCurrentPage();
        $sliced = array_slice($rows, ($page - 1) * $perPage, $perPage);

        $pageEvents = Event::whereIn('id', array_column($sliced, 'id'))
            ->get(['id', 'device_id', 'alert_id', 'type', 'message', 'additional'])->keyBy('id');

        // addresses only for the rows shown
        foreach ($sliced as &$s) {
            $event = $pageEvents->get($s['id']);
            if ($event) {
                try {
                    $detail = trim(strip_tags((string) $event->message));
                    if ($detail !== '' && $detail !== $s['label']) $s['detail'] = $detail;
                } catch (\Exception $ex) {}
            }
            if ($s['address'] === '' && $s['lat'] && $s['lng']) {
                // Never block the report on external geocoding; the view falls back to coordinates.
                if ($cache) {
                    try {
                        $key = 'distance-report:address:v1:' . sha1(json_encode([
                            \Language::iso(), settings('main_settings.geocoders.primary'),
                            round($s['lat'], 6), round($s['lng'], 6),
                        ]));
                        $s['address'] = $cache->get($key) ?: '';
                    } catch (\Exception $ex) {
                        $cache = null;
                    }
                }
            }
        }
        unset($s);

        $items = new LengthAwarePaginator(
            $sliced, count($rows), $perPage, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        $filter = [
            'from_day'   => $fromDay->format('d'),
            'from_month' => $fromDay->format('m'),
            'from_year'  => $fromDay->format('Y'),
            'from_time'  => $fromTime,
            'to_day'     => $toDay->format('d'),
            'to_month'   => $toDay->format('m'),
            'to_year'    => $toDay->format('Y'),
            'to_time'    => $toTime,
        ];

        $date = $fromDay->format('Y-m-d');
        $generatedAt = $local ? date('d M Y h:i A') : \Formatter::time()->convert(date('Y-m-d H:i:s'), 'd M Y h:i A');

        return view('admin::Reports.alert')->with(compact(
            'items', 'allDevices', 'selectedDevice', 'deviceId', 'type', 'typeOptions', 'search',
            'filter', 'today', 'summary', 'generatedAt', 'date', 'perPage'
        ));
    }

    /** alert types for the filter: [type => label] */
    private function typeOptions(): array
    {
        $list = [
            Event::TYPE_OVERSPEED          => 'Overspeed',
            Event::TYPE_UNPLUGGED          => 'Power Cut / Unplugged',
            Event::TYPE_PLUGGED_IN         => 'Power Restored',
            Event::TYPE_IGNITION_ON        => 'Ignition On',
            Event::TYPE_IGNITION_OFF       => 'Ignition Off',
            Event::TYPE_MOVE_START         => 'Start of Movement',
            Event::TYPE_ZONE_IN            => 'Geofence In',
            Event::TYPE_ZONE_OUT           => 'Geofence Out',
            Event::TYPE_SOS                => 'SOS',
            Event::TYPE_STOP_DURATION      => 'Stop Duration',
            Event::TYPE_IDLE_DURATION      => 'Idle Duration',
            Event::TYPE_MOVE_DURATION      => 'Move Duration',
            Event::TYPE_OFFLINE_DURATION   => 'Offline Duration',
            Event::TYPE_IGNITION_DURATION  => 'Ignition Duration',
            Event::TYPE_TIME_DURATION      => 'Time Duration',
            Event::TYPE_DISTANCE           => 'Distance',
            Event::TYPE_FUEL_FILL          => 'Fuel Filling',
            Event::TYPE_FUEL_THEFT         => 'Fuel Theft',
            Event::TYPE_DRIVER             => 'Driver Change',
            Event::TYPE_DRIVER_AUTHORIZED  => 'Driver Authorized',
            Event::TYPE_DRIVER_UNAUTHORIZED => 'Driver Unauthorized',
            Event::TYPE_POI_STOP_DURATION  => 'POI Stop Duration',
            Event::TYPE_POI_IDLE_DURATION  => 'POI Idle Duration',
            Event::TYPE_EXPIRING_DEVICE    => 'Device Expiring',
            Event::TYPE_EXPIRED_DEVICE     => 'Device Expired',
            Event::TYPE_CUSTOM             => 'Custom Alerts (Power cut, Engine, etc.)',
        ];

        return $list;
    }

    /** readable name of an alert; custom alerts use their own text (e.g. "Power cut") */
    private function typeLabel(string $type, string $message): string
    {
        if ($type === Event::TYPE_CUSTOM) {
            return $message !== '' ? $message : 'Custom Alert';
        }

        $opts = $this->typeOptions();
        if (isset($opts[$type])) return $opts[$type];

        return ucwords(str_replace('_', ' ', $type));
    }

    private function dateParts(string $prefix, Carbon $default): Carbon
    {
        $day   = (int) request($prefix . '_day', 0);
        $month = (int) request($prefix . '_month', 0);
        $year  = (int) request($prefix . '_year', 0);

        if (!$day || !$month || !$year || $year < 2000 || $year > 2100 || $month > 12)
            return $default->copy()->startOfDay();

        $day = min($day, Carbon::create($year, $month, 1)->daysInMonth);

        return Carbon::create($year, $month, $day)->startOfDay();
    }

    private function timeParam(string $key, string $default): string
    {
        $value = (string) request($key, $default);

        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) ? $value : $default;
    }

}
