<?php

namespace Tobuli\Services;

use App\Transformers\ApiV1\CustomerVehicleTransformer;
use Carbon\Carbon;
use Tobuli\Entities\Device;
use Tobuli\Entities\SentCommand;
use Tobuli\Entities\User;
use Tobuli\Sensors\Types\Blocked;

/**
 * Engine ON / OFF and Engine Blocked report.
 *
 * Built from the device position history:
 *  - engine state  : the device's engine sensor (Setup > engine detection); when none is set,
 *                    the "ignition" / "acc" value sent by the tracker
 *  - blocked state : the device's "Blocked" sensor (needs the Blocked plugin)
 *  - commands      : engine stop / resume commands in sent_commands
 *
 * Used by the web report (reports/engine-block) and the API (api/reports/engine-block).
 */
class EngineBlockReportService
{
    const GAP_SECONDS = 600;   // no data longer than this closes the current state (no guessing over gaps)

    /** @var User */
    protected $user;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    /**
     * @param string      $fromLocal  'Y-m-d H:i:s' in the user's time zone
     * @param string      $toLocal    'Y-m-d H:i:s' in the user's time zone
     * @param int|null    $deviceId   one vehicle, or null for all accessible vehicles
     * @param string      $search     name / plate filter
     * @param string|null $type       engine_on | engine_off | blocked | unblocked | command | null (all)
     */
    public function build(string $fromLocal, string $toLocal, $deviceId = null, string $search = '', $type = null): array
    {
        $utcFrom = \Formatter::time()->reverse($fromLocal);
        $utcTo   = \Formatter::time()->reverse($toLocal);

        $allDevices = $this->user->accessibleDevices()
            ->with(['traccar', 'sensors'])
            ->get(['devices.id', 'devices.name', 'devices.plate_number', 'devices.imei', 'devices.traccar_device_id',
                   'devices.engine_hours', 'devices.detect_engine', 'devices.active', 'devices.expiration_date'])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values();

        $devices = $allDevices;

        if ($search !== '') {
            $needle = mb_strtolower($search);
            $devices = $devices->filter(function ($d) use ($needle) {
                return mb_strpos(mb_strtolower((string) $d->name), $needle) !== false
                    || mb_strpos(mb_strtolower((string) $d->plate_number), $needle) !== false
                    || mb_strpos(mb_strtolower((string) $d->imei), $needle) !== false;
            });
        }

        if ($deviceId) {
            $devices = $devices->where('id', (int) $deviceId);
        }

        $rows = [];
        $summary = [
            'vehicles'          => $devices->count(),
            'engine_on_seconds' => 0,
            'engine_off_seconds'=> 0,
            'engine_on_count'   => 0,
            'blocked_seconds'   => 0,
            'blocked_count'     => 0,
            'commands'          => 0,
            'currently_blocked' => 0,
        ];

        foreach ($devices as $device) {
            if (CustomerVehicleTransformer::engineBlocked($device)) {
                $summary['currently_blocked']++;
            }

            if ($device->traccar) {
                $this->positionEvents($device, $utcFrom, $utcTo, $rows, $summary);
            }

            $this->commandEvents($device, $utcFrom, $utcTo, $rows, $summary);
        }

        if ($type) {
            $rows = array_values(array_filter($rows, function ($r) use ($type) { return $r['type'] === $type; }));
        }

        usort($rows, function ($a, $b) {
            return [$a['from_ts'], $a['vehicle']] <=> [$b['from_ts'], $b['vehicle']];
        });

        $summary['engine_on_time']  = $this->hms($summary['engine_on_seconds']);
        $summary['engine_off_time'] = $this->hms($summary['engine_off_seconds']);
        $summary['blocked_time']    = $this->hms($summary['blocked_seconds']);

        return [
            'devices' => $allDevices,
            'rows'    => $rows,
            'summary' => $summary,
        ];
    }

    protected function positionEvents(Device $device, string $utcFrom, string $utcTo, array &$rows, array &$summary)
    {
        $engineSensor  = $device->getEngineSensor();
        $blockedSensor = Blocked::isEnabled() ? $device->getSensorByType(Blocked::getType()) : null;

        $engine  = null;   // current segment: [state, fromTs, fromPos]
        $blocked = null;
        $prevTs  = null;
        $prevPos = null;

        try {
            $positions = $device->positions()
                ->where('time', '>=', $utcFrom)
                ->where('time', '<=', $utcTo)
                ->orderBy('time')
                ->select(['time', 'latitude', 'longitude', 'other'])
                ->cursor();

            foreach ($positions as $pos) {
                $ts    = strtotime((string) $pos->getAttributes()['time']);
                $other = (string) ($pos->getAttributes()['other'] ?? '');
                $point = ['lat' => (float) $pos->latitude, 'lng' => (float) $pos->longitude];

                // a long gap without data closes the open segments
                if ($prevTs !== null && $ts - $prevTs > self::GAP_SECONDS) {
                    $this->closeSegment($device, 'engine', $engine, $prevTs, $rows, $summary);
                    $this->closeSegment($device, 'blocked', $blocked, $prevTs, $rows, $summary);
                    $engine = $blocked = null;
                }

                $eState = $this->engineValue($engineSensor, $other);
                if ($eState !== null && (!$engine || $engine[0] !== $eState)) {
                    $this->closeSegment($device, 'engine', $engine, $ts, $rows, $summary);
                    $engine = [$eState, $ts, $point];
                }

                if ($blockedSensor) {
                    $bState = $this->sensorBool($blockedSensor, $other);
                    if ($bState !== null && (!$blocked || $blocked[0] !== $bState)) {
                        $this->closeSegment($device, 'blocked', $blocked, $ts, $rows, $summary);
                        $blocked = [$bState, $ts, $point];
                    }
                }

                $prevTs  = $ts;
                $prevPos = $point;
            }
        } catch (\Exception $e) {
            // unreadable history for this device: skip it
        }

        if ($prevTs !== null) {
            $this->closeSegment($device, 'engine', $engine, $prevTs, $rows, $summary);
            $this->closeSegment($device, 'blocked', $blocked, $prevTs, $rows, $summary);
        }
    }

