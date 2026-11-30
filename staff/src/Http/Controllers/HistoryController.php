<?php

namespace Staff\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;
use ReflectionClass;
use Tobuli\Entities\Device;
use Tobuli\Entities\Event;

/**
 * Sales: location history and event history of the vehicles they may see.
 */
class HistoryController extends BaseController
{
    const MAX_POINTS = 5000;

    public function locations(Request $request)
    {
        $devices = $this->deviceOptions();
        [$from, $to] = $this->period($request);

        $device = null;
        $points = [];
        $truncated = false;
        $distance = 0.0;
        $maxSpeed = 0.0;

        if ($request->filled('device_id') && $this->scope->canSeeDevice($request->get('device_id'))) {
            $device = Device::with('traccar')->find($request->get('device_id'));

            if ($device && $device->traccar) {
                try {
                    $rows = $device->positions()
                        ->where('time', '>=', $this->toUtc($from))
                        ->where('time', '<=', $this->toUtc($to))
                        ->orderBy('time')
                        ->limit(self::MAX_POINTS + 1)
                        ->get(['latitude', 'longitude', 'speed', 'course', 'time']);
                } catch (\Throwable $e) {
                    \Log::error('[staff] location history failed: ' . $e->getMessage());
                    $rows = collect();
                }

                $truncated = $rows->count() > self::MAX_POINTS;
                $prev = null;

                foreach ($rows->take(self::MAX_POINTS) as $p) {
                    $lat = (float) $p->latitude;
                    $lng = (float) $p->longitude;

                    if (!$lat && !$lng) {
                        continue;
                    }

                    $speed = round((float) $p->speed, 1);
                    $maxSpeed = max($maxSpeed, $speed);

                    if ($prev) {
                        $distance += $this->km($prev[0], $prev[1], $lat, $lng);
                    }
                    $prev = [$lat, $lng];

                    $points[] = [
                        'lat'   => $lat,
                        'lng'   => $lng,
                        'speed' => $speed,
                        'time'  => self::human($p->time),
                    ];
                }
            }
        }

        return view('staff::history.locations', [
            'devices'   => $devices,
            'device'    => $device,
            'from'      => $from,
            'to'        => $to,
            'points'    => $points,
            'truncated' => $truncated,
            'distance'  => round($distance, 2),
            'maxSpeed'  => $maxSpeed,
        ]);
    }

    public function events(Request $request)
    {
        $devices = $this->deviceOptions();
        [$from, $to] = $this->period($request);
        $type = (string) $request->get('type', '');
        $types = $this->eventTypes();

        $deviceIds = $this->scope->deviceIds();
        if ($request->filled('device_id')) {
            $deviceIds = $this->scope->canSeeDevice($request->get('device_id')) ? [(int) $request->get('device_id')] : [0];
        }

        $query = Event::query()
            ->whereIn('events.device_id', $deviceIds ?: [0])
            ->where('events.time', '>=', $this->toUtc($from))
            ->where('events.time', '<=', $this->toUtc($to))
            ->orderBy('events.time', 'desc')
            ->orderBy('events.id', 'desc');

        if ($type !== '' && isset($types[$type])) {
            $query->where('events.type', $type);
        }

        // the same event is stored once per user of the vehicle: show it once
        $query->whereIn('events.id', function ($q) use ($deviceIds, $from, $to) {
            $q->from('events')
                ->selectRaw('MIN(id)')
                ->whereIn('device_id', $deviceIds ?: [0])
                ->where('time', '>=', $this->toUtc($from))
                ->where('time', '<=', $this->toUtc($to))
                ->groupBy('device_id', 'type', 'time', 'message');
        });

        $events = $query->paginate(50)->appends($request->query());
        $names = Device::whereIn('id', $events->pluck('device_id')->unique()->all() ?: [0])->pluck('name', 'id');

        $rows = [];
        foreach ($events as $event) {
            $message = '';
            try {
                $message = strip_tags((string) $event->message);
            } catch (\Throwable $e) {}

            $rows[] = [
                'time'    => self::human($event->time),
                'device'  => $names[$event->device_id] ?? ('#' . $event->device_id),
                'type'    => $types[$event->type] ?? ucwords(str_replace('_', ' ', (string) $event->type)),
                'message' => $message,
                'speed'   => round((float) $event->speed, 1),
                'lat'     => (float) $event->latitude,
                'lng'     => (float) $event->longitude,
                'address' => $event->address ?: '',
            ];
        }

        return view('staff::history.events', compact('devices', 'from', 'to', 'type', 'types', 'events', 'rows'));
    }

    /** [id => "Name (plate)"] of the vehicles this user may see. */
    private function deviceOptions(): array
    {
        return $this->scope->devicesQuery()
            ->orderBy('name')
            ->get(['devices.id', 'devices.name', 'devices.plate_number'])
            ->mapWithKeys(function ($d) {
                $label = $d->name . ($d->plate_number && $d->plate_number !== $d->name ? " ({$d->plate_number})" : '');
                return [$d->id => $label];
            })->all();
    }

    /** Period in the user's local time: default today 00:00 .. now. */
    private function period(Request $request): array
    {
        $from = $request->get('from') ?: now()->format('Y-m-d') . 'T00:00';
        $to = $request->get('to') ?: now()->format('Y-m-d') . 'T23:59';

        return [str_replace(' ', 'T', $from), str_replace(' ', 'T', $to)];
    }

    /** Local (staff timezone) "Y-m-d\TH:i" -> UTC "Y-m-d H:i:s" for the database. */
    private function toUtc(string $local): string
    {
        $local = str_replace('T', ' ', $local);
        if (strlen($local) === 16) {
            $local .= ':00';
        }

        try {
            return \Formatter::time()->reverse($local);
        } catch (\Throwable $e) {
            return Carbon::parse($local)->format('Y-m-d H:i:s');
        }
    }

    /** Event type => label, from the Event::TYPE_* constants. */
    private function eventTypes(): array
    {
        $types = [];
        foreach ((new ReflectionClass(Event::class))->getConstants() as $name => $value) {
            if (strpos($name, 'TYPE_') === 0 && is_string($value)) {
                $types[$value] = ucwords(str_replace('_', ' ', $value));
            }
        }
        asort($types);

        return $types;
    }

    private function km($lat1, $lng1, $lat2, $lng2): float
    {
        $r = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return $r * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
