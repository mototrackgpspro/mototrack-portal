<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Formatter;
use Tobuli\Entities\Event;

class NotificationsController extends Controller
{
    use CachesApiJson;

    /**
     * GET /api/notifications
     *
     * Returns the logged-in user's notifications (alert events), limited
     * strictly to devices that are attached to this user.
     *
     * Optional query params:
     *   device_id  - only this device (must belong to the user)
     *   type       - event type, e.g. overspeed, zone_in, ignition_on
     *   date_from  - Y-m-d H:i:s (user timezone)
     *   date_to    - Y-m-d H:i:s (user timezone)
     *   search     - text search in message / device name
     *   page       - default 1
     *   per_page   - default 20, max 100
     */
    public function index()
    {
        return $this->cachedJson('notifications', function () {
            return $this->buildIndex();
        });
    }

    protected function buildIndex()
    {
        $perPage = (int) request()->input('per_page', 20);
        $perPage = max(1, min($perPage ?: 20, 100));
        $page    = max(1, (int) request()->input('page', 1));

        // only the devices attached to this user
        $deviceIds = $this->user->apiDevices()->pluck('devices.id')->all();

        $deviceId = request()->input('device_id');

        if (!empty($deviceId)) {
            if (!is_numeric($deviceId) || !in_array((int) $deviceId, array_map('intval', $deviceIds), true)) {
                return response()->json([
                    'status'  => 0,
                    'message' => trans('global.not_found'),
                ], 404);
            }

            $deviceIds = [(int) $deviceId];
        }

        if (empty($deviceIds)) {
            return response()->json([
                'status'     => 1,
                'pagination' => [
                    'total'        => 0,
                    'per_page'     => $perPage,
                    'current_page' => $page,
                    'last_page'    => 1,
                ],
                'items' => [],
            ], 200);
        }

        $query = Event::with(['device', 'geofence', 'alert'])
            ->select('events.*')
            ->where('events.user_id', $this->user->id)
            ->whereIn('events.device_id', $deviceIds)
            ->whereNull('events.silent')
            ->orderBy('events.id', 'desc');

        if ($type = request()->input('type'))
            $query->where('events.type', $type);

        if ($dateFrom = request()->input('date_from'))
            $query->where('events.time', '>=', Formatter::time()->reverse($dateFrom));

        if ($dateTo = request()->input('date_to'))
            $query->where('events.time', '<=', Formatter::time()->reverse($dateTo));

        if ($search = request()->input('search'))
            $query->search($search);

        $events = $query->paginate($perPage, ['events.*'], 'page', $page);

        $items = $events->getCollection()->map(function (Event $event) {
            return [
                'id'        => $event->id,
                'type'      => $event->type,
                'title'     => $event->title,
                'message'   => $event->message,
                'detail'    => $event->detail,
                'alert_id'  => $event->alert_id,
                'alert'     => $event->alert ? $event->alert->name : null,
                'device'    => $event->device ? [
                    'id'   => $event->device->id,
                    'name' => $event->device->name,
                    'imei' => $event->device->imei,
                ] : null,
                'geofence'  => $event->geofence ? [
                    'id'   => $event->geofence->id,
                    'name' => $event->geofence->name,
                ] : null,
                'latitude'  => $event->latitude,
                'longitude' => $event->longitude,
                'speed'     => Formatter::speed()->format($event->speed),
                'address'   => $event->address,
                'time'      => Formatter::time()->convert($event->time),
                'created_at'=> Formatter::time()->convert($event->created_at),
            ];
        })->values();

        return response()->json([
            'status'     => 1,
            'pagination' => [
                'total'        => $events->total(),
                'per_page'     => $events->perPage(),
                'current_page' => $events->currentPage(),
                'last_page'    => $events->lastPage(),
            ],
            'items' => $items,
        ], 200);
    }
}