    protected function closeSegment(Device $device, string $kind, $segment, int $toTs, array &$rows, array &$summary)
    {
        if (!$segment) return;

        list($state, $fromTs, $point) = $segment;
        $duration = max(0, $toTs - $fromTs);

        if ($kind === 'engine') {
            $type = $state ? 'engine_on' : 'engine_off';
            $summary[$state ? 'engine_on_seconds' : 'engine_off_seconds'] += $duration;
            if ($state) $summary['engine_on_count']++;
            $label = $state ? 'Engine ON' : 'Engine OFF';
        } else {
            $type = $state ? 'blocked' : 'unblocked';
            if ($state) {
                $summary['blocked_seconds'] += $duration;
                $summary['blocked_count']++;
            }
            $label = $state ? 'Engine Blocked' : 'Engine Unblocked';
        }

        $rows[] = $this->row($device, $type, $label, $fromTs, $toTs, $duration, $point, '');
    }

    protected function commandEvents(Device $device, string $utcFrom, string $utcTo, array &$rows, array &$summary)
    {
        if (empty($device->imei)) return;

        try {
            $commands = SentCommand::with('user:id,email')
                ->where('device_imei', $device->imei)
                ->whereBetween('created_at', [$utcFrom, $utcTo])
                ->where(function ($q) {
                    $q->whereIn('command', ['engineStop', 'engineResume'])
                      ->orWhere('command', 'like', '%engine%')
                      ->orWhere('command', 'like', '%block%');
                })
                ->orderBy('created_at')
                ->get();
        } catch (\Exception $e) {
            $commands = collect();
        }

        foreach ($commands as $c) {
            $isStop = stripos($c->command, 'stop') !== false || (stripos($c->command, 'block') !== false && stripos($c->command, 'unblock') === false);
            $ts = strtotime((string) $c->getAttributes()['created_at']);
            $summary['commands']++;

            $details = trim(($c->user ? 'By ' . $c->user->email : '') . ($c->connection ? ' · ' . strtoupper($c->connection) : '') .
                ' · ' . ((int) $c->status === 1 ? 'Sent' : 'Failed'), ' ·');

            $rows[] = $this->row($device, 'command', $isStop ? 'Block command (' . $c->command . ')' : 'Unblock command (' . $c->command . ')',
                $ts, $ts, 0, null, $details);
        }
    }

    protected function row(Device $device, string $type, string $label, int $fromTs, int $toTs, int $duration, $point, string $details): array
    {
        return [
            'device_id' => (int) $device->id,
            'vehicle'   => $device->name,
            'plate'     => $device->plate_number,
            'type'      => $type,
            'event'     => $label,
            'from'      => \Formatter::time()->convert(date('Y-m-d H:i:s', $fromTs), 'Y-m-d H:i:s'),
            'to'        => \Formatter::time()->convert(date('Y-m-d H:i:s', $toTs), 'Y-m-d H:i:s'),
            'from_ts'   => $fromTs,
            'duration'  => $duration,
            'duration_text' => $type === 'command' ? '-' : $this->hms($duration),
            'lat'       => $point ? $point['lat'] : null,
            'lng'       => $point ? $point['lng'] : null,
            'details'   => $details,
        ];
    }

    /** engine on/off from the engine sensor, or from the tracker's ignition / acc value */
    protected function engineValue($sensor, string $other)
    {
        if ($sensor) {
            $v = $this->sensorBool($sensor, $other);
            if ($v !== null) return $v;
        }

        if (preg_match('/<(ignition|acc)>\s*([^<]*)\s*</i', $other, $m)) {
            $v = strtolower(trim($m[2]));
            if (in_array($v, ['1', 'true', 'on', 'yes'], true)) return true;
            if (in_array($v, ['0', 'false', 'off', 'no'], true)) return false;
        }

        return null;
    }

    protected function sensorBool($sensor, string $other)
    {
        try {
            $v = $sensor->getValue($other, false);
        } catch (\Throwable $e) {
            return null;
        }

        if ($v === null || $v === '' || $v === '-') return null;
        if (is_bool($v)) return $v;
        if (is_numeric($v)) return (float) $v > 0;

        $s = strtolower((string) $v);
        if (in_array($s, ['1', 'true', 'on', 'yes'], true)) return true;
        if (in_array($s, ['0', 'false', 'off', 'no'], true)) return false;

        return null;
    }

    public function hms(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
