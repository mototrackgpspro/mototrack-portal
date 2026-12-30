<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\View;
use Tobuli\Entities\Device;
use Tobuli\Services\DevicePostmortem;

/**
 * MotoTrack: admin page "Device Postmortem". Pick a device (IMEI, name, plate or SIM) and a period, and the page
 * shows from the raw positions where the device really is, the real distance (vs what reports count), parked drift,
 * points without GPS, impossible jumps, offline gaps, ignition changes and a map. CSV download of every point.
 *
 * Read only: it never changes a device or a position. Admin only (it can open any customer's device).
 * Times in the position tables are Bangladesh time (app timezone Asia/Dhaka; PositionsWriter writes them with date()),
 * so the period is used as typed, no conversion.
 */
class DevicePostmortemController extends BaseController
{
    const MAX_DAYS = 7;
    const MAX_POINTS = 100000;     // safety limit for one analysis
    const TABLE_ROWS = 5000;       // more points than this: the table shows only the problem points (CSV has all)
    const MAP_POINTS = 4000;       // the route line is thinned to about this many points

    public function index()
    {
        if (! Auth::user() || ! Auth::user()->isAdmin()) {
            abort(403);
        }

        $q = trim((string) Request::input('q', ''));
        $deviceId = (int) Request::input('device_id', 0);
        [$from, $to, $periodNote] = $this->period();

        $matches = collect();
        $device = null;
        $result = null;
        $error = null;

        if ($deviceId > 0) {
            $device = Device::with(['traccar', 'users'])->find($deviceId);
            if (! $device) {
                $error = 'Device not found.';
            }
        } elseif ($q !== '') {
            $like = '%' . $q . '%';
            $matches = Device::with('users')
                ->where(function ($w) use ($like) {
                    $w->where('imei', 'like', $like)
                        ->orWhere('name', 'like', $like)
                        ->orWhere('plate_number', 'like', $like)
                        ->orWhere('sim_number', 'like', $like);
                })
                ->orderBy('name')
                ->limit(30)
                ->get();

            if ($matches->count() === 1) {
                $device = Device::with(['traccar', 'users'])->find($matches->first()->id);
                $matches = collect();
            } elseif ($matches->isEmpty()) {
                $error = 'No device matches "' . $q . '".';
            }
        }

        if ($device) {
            try {
                $result = $this->analyse($device, $from, $to);
            } catch (\Throwable $e) {
                $error = 'Could not read this device\'s positions: ' . $e->getMessage();
            }
        }

        if ($result && Request::input('export') === 'csv') {
            return $this->csv($device, $result, $from, $to);
        }

        return View::make('Admin.DevicePostmortem.index')->with([
            'q'          => $q,
            'from'       => $from,
            'to'         => $to,
            'periodNote' => $periodNote,
            'matches'    => $matches,
            'device'     => $device,
            'result'     => $result,
            'error'      => $error,
        ]);
    }

    /** The period from the form (datetime-local inputs), default the last 24 hours, at most MAX_DAYS. */
    private function period(): array
    {
        $note = null;
        $rawFrom = trim((string) Request::input('from', ''));
        $rawTo   = trim((string) Request::input('to', ''));

        $to   = $rawTo !== '' ? strtotime($rawTo) : false;
        $from = $rawFrom !== '' ? strtotime($rawFrom) : false;

        if (! $to && ! $from) {
            $to   = time();
            $from = $to - 86400;
        } elseif (! $to) {
            $to = strtotime(date('Y-m-d 23:59:59', $from));
        } elseif (! $from) {
            $from = $to - 86400;
        }

        // If the user selected the exact same date & time on both inputs (common with datetime-local),
        // analyse that full calendar day (00:00:00 to 23:59:59) instead of jumping back to yesterday.
        if ($from === $to) {
            $day  = date('Y-m-d', $from);
            $from = strtotime($day . ' 00:00:00');
            $to   = strtotime($day . ' 23:59:59');
        } elseif ($from > $to) {
            // Keep both dates the user picked by swapping them instead of discarding their start date.
            [$from, $to] = [$to, $from];
            $note = 'Start was after end, so From and To were swapped.';
        }

        if ($to - $from > self::MAX_DAYS * 86400) {
            $from = $to - self::MAX_DAYS * 86400;
            $note = 'At most ' . self::MAX_DAYS . ' days can be checked at once; the start was moved.';
        }

        return [date('Y-m-d H:i:s', $from), date('Y-m-d H:i:s', $to), $note];
    }

