<?php namespace Tobuli\Services;

use Illuminate\Support\Facades\Cache;
use Tobuli\Entities\Device;

/**
 * Distance a vehicle travelled today and since its GPS was installed.
 *
 * "Installed" is devices.installation_date, a DATE column ('0000-00-00' = not set). While it is not set,
 * every stored position counts and the earliest position date is reported instead.
 * Positions removed by the clean-up commands cannot be counted, so the total only covers what is stored.
 */
class DeviceDistanceTotals
{
    // Everything before today's start changes rarely, so it is cached; only today is read live.
    const BEFORE_TODAY_TTL = 3600;

    /**
     * Km travelled today (from 00:00 report time), counting valid GPS fixes only. Invalid fixes (valid = 0) jump
     * away and back, and summing them made "today" several times too large. Used by the daily report and by the
     * app's today_travel (GET /vehicle-details), so both always show the same number.
     */
    public function todayKm(Device $device): float
    {
        if (!$device->traccar) {
            return 0.0;
        }

        try {
            return round((float) $device->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $this->todayStart())
                ->sum('distance'), 2);
        } catch (\Exception $e) {
            return 0.0;
        }
    }

    /** Start of today (00:00 in report time), as stored position time. */
    protected function todayStart(): string
    {
        return \App\Support\ReportTime::from(
            \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d') . ' 00:00:00'
        );
    }

    public function forDevice(Device $device): array
    {
        $result = ['today_km' => 0.0, 'total_km' => 0.0, 'total_since' => null, 'total_source' => 'none'];

        if (!$device->traccar) {
            return $result;
        }

        $todayStart = $this->todayStart();

        $install = $this->installationDate($device);
        $since   = $install ? \App\Support\ReportTime::from($install . ' 00:00:00') : null;

        try {
            $today = (float) $device->positions()
                ->where('valid', '>', 0)
                ->where('time', '>=', $todayStart)
                ->sum('distance');

            $key = 'device-distance-before-today:v1:' . $device->id . ':' . ($install ?: 'all') . ':' . $todayStart;

            $before = Cache::remember($key, self::BEFORE_TODAY_TTL, function () use ($device, $since, $todayStart) {
                $query = $device->positions()
                    ->where('valid', '>', 0)
                    ->where('time', '<', $todayStart);

                if ($since) {
                    $query->where('time', '>=', $since);
                }

                $row = $query->selectRaw('SUM(distance) AS km, MIN(time) AS first_time')->first();

                return [
                    'km'    => $row ? (float) $row->km : 0.0,
                    'first' => $row ? $row->first_time : null,
                ];
            });
        } catch (\Exception $e) {
            return $result;
        }

        $result['today_km'] = round($today, 2);
        $result['total_km'] = round($before['km'] + $today, 2);

        if ($install) {
            $result['total_since']  = $install;
            $result['total_source'] = 'installation_date';
        } elseif ($before['first']) {
            $result['total_since']  = \App\Support\ReportTime::show($before['first'], 'Y-m-d');
            $result['total_source'] = 'first_position';
        }

        return $result;
    }

    /** 'Y-m-d' of the installation date, or null when it is empty / '0000-00-00'. */
    protected function installationDate(Device $device): ?string
    {
        // The report controllers load a few columns only, so read it separately when it is missing.
        if (array_key_exists('installation_date', $device->getAttributes())) {
            $value = $device->installation_date;
        } else {
            $value = Device::query()->whereKey($device->id)->value('installation_date');
        }

        $value = substr((string) $value, 0, 10);

        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || $m[1] === '0000' || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $value;
    }
}
