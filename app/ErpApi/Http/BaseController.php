<?php

namespace App\ErpApi\Http;

use App\ErpApi\Models\ErpClient;
use App\ErpApi\Support\ErpApiException;
use App\ErpApi\Support\ErpSafe;
use App\ErpApi\Support\ErpTime;
use Illuminate\Http\Request;
use Tobuli\Entities\Device;

abstract class BaseController
{
    protected function client(Request $request): ErpClient
    {
        return $request->attributes->get('erp_client');
    }

    /** devices of the client's account only */
    protected function devices(Request $request)
    {
        return $this->client($request)->user->devices()->with('traccar');
    }

    protected function findDevice(Request $request, $imei): Device
    {
        $imei = ErpSafe::imei($imei);

        $device = $this->devices($request)->where('devices.imei', $imei)->first();

        if (!$device) {
            throw new ErpApiException('DEVICE_NOT_FOUND', "No device with IMEI {$imei} in this account.", 404);
        }

        return $device;
    }

    /** imei=1,2,3 or imei[]=1&imei[]=2 -> list of IMEIs */
    protected function imeiList(Request $request): array
    {
        $raw = $request->input('imei');
        $raw = is_array($raw) ? $raw : explode(',', (string)$raw);
        $raw = array_slice($raw, 0, 200);   // never work on a huge list

        return array_values(array_unique(array_filter(array_map(function ($v) {
            return is_scalar($v) ? trim((string)$v) : '';
        }, $raw), 'strlen')));
    }

    /** ISO 8601 parameter -> unix seconds */
    protected function timeParam(Request $request, string $name): int
    {
        if (!$request->filled($name)) {
            throw new ErpApiException('INVALID_PARAMETER', "{$name} is required (ISO 8601, e.g. 2026-11-01T08:30:00Z).", 422);
        }

        try {
            return ErpTime::parse($request->input($name));
        } catch (\InvalidArgumentException $e) {
            throw new ErpApiException('INVALID_PARAMETER', "{$name}: " . $e->getMessage(), 422);
        }
    }

    /** @return int[] [from, to] unix seconds */
    protected function rangeParams(Request $request, int $maxSeconds, string $maxText): array
    {
        $from = $this->timeParam($request, 'from');
        $to   = $this->timeParam($request, 'to');

        if ($to <= $from) {
            throw new ErpApiException('INVALID_PARAMETER', 'to must be after from.', 422);
        }

        if ($to - $from > $maxSeconds) {
            throw new ErpApiException('RANGE_TOO_LARGE', "The time range can be at most {$maxText} per call.", 422);
        }

        return [$from, $to];
    }

    protected function gpsPositionsQuery(Device $device, int $from, int $to)
    {
        if (!$device->traccar) {
            return null;
        }

        return $device->positions()
            ->where('time', '>=', ErpTime::toDb($from))
            ->where('time', '<=', ErpTime::toDb($to))
            ->where('valid', '>', 0)
            ->orderBy('time', 'asc')
            ->orderBy('id', 'asc');
    }
}
