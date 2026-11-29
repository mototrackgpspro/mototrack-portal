<?php

namespace Tobuli\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tobuli\Helpers\Formatter\Facades\Formatter;

/**
 * MotoTrack: how long a vehicle was last offline and online, for the app's vehicle details page.
 * One row per vehicle, written only when it comes back after being silent longer than the online timeout:
 * offline_from = last data before the gap, online_at = first data after it.
 */
class DeviceConnectionService
{
    const TABLE = 'device_connection_states';

    /** Rows read in one query for a whole list: device id => row, or false when the device has none. */
    protected static $rows = [];

    /** Read the rows of many devices at once (one query), so a vehicle list does not query once per vehicle. */
    public static function preload($deviceIds): void
    {
        self::$rows = [];

        try {
            $ids = array_values(array_unique(array_map('intval', (array) $deviceIds)));

            if (!$ids) {
                return;
            }

            $found = DB::table(self::TABLE)->whereIn('device_id', $ids)->get()->keyBy('device_id');

            foreach ($ids as $id) {
                self::$rows[$id] = $found->get($id) ?: false;
            }
        } catch (\Throwable $e) {
            self::$rows = [];
            Log::warning('Device connection states not preloaded: ' . $e->getMessage());
        }
    }

    protected function rowFor($deviceId)
    {
        if (array_key_exists($deviceId, self::$rows)) {
            return self::$rows[$deviceId] ?: null;
        }

        return DB::table(self::TABLE)->where('device_id', $deviceId)->first();
    }

    /** Called for each new report, before its time replaces the previous one. Never throws: ingest must not stop. */
    public static function record($deviceId, $previous, $current): void
    {
        try {
            $from = $previous ? strtotime((string) $previous) : 0;
            $to = $current ? strtotime((string) $current) : 0;
            $timeout = (int) settings('main_settings.default_object_online_timeout') * 60;

            if ($from < 946684800 || $timeout <= 0 || $to - $from <= $timeout) {
                return;
            }

            DB::table(self::TABLE)->updateOrInsert(
                ['device_id' => $deviceId],
                ['offline_from' => date('Y-m-d H:i:s', $from), 'online_at' => date('Y-m-d H:i:s', $to)]
            );
        } catch (\Throwable $e) {
            Log::warning('Device connection state not saved: ' . $e->getMessage());
        }
    }

    /**
     * Online now:  online = since it came back, offline = how long the gap before that was.
     * Offline now: offline = since the last data, online = how long it was online before that.
     * null = not known (never connected, or no reconnect recorded yet).
     */
    public function summary($device): array
    {
        $isOnline = null;
        $online = $offline = null;
        $since = null;

        try {
            $lastData = $device->traccar ? strtotime((string) $device->traccar->server_time) : 0;

            if ($lastData >= 946684800) {
                $isOnline = !$device->isOffline();

                if (!$isOnline) {
                    $offline = max(0, time() - $lastData);
                }

                $row = $this->rowFor($device->id);

                if (!$isOnline) {
                    $since = $lastData;
                }

                if ($row) {
                    $cameBack = strtotime($row->online_at);

                    if ($isOnline) {
                        $since = $cameBack;
                        $online = max(0, time() - $cameBack);
                        $offline = max(0, $cameBack - strtotime($row->offline_from));
                    } elseif ($lastData >= $cameBack) {
                        $online = $lastData - $cameBack;
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Device connection state not read: ' . $e->getMessage());
        }

        return [
            'is_online'            => $isOnline,
            // unix seconds the current state (online / offline) began, so an app can keep counting by itself
            'since_stamp'          => $since,
            'online_duration_sec'  => $online,
            'online_duration'      => is_null($online) ? null : Formatter::duration()->human($online),
            'offline_duration_sec' => $offline,
            'offline_duration'     => is_null($offline) ? null : Formatter::duration()->human($offline),
        ];
    }
}
