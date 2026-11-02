<?php

namespace App\ErpApi\Http;

use App\ErpApi\Support\DeviceData;
use App\ErpApi\Support\ErpApiException;
use App\ErpApi\Support\ErpTime;
use App\ErpApi\Support\ParkingBuilder;
use Illuminate\Http\Request;

/**
 * GET /erp-api/v1/parking?imei=a,b,c&from=...&to=...[&min_duration_sec=120]
 * Stops of one or more devices. At most 7 days and 20 devices per call.
 */
class ParkingController extends BaseController
{
    const MAX_RANGE   = 604800;
    const MAX_DEVICES = 20;

    public function index(Request $request)
    {
        $imeis = $this->imeiList($request);

        if (!$imeis) {
            throw new ErpApiException('INVALID_PARAMETER', 'imei is required (one or more, comma separated).', 422);
        }
        if (count($imeis) > self::MAX_DEVICES) {
            throw new ErpApiException('INVALID_PARAMETER', 'At most ' . self::MAX_DEVICES . ' IMEIs per call.', 422);
        }

        [$from, $to] = $this->rangeParams($request, self::MAX_RANGE, '7 days');

        $minDuration = max(30, min(86400, (int)$request->input('min_duration_sec', 120)));

        $items = [];

        foreach ($imeis as $imei) {
            $device = $this->findDevice($request, $imei);
            $query  = $this->gpsPositionsQuery($device, $from, $to);

            if (!$query) {
                continue;
            }

            // same "moving" speed as the MotoTrack status of this device
            $minSpeed = max(2.0, (float)($device->min_moving_speed ?: 6));

            $rows = (function () use ($query) {
                foreach ($query->select(['time', 'latitude', 'longitude', 'speed', 'other'])->cursor() as $r) {
                    yield [
                        'time'     => ErpTime::stamp($r->time),
                        'lat'      => (float)$r->latitude,
                        'lng'      => (float)$r->longitude,
                        'speed'    => (float)$r->speed,
                        'ignition' => DeviceData::ignitionFromXml($r->other),
                    ];
                }
            })();

            foreach (ParkingBuilder::build($rows, $minSpeed, $minDuration) as $s) {
                $items[] = [
                    'imei'         => $device->imei,
                    'start_time'   => ErpTime::fromTimestamp($s['start']),
                    'end_time'     => ErpTime::fromTimestamp($s['end']),
                    'duration_sec' => $s['end'] - $s['start'],
                    'lat'          => $s['lat'],
                    'lng'          => $s['lng'],
                    'ignition_on'  => $s['ignition_on'],
                    // true: the vehicle was still stopped at the last point we have
                    'ongoing'      => $s['ongoing'],
                ];
            }
        }

        return response()->json([
            'from'  => ErpTime::fromTimestamp($from),
            'to'    => ErpTime::fromTimestamp($to),
            'count' => count($items),
            'items' => $items,
        ]);
    }
}
