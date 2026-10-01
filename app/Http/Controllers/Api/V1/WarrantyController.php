<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Tobuli\Entities\Device;

/**
 * Warranty check
 *
 * GET api/warranty-check?device_id=123   (or vehicle_id / imei)  -> one device
 * GET api/warranty-check                                         -> all of the user's devices
 *
 * Warranty period is 1 year by default:
 *  - start date = device added date (created_at)
 *  - end date   = devices.warranty_date when set, otherwise start date + 1 year
 * The countdown runs from now until the end date (Bangladesh time).
 */
class WarrantyController extends Controller
{
    const WARRANTY_YEARS = 1;
    const TIMEZONE = 'Asia/Dhaka';

    public function index()
    {
        $deviceId = request()->input('device_id') ?: request()->input('vehicle_id');
        $imei     = trim((string) request()->input('imei'));

        $query = $this->user->isAdmin() ? Device::query() : $this->user->devices();

        if (empty($deviceId) && $imei === '') {
            $items = $query->get()->map(function ($device) {
                return $this->warranty($device);
            })->values();

            return response()->json(['status' => 1, 'items' => $items], 200);
        }

        if (!empty($deviceId) && !is_numeric($deviceId)) {
            return response()->json([
                'status' => 0,
                'errors' => ['device_id' => trans('validation.numeric', ['attribute' => 'device_id'])],
            ], 422);
        }

        $device = !empty($deviceId)
            ? $query->where('devices.id', $deviceId)->first()
            : $query->where('devices.imei', $imei)->first();

        if (!$device) {
            return response()->json([
                'status'  => 0,
                'message' => trans('global.not_found'),
            ], 404);
        }

        return response()->json(['status' => 1, 'item' => $this->warranty($device)], 200);
    }

    private function warranty(Device $device): array
    {
        $now = Carbon::now(self::TIMEZONE);

        $start = $device->created_at
            ? Carbon::parse($device->created_at, config('app.timezone'))->setTimezone(self::TIMEZONE)->startOfDay()
            : null;

        $end = null;
        if (!empty($device->warranty_date)) {
            try {
                $end = Carbon::parse($device->warranty_date, self::TIMEZONE)->endOfDay();
            } catch (\Throwable $e) {
                $end = null;
            }
        }

        if (!$end && $start) {
            $end = $start->copy()->addYears(self::WARRANTY_YEARS)->subDay()->endOfDay();
        }

        if ($end && !$start) {
            $start = $end->copy()->subYears(self::WARRANTY_YEARS)->addDay()->startOfDay();
        }

        $remaining = $end ? max(0, $end->getTimestamp() - $now->getTimestamp()) : 0;
        $expired   = !$end || $remaining <= 0;

        return [
            'device_id'      => $device->id,
            'name'           => $device->name,
            'imei'           => $device->imei,
            'plate_number'   => $device->plate_number,
            'warranty_start' => $start ? $start->format('Y-m-d') : null,
            'warranty_end'   => $end ? $end->format('Y-m-d') : null,
            'warranty_period'=> self::WARRANTY_YEARS . ' year',
            'status'         => $expired ? 'expired' : 'active',
            'expired'        => $expired,
            'countdown'      => [
                'days'          => intdiv($remaining, 86400),
                'hours'         => intdiv($remaining % 86400, 3600),
                'minutes'       => intdiv($remaining % 3600, 60),
                'seconds'       => $remaining % 60,
                'total_seconds' => $remaining,
                'text'          => $expired
                    ? 'Warranty expired'
                    : sprintf('%d days %d hours %d minutes left', intdiv($remaining, 86400), intdiv($remaining % 86400, 3600), intdiv($remaining % 3600, 60)),
            ],
            'server_time'    => $now->format('Y-m-d H:i:s'),
        ];
    }
}
