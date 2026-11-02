<?php

namespace App\ErpApi\Http;

use App\ErpApi\Support\ErpApiException;
use App\ErpApi\Support\ErpTime;
use DateTime;
use DateTimeZone;
use Illuminate\Http\Request;

/**
 * GET /erp-api/v1/mileage?imei=...&date=2026-11-01[&tz=Asia/Dhaka]
 * Kilometres of one device on one calendar day. The day is a Bangladesh day unless tz is given;
 * the answer also says the exact UTC period that was used.
 */
class MileageController extends BaseController
{
    public function index(Request $request)
    {
        $device = $this->findDevice($request, $request->input('imei'));

        $date = trim((string)$request->input('date'));

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || !checkdate((int)substr($date, 5, 2), (int)substr($date, 8, 2), (int)substr($date, 0, 4))) {
            throw new ErpApiException('INVALID_PARAMETER', 'date is required, format YYYY-MM-DD.', 422);
        }

        $tzName = trim((string)$request->input('tz', ErpTime::LOCAL));

        try {
            $tz = new DateTimeZone($tzName === 'Z' ? 'UTC' : $tzName);
        } catch (\Throwable $e) {
            throw new ErpApiException('INVALID_PARAMETER', 'tz must be a timezone name, for example Asia/Dhaka or UTC.', 422);
        }

        $start = (new DateTime($date . ' 00:00:00', $tz))->getTimestamp();
        $end   = (new DateTime($date . ' 00:00:00', $tz))->modify('+1 day')->getTimestamp() - 1;

        $km = $device->traccar
            ? $device->getDistanceBetween(ErpTime::toDb($start), ErpTime::toDb($end))
            : 0;

        return response()->json([
            'imei'     => $device->imei,
            'date'     => $date,
            'tz'       => $tz->getName(),
            'from'     => ErpTime::fromTimestamp($start),
            'to'       => ErpTime::fromTimestamp($end),
            'distance_km' => round((float)$km, 2),
        ]);
    }
}
