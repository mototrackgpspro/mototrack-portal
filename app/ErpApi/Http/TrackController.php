<?php

namespace App\ErpApi\Http;

use App\ErpApi\Support\DeviceData;
use App\ErpApi\Support\ErpApiException;
use App\ErpApi\Support\ErpTime;
use Illuminate\Http\Request;

/**
 * GET /erp-api/v1/track?imei=...&from=...&to=...[&page=1&page_size=1000]
 * One device, at most 24 hours per call, paged.
 */
class TrackController extends BaseController
{
    const MAX_RANGE = 86400;
    const MAX_PAGE  = 5000;
    const MAX_PAGES = 500;

    public function index(Request $request)
    {
        $device = $this->findDevice($request, $request->input('imei'));

        [$from, $to] = $this->rangeParams($request, self::MAX_RANGE, '24 hours');

        $page     = max(1, min((int)$request->input('page', 1), self::MAX_PAGES));
        $pageSize = (int)$request->input('page_size', 1000);
        $pageSize = max(1, min($pageSize ?: 1000, self::MAX_PAGE));

        $query = $this->gpsPositionsQuery($device, $from, $to);

        $rows = $query
            ? $query->select(['id', 'time', 'latitude', 'longitude', 'speed', 'course', 'other'])
                ->offset(($page - 1) * $pageSize)->limit($pageSize + 1)->get()
            : collect();

        $more = $rows->count() > $pageSize;

        $points = $rows->take($pageSize)->map(function ($r) {
            return [
                'gps_time'    => ErpTime::out($r->time),
                'lat'         => (float)$r->latitude,
                'lng'         => (float)$r->longitude,
                'speed_kmh'   => round((float)$r->speed, 1),
                'heading_deg' => $r->course !== null ? (int)round($r->course) % 360 : null,
                'ignition_on' => DeviceData::ignitionFromXml($r->other),
            ];
        })->values();

        return response()->json([
            'imei'      => $device->imei,
            'from'      => ErpTime::fromTimestamp($from),
            'to'        => ErpTime::fromTimestamp($to),
            'page'      => $page,
            'page_size' => $pageSize,
            'count'     => $points->count(),
            'has_more'  => $more,
            'next_page' => $more ? $page + 1 : null,
            'items'     => $points,
        ]);
    }
}
