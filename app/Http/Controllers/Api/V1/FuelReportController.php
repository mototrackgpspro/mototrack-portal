<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Formatter;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Tobuli\Entities\Device;
use Tobuli\History\Actions\Distance;
use Tobuli\History\Actions\Fuel;
use Tobuli\History\Actions\GroupFuelFilling;
use Tobuli\History\Actions\GroupFuelThefting;
use Tobuli\History\DeviceHistory;

/**
 * Fuel report - summary per vehicle (fuel level sensor based).
 *
 * GET /api/reports/fuel-report
 *
 * Parameters (all optional):
 *   date_from          Y-m-d H:i[:s] in the user's timezone (default: today 00:00)
 *   date_to            Y-m-d H:i[:s] in the user's timezone (default: now); max 31 days after date_from
 *   device_id          one id or an array of ids (device_id[]=1&device_id[]=2)
 *   search_phrase      vehicle name, plate number or IMEI (alias: search)
 *   only_with_sensor   1 (default) = only vehicles with a fuel tank sensor, 0 = all vehicles
 *   page, limit        pagination (limit 1-100, default 25)
 *
 * Uses the same fuel engine as the web "Fuel fillings" / "Fuel thefts" / "General information" reports,
 * so fillings and drains follow each device's "min fuel fillings / thefts" settings.
 */
class FuelReportController extends Controller
{
    const MAX_DAYS = 31;

