<?php namespace App\Http\Controllers\Admin;

use Formatter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\View;
use Tobuli\Entities\Device;
use Tobuli\Entities\Event;
use Tobuli\Entities\User;

/**
 * MotoTrack: Alerts page - alert cards with device, time, address and a map.
 */
class AlertCenterController extends BaseController
{
    const PER_PAGE = 30;
    const STAFF    = [1, 3, 5, 6];

    public function index()
    {
        $accounts = User::query()
            ->whereNotIn('group_id', self::STAFF)
            ->with('client')
            ->withCount('devices')
            ->orderBy('email')
            ->get()
            ->map(function ($u) {
                $client = $u->client;
                $name = $client ? trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? '')) : '';

                return [
                    'id'      => $u->id,
                    'name'    => $name !== '' ? $name : ($u->email ?: $u->phone_number),
                    'phone'   => $u->phone_number,
                    'devices' => $u->devices_count,
                ];
            })->values();

        $types = Event::getTypeTitles()->map(function ($t) {
            return ['type' => $t['type'], 'title' => $t['title']];
        })->values();

        return View::make('Admin.AlertCenter.index')->with(compact('accounts', 'types'));
    }

    public function items()
    {
        $in     = Request::all();
        $offset = max(0, (int)($in['offset'] ?? 0));
        $from   = ! empty($in['from']) ? $in['from'] . ' 00:00:00' : date('Y-m-d 00:00:00', strtotime('-2 days'));
        $to     = ! empty($in['to'])   ? $in['to']   . ' 23:59:59' : date('Y-m-d 23:59:59');

        // one row per alert: the same alert is saved once for every user that has it
        $base = DB::table('events')
            ->selectRaw('MAX(events.id) as id')
            ->where('events.time', '>=', $from)
            ->where('events.time', '<=', $to)
            ->groupBy('events.device_id', 'events.type', 'events.time');

        if ( ! empty($in['type'])) {
            $base->where('events.type', $in['type']);
        }

        if ( ! empty($in['account'])) {
            $base->whereIn('events.device_id', function ($q) use ($in) {
                $q->select('device_id')->from('user_device_pivot')->where('user_id', (int)$in['account']);
            });
        }

        if ( ! empty($in['q'])) {
            $like = '%' . trim($in['q']) . '%';
            $base->whereIn('events.device_id', function ($q) use ($like) {
                $q->select('id')->from('devices')->where(function ($w) use ($like) {
                    $w->where('name', 'like', $like)
                        ->orWhere('plate_number', 'like', $like)
                        ->orWhere('imei', 'like', $like)
                        ->orWhere('sim_number', 'like', $like);
                });
            });
        }

        $rows = Event::query()
            ->select('events.*')
            ->joinSub($base, 'u', 'u.id', '=', 'events.id')
            ->with(['device', 'alert', 'geofence'])
            ->orderBy('events.time', 'desc')
            ->orderBy('events.id', 'desc')
            ->offset($offset)
            ->limit(self::PER_PAGE + 1)
            ->get();

        $more = $rows->count() > self::PER_PAGE;
        $rows = $rows->take(self::PER_PAGE);

        // customer accounts that own the devices (staff accounts are attached to everything)
        $deviceIds = $rows->pluck('device_id')->unique()->all();
        $owners = [];
        if ($deviceIds) {
            $list = DB::table('user_device_pivot')
                ->join('users', 'users.id', '=', 'user_device_pivot.user_id')
                ->whereIn('user_device_pivot.device_id', $deviceIds)
                ->whereNotIn('users.group_id', self::STAFF)
                ->get(['user_device_pivot.device_id', 'users.id', 'users.email', 'users.phone_number']);
            foreach ($list as $o) {
                $owners[$o->device_id][] = ['id' => $o->id, 'name' => $o->email ?: $o->phone_number, 'phone' => $o->phone_number];
            }
        }

        $items = $rows->map(function ($e) use ($owners) {
            $d = $e->device;

            return [
                'id'       => $e->id,
                'type'     => $e->type,
                'title'    => $e->name ?: $e->type,
                'message'  => $e->message,
                'detail'   => $e->detail,
                'alert'    => optional($e->alert)->name,
                'geofence' => optional($e->geofence)->name,
                'time'     => Formatter::time()->human($e->time),
                'ago'      => $e->time_passed,
                'lat'      => $e->latitude,
                'lng'      => $e->longitude,
                'speed'    => is_null($e->speed) ? null : Formatter::speed()->human($e->speed),
                'course'   => $e->course,
                'altitude' => $e->altitude,
                'address'  => $e->getAttributes()['address'] ?? null,
                'device'   => $d ? [
                    'id'    => $d->id,
                    'name'  => $d->name,
                    'plate' => $d->plate_number,
                    'imei'  => $d->imei,
                    'sim'   => $d->sim_number,
                    'expiry'=> ($d->expiration_date && $d->expiration_date != '0000-00-00 00:00:00') ? substr($d->expiration_date, 0, 10) : null,
                ] : null,
                'owners'   => $d ? ($owners[$d->id] ?? []) : [],
            ];
        })->values();

        return response()->json(['items' => $items, 'more' => $more, 'next' => $offset + self::PER_PAGE]);
    }

    public function address()
    {
        $lat = Request::get('lat');
        $lng = Request::get('lng');

        if ( ! is_numeric($lat) || ! is_numeric($lng)) {
            return response()->json(['address' => null]);
        }

        try {
            $address = getGeoAddress((float)$lat, (float)$lng);
        } catch (\Throwable $e) {
            $address = null;
        }

        return response()->json(['address' => $address]);
    }
}