    private function analyse(Device $device, string $from, string $to): array
    {
        if (! $device->traccar) {
            throw new \RuntimeException('this device has no tracker record yet (it never connected).');
        }

        $raw = $device->positions()
            ->whereBetween('time', [$from, $to])
            ->orderBy('time')
            ->orderBy('id')
            ->limit(self::MAX_POINTS + 1)
            ->toBase()
            ->get(['id', 'time', 'device_time', 'server_time', 'latitude', 'longitude', 'speed', 'valid', 'distance', 'other']);

        $truncated = $raw->count() > self::MAX_POINTS;
        if ($truncated) {
            $raw = $raw->slice(0, self::MAX_POINTS);
        }

        $points = [];
        foreach ($raw as $r) {
            $points[] = [
                'id'          => $r->id,
                'time'        => $r->time,
                'device_time' => $r->device_time,
                'server_time' => $r->server_time,
                'lat'         => $r->latitude,
                'lng'         => $r->longitude,
                'speed'       => $r->speed,
                'valid'       => (int) $r->valid > 0,
                'distance'    => $r->distance,
                'params'      => empty($r->other) ? [] : parseXMLToArray($r->other),
            ];
        }

        $analysis = DevicePostmortem::analyze($points);
        $analysis['truncated'] = $truncated;
        $analysis['tracker'] = $this->trackerInfo($device);
        $analysis['map'] = $this->mapData($analysis['rows']);

        $rows = $analysis['rows'];
        $analysis['table_problems_only'] = count($rows) > self::TABLE_ROWS;
        $analysis['table'] = $analysis['table_problems_only']
            ? array_values(array_filter($rows, function ($row) {
                return ! empty($row['flags']);
            }))
            : $rows;

        return $analysis;
    }

    /** What the tracker server holds right now: last valid GPS location and last connection. */
    private function trackerInfo(Device $device): array
    {
        $t = $device->traccar;

        return [
            'protocol'      => $t->protocol,
            'last_lat'      => $t->lastValidLatitude,
            'last_lng'      => $t->lastValidLongitude,
            'last_time'     => $t->time,
            'last_connect'  => $t->server_time,
            'speed'         => $t->speed,
            'minutes_since' => $t->server_time ? (int) floor((time() - strtotime($t->server_time)) / 60) : null,
        ];
    }

    /** Route line (GPS points, thinned) and markers for the problem points. */
    private function mapData(array $rows): array
    {
        $line = [];
        $markers = [];

        $gps = array_values(array_filter($rows, function ($row) {
            return $row['valid'] && ! in_array('zero', $row['flags'], true) && ! in_array('impossible', $row['flags'], true);
        }));
        $step = max(1, (int) ceil(count($gps) / self::MAP_POINTS));
        foreach ($gps as $i => $row) {
            if ($i % $step === 0 || $i === count($gps) - 1) {
                $line[] = [round($row['lat'], 6), round($row['lng'], 6)];
            }
        }

        foreach ($rows as $row) {
            if (in_array('zero', $row['flags'], true)) {
                continue;
            }
            foreach (['impossible', 'drift', 'no_gps'] as $kind) {
                if (in_array($kind, $row['flags'], true)) {
                    $markers[] = [
                        'lat'  => round($row['lat'], 6),
                        'lng'  => round($row['lng'], 6),
                        'kind' => $kind,
                        'time' => $row['time'],
                        'speed'=> $row['speed'],
                    ];
                    break;
                }
            }
            if (count($markers) >= 1000) {
                break;
            }
        }

        return ['line' => $line, 'markers' => $markers];
    }

    private function csv(Device $device, array $result, string $from, string $to)
    {
        $name = 'postmortem-' . preg_replace('/[^0-9A-Za-z_-]/', '', (string) $device->imei) . '-' . date('Ymd-Hi', strtotime($from)) . '.csv';

        return response()->streamDownload(function () use ($result) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['time', 'device_time', 'server_time', 'latitude', 'longitude', 'speed', 'gps_valid', 'satellites',
                'hdop', 'ignition', 'power', 'jump_m', 'gap_s', 'late_s', 'system_distance_m', 'real_distance_m', 'problems']);
            foreach ($result['rows'] as $r) {
                fputcsv($out, [$r['time'], $r['device_time'], $r['server_time'], $r['lat'], $r['lng'], $r['speed'],
                    $r['valid'] ? 1 : 0, $r['sat'], $r['hdop'], $r['ignition'], $r['power'], $r['jump_m'], $r['gap_s'],
                    $r['late_s'], $r['system_m'], $r['real_m'], implode(' ', $r['flags'])]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