    public function index()
    {
        // ---------------------------------------------------------------- period
        try {
            $from = request('date_from')
                ? Carbon::parse(request('date_from'))
                : Carbon::parse(\App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d'))->startOfDay();

            $to = request('date_to')
                ? Carbon::parse(request('date_to'))
                : Carbon::parse(\App\Support\ReportTime::show(date('Y-m-d H:i:s')));
        } catch (\Exception $e) {
            return $this->error('Invalid date_from or date_to. Use the format Y-m-d H:i.');
        }

        // a date without a time means the whole day
        if (request('date_to') && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim(request('date_to')))) {
            $to->endOfDay();
        }

        // an end time without seconds includes that whole minute (23:59 = until 23:59:59)
        if (request('date_to') && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{1,2}:\d{2}$/', trim(request('date_to')))) {
            $to->second(59);
        }

        if ($to->lt($from)) {
            return $this->error('date_to must be after date_from.');
        }

        if ($from->diffInDays($to) > self::MAX_DAYS) {
            return $this->error('The period can not be longer than ' . self::MAX_DAYS . ' days.');
        }

        $fromUtc = \App\Support\ReportTime::from($from->format('Y-m-d H:i:s'));
        $toUtc   = \App\Support\ReportTime::from($to->format('Y-m-d H:i:s'));

        // ---------------------------------------------------------------- vehicles
        $search     = trim((string) request('search_phrase', request('search', '')));
        $deviceIds  = array_filter(array_map('intval', (array) request('device_id', [])));
        $onlySensor = (string) request('only_with_sensor', '1') !== '0';

        $limit = (int) request('limit', 25);
        if ($limit < 1 || $limit > 100) {
            $limit = 25;
        }

        // ids first: accessibleDevices() uses OR conditions, so extra filters are applied on a clean query
        $accessibleIds = $this->user->accessibleDevices()->reorder()->pluck('devices.id')->all();

        $query = Device::query()
            ->with(['sensors', 'traccar'])
            ->whereIn('devices.id', $accessibleIds)
            ->orderBy('devices.id', 'desc');

        if ($deviceIds) {
            $query->whereIn('devices.id', $deviceIds);
        }

        if ($onlySensor) {
            $query->whereHas('sensors', function ($q) {
                $q->where('type', 'fuel_tank');
            });
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $like = '%' . addcslashes($search, '%_\\') . '%';
                $q->where('devices.name', 'like', $like)
                    ->orWhere('devices.plate_number', 'like', $like)
                    ->orWhere('devices.imei', 'like', $like);
            });
        }

        /** @var LengthAwarePaginator $devices */
        $devices = $query->paginate($limit);
        $devices->appends(request()->query());

        // fuel history is calculated only for the vehicles on this page
        $rows = [];

        foreach ($devices->getCollection() as $device) {
            $rows[] = $this->deviceSummary($device, $fromUtc, $toUtc);
        }

        $totals = [
            'vehicles'       => count($rows),
            'distance_km'    => round(array_sum(array_column($rows, 'distance_km')), 2),
            'fuel_consumed'  => round(array_sum(array_column($rows, 'fuel_consumed')), 2),
            'fuel_filled'    => round(array_sum(array_column($rows, 'fuel_filled')), 2),
            'fuel_drained'   => round(array_sum(array_column($rows, 'fuel_drained')), 2),
            'fillings_count' => array_sum(array_column($rows, 'fillings_count')),
            'drains_count'   => array_sum(array_column($rows, 'drains_count')),
            'fuel_cost'      => round(array_sum(array_column($rows, 'fuel_cost')), 2),
        ];

        return response()->json([
            'success'  => true,
            'message'  => 'Fuel Report',
            'response' => [
                'data'       => $rows,
                'totals'     => $totals,
                'pagination' => [
                    'current_page' => $devices->currentPage(),
                    'per_page'     => (int) $devices->perPage(),
                    'total'        => (int) $devices->total(),
                    'last_page'    => (int) $devices->lastPage(),
                    'from'         => $devices->firstItem(),
                    'to'           => $devices->lastItem(),
                ],
                'filters' => [
                    'date_from'        => $from->format('Y-m-d H:i:s'),
                    'date_to'          => $to->format('Y-m-d H:i:s'),
                    'device_id'        => $deviceIds ?: null,
                    'search'           => $search !== '' ? $search : null,
                    'only_with_sensor' => $onlySensor,
                ],
            ],
        ]);
    }

    /**
     * Fuel summary for one vehicle in the period (UTC dates).
     */
    private function deviceSummary(Device $device, $fromUtc, $toUtc)
    {
        $sensors = $device->sensors->filter(function ($sensor) {
            return $sensor->type === 'fuel_tank';
        })->values();

        $row = [
            'device_id'        => (int) $device->id,
            'name'             => $device->name,
            'plate_number'     => $device->plate_number ?: null,
            'imei'             => $device->imei,
            'has_fuel_sensor'  => $sensors->isNotEmpty(),
            'fuel_sensors'     => $sensors->map(function ($sensor) {
                return ['id' => (int) $sensor->id, 'name' => $sensor->name, 'unit' => $sensor->unit_of_measurement];
            })->all(),
            'unit'             => $sensors->isNotEmpty() ? $sensors->first()->unit_of_measurement : null,
            'distance_km'      => 0,
            'fuel_start'       => null,
            'fuel_end'         => null,
            'fuel_consumed'    => 0,
            'fuel_filled'      => 0,
            'fuel_drained'     => 0,
            'fillings_count'   => 0,
            'drains_count'     => 0,
            'km_per_unit'      => null,
            'per_100km'        => null,
            'fuel_price'       => (float) $device->fuel_price,
            'fuel_cost'        => 0,
            'has_data'         => false,
            'error'            => null,
        ];

        if (!$device->traccar) {
            $row['error'] = 'No data from the tracker';
            return $row;
        }

        try {
            $history = new DeviceHistory($device);
            $history->setConfig([
                'stop_speed'        => $device->min_moving_speed,
                'min_fuel_fillings' => $device->min_fuel_fillings,
                'min_fuel_thefts'   => $device->min_fuel_thefts,
            ]);
            $history->registerActions([
                Distance::class,
                Fuel::class,
                GroupFuelFilling::class,
                GroupFuelThefting::class,
            ]);
            $history->setRange($fromUtc, $toUtc);

            $data = $history->get();
        } catch (\Exception $e) {
            \Log::error("Fuel report device {$device->id}: " . $e->getMessage());
            $row['error'] = 'Could not calculate the fuel data';
            return $row;
        }

        $root  = $data['root'];
        $stats = $root->stats();

        if (!$root->getStartPosition()) {
            return $row; // no positions in the period
        }

        $row['has_data'] = true;

        if ($stats->has('distance')) {
            $row['distance_km'] = round((float) $stats->get('distance')->get(), 2);
        }

        // tank level at the start / end of the period (sum of all tanks)
        $start = $end = null;
        foreach ($sensors as $sensor) {
            if ($stats->has("fuel_level_start_{$sensor->id}") && is_numeric($v = $stats->get("fuel_level_start_{$sensor->id}")->get())) {
                $start += $v;
            }
            if ($stats->has("fuel_level_end_{$sensor->id}") && is_numeric($v = $stats->get("fuel_level_end_{$sensor->id}")->get())) {
                $end += $v;
            }
        }
        $row['fuel_start'] = is_null($start) ? null : round($start, 2);
        $row['fuel_end']   = is_null($end) ? null : round($end, 2);

        if ($stats->has('fuel_consumption')) {
            $row['fuel_consumed'] = round((float) $stats->get('fuel_consumption')->get(), 2);
        }

        // fillings and drains (sudden drops)
        foreach ($data['groups']->all() as $group) {
            $key = $group->getKey();

            if ($key !== 'fuel_filling' && $key !== 'fuel_theft') {
                continue;
            }

            $diff = $group->stats()->has('fuel_level_difference')
                ? abs((float) $group->stats()->get('fuel_level_difference')->get())
                : 0;

            if ($key === 'fuel_filling') {
                $row['fuel_filled'] += $diff;
                $row['fillings_count']++;
            } else {
                $row['fuel_drained'] += $diff;
                $row['drains_count']++;
            }
        }

        $row['fuel_filled']  = round($row['fuel_filled'], 2);
        $row['fuel_drained'] = round($row['fuel_drained'], 2);

        if ($row['fuel_consumed'] > 0 && $row['distance_km'] > 0) {
            $row['km_per_unit'] = round($row['distance_km'] / $row['fuel_consumed'], 2);
            $row['per_100km']   = round($row['fuel_consumed'] / $row['distance_km'] * 100, 2);
        }

        if ($stats->has('fuel_price')) {
            $row['fuel_cost'] = round((float) $stats->get('fuel_price')->get(), 2);
        } elseif ($row['fuel_price'] > 0) {
            $row['fuel_cost'] = round($row['fuel_consumed'] * $row['fuel_price'], 2);
        }

        return $row;
    }

    private function error($message)
    {
        return response()->json([
            'success' => false,
            'message' => $message,
        ], 422);
    }
}
