<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
use Tobuli\Entities\Event;

/**
 * Fuel alert report: fuel filling and fuel theft (drop) alerts of the customer's vehicles in a period, with the
 * amount, time and location. The same calculation as the web "Fuel Alert Report" (reports/fuel-alert-report).
 *
 * GET /api/reports/fuel-alert-report
 *
 *   device_id           one vehicle (empty / 0 = all vehicles)
 *   alert_type          fuel_fill, fuel_theft or custom_fuel (custom alerts that mention fuel); empty = all
 *   search_phrase       vehicle name, plate, or text of the alert
 *   from_date, to_date  Y-m-d in the user's time zone (default: today), at most 31 days
 *   from_time, to_time  H:i (default 00:00 and 23:59)
 *   page, limit         paging (limit 1-200, default 50)
 *
 * The device IMEI is not returned.
 */
class FuelAlertReportController extends Controller
{
    const PER_PAGE = 50;
    const MAX_DAYS = 31;

    public function index()
    {
        $search   = trim((string) request('search_phrase', ''));
        $deviceId = (int) request('device_id', 0);
        $type     = (string) request('alert_type', '');

        // When the server runs in local time (e.g. Asia/Dhaka) stored times are already local,
        // so the user offset must not be added again (same rule as the web report).
        $local = date_default_timezone_get() !== 'UTC';

        $today = $local ? date('Y-m-d') : \Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d');

        $fromDay = Carbon::parse($this->validDate(request('from_date')) ?: $today)->startOfDay();
        $toDay   = Carbon::parse($this->validDate(request('to_date')) ?: $fromDay->format('Y-m-d'))->startOfDay();

        $fromTime = $this->validClock(request('from_time'), '00:00');
        $toTime   = $this->validClock(request('to_time'), '23:59');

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

        $typeOptions = [
            ['value' => '',                      'label' => 'All Fuel Alerts'],
            ['value' => Event::TYPE_FUEL_FILL,   'label' => 'Fuel Filling'],
            ['value' => Event::TYPE_FUEL_THEFT,  'label' => 'Fuel Theft / Drop'],
            ['value' => 'custom_fuel',           'label' => 'Other fuel alerts (custom)'],
        ];
        $knownTypes = array_column($typeOptions, 'value');
        if ($type !== '' && !in_array($type, $knownTypes, true)) $type = '';

        $rows = [];
        $ids  = $deviceId ? [$deviceId] : $allDevices->pluck('id')->all();

        if ($ids) {
            try {
                // one row per real alert: the same alert is stored once per user who receives it
                $sub = DB::table('events')
                    ->selectRaw('MIN(id) AS id')
                    ->whereIn('device_id', $ids)
                    ->where('time', '>=', $dbFrom)
                    ->where('time', '<=', $dbTo)
                    ->where(function ($q) { $q->whereNull('deleted')->orWhere('deleted', 0); });

                // fuel alerts only
                if ($type === 'custom_fuel') {
                    $sub->where('type', Event::TYPE_CUSTOM)->where('message', 'like', '%fuel%');
                } elseif ($type !== '') {
                    $sub->where('type', $type);
                } else {
                    $sub->where(function ($q) {
                        $q->whereIn('type', [Event::TYPE_FUEL_FILL, Event::TYPE_FUEL_THEFT])
                          ->orWhere(function ($q) { $q->where('type', Event::TYPE_CUSTOM)->where('message', 'like', '%fuel%'); });
                    });
                }

                if ($search !== '') {
                    $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';
                    $matchIds = $allDevices->filter(function ($d) use ($search) {
                        $s = strtolower($search);
                        return str_contains(strtolower((string) $d->name), $s)
                            || str_contains(strtolower((string) $d->plate_number), $s);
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

                        $attrs      = $e->getAttributes();
                        $rawMessage = trim(strip_tags((string) ($attrs['message'] ?? '')));
                        $label      = $this->typeLabel($e->type, $rawMessage);

                        $time = (string) $e->time;
                        if (!$local && $time) $time = \Formatter::time()->convert($time, 'Y-m-d H:i:s');

                        $amount = null;
                        $add = is_array($e->additional) ? $e->additional : (json_decode((string) $e->additional, true) ?: []);
                        if (isset($add['difference']) && is_numeric($add['difference'])) $amount = (float) $add['difference'];

                        $lat = $e->latitude ? (float) $e->latitude : null;
                        $lng = $e->longitude ? (float) $e->longitude : null;

                        $rows[] = [
                            'id'        => (int) $e->id,
                            'time'      => $time,
                            'vehicle'   => $device->name,
                            'plate'     => $device->plate_number ?: null,
                            'type'      => $e->type,
                            'label'     => $label,
                            'amount'    => $amount,
                            'speed'     => round((float) $e->speed, 1),
                            'latitude'  => $lat,
                            'longitude' => $lng,
                            'address'   => (string) $e->address,
                            'map_url'   => $lat !== null && $lng !== null ? 'https://maps.google.com/?q=' . $lat . ',' . $lng : null,
                        ];
                    }
                }
            } catch (\Exception $ex) {
                \Log::error('Fuel alert report failed: ' . $ex->getMessage());
            }
        }

        // ---- summary over every row of the period (not only this page) ----
        $vehicles = [];
        $summary  = ['total' => count($rows), 'vehicles' => 0, 'fill_count' => 0, 'fill_total' => 0.0, 'theft_count' => 0, 'theft_total' => 0.0];
        foreach ($rows as $r) {
            $vehicles[$r['vehicle']] = true;
            if ($r['type'] === Event::TYPE_FUEL_FILL)  { $summary['fill_count']++;  $summary['fill_total']  += (float) $r['amount']; }
            if ($r['type'] === Event::TYPE_FUEL_THEFT) { $summary['theft_count']++; $summary['theft_total'] += (float) $r['amount']; }
        }
        $summary['vehicles']    = count($vehicles);
        $summary['fill_total']  = round($summary['fill_total'], 2);
        $summary['theft_total'] = round($summary['theft_total'], 2);

        // ---- page ----
        $perPage = (int) request('limit', request('per_page', self::PER_PAGE));
        if ($perPage < 1 || $perPage > 200) $perPage = self::PER_PAGE;

        $page   = Paginator::resolveCurrentPage();
        $sliced = array_slice($rows, ($page - 1) * $perPage, $perPage);

        // addresses only for the rows on this page
        foreach ($sliced as &$s) {
            if ($s['address'] === '' && $s['latitude'] !== null && $s['longitude'] !== null) {
                $s['address'] = $this->resolveAddress($s['latitude'], $s['longitude']);
            }
            if ($s['address'] === '') $s['address'] = null;
        }
        unset($s);

        $items = new LengthAwarePaginator(
            $sliced, count($rows), $perPage, $page,
            ['path' => Paginator::resolveCurrentPath(), 'query' => request()->query()]
        );

        return response()->json([
            'status'  => 1,
            'period'  => [
                'from_date' => $fromDay->format('Y-m-d'),
                'to_date'   => $toDay->format('Y-m-d'),
                'from_time' => $fromTime,
                'to_time'   => $toTime,
            ],
            'selected_device' => $selectedDevice ? ['id' => (int) $selectedDevice->id, 'name' => $selectedDevice->name] : null,
            'alert_type'      => $type,
            'type_options'    => $typeOptions,
            'summary'         => $summary,
            'generated_at'    => $local ? date('d M Y H:i') : \Formatter::time()->convert(date('Y-m-d H:i:s'), 'd M Y H:i'),
            'pagination'      => [
                'total'        => $items->total(),
                'per_page'     => $items->perPage(),
                'current_page' => $items->currentPage(),
                'last_page'    => $items->lastPage(),
            ],
            'items'           => $items->items(),
        ]);
    }

    /** readable name of an alert; custom alerts use their own text */
    private function typeLabel(string $type, string $message): string
    {
        if ($type === Event::TYPE_FUEL_FILL)  return 'Fuel Filling';
        if ($type === Event::TYPE_FUEL_THEFT) return 'Fuel Theft / Drop';
        if ($type === Event::TYPE_CUSTOM)     return $message !== '' ? $message : 'Custom Alert';

        return ucwords(str_replace('_', ' ', $type));
    }

    /** 'Y-m-d' when the text is a real date, else null. */
    private function validDate($value)
    {
        $value = trim((string) $value);

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d') === $value ? $value : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /** 'H:i' when the text is a real clock time, else the default. */
    private function validClock($value, string $default): string
    {
        $value = trim((string) $value);

        if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $match)) {
            return $default;
        }

        return sprintf('%02d:%s', (int) $match[1], $match[2]);
    }

    private function resolveAddress($lat, $lng)
    {
        try {
            $geo = \CustomFacades\GeoLocation::byCoordinates($lat, $lng);
            if ($geo) {
                $arr = method_exists($geo, 'toArray') ? $geo->toArray() : (array) $geo;
                return !empty($arr['address']) ? $arr['address'] : '';
            }
        } catch (\Exception $e) {}

        return '';
    }
}
