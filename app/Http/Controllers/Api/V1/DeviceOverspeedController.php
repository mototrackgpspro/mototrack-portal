<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Formatter;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\Alert;
use Tobuli\Helpers\Alerts\NotificationProvider;

/**
 * A customer's own overspeed limit for one vehicle.
 *
 * It is kept as an ordinary "overspeed" alert owned by the customer and attached to that vehicle only,
 * so the existing alert engine fires the event and sends the notifications when the vehicle goes
 * faster than the limit. The alert is marked in its data so edits here never touch alerts the customer
 * made by hand. The limit is sent and returned in the customer's own speed unit (km/h or mph).
 */
class DeviceOverspeedController extends Controller
{
    const MARKER_KEY   = 'managed_by';
    const MARKER_VALUE = 'device_overspeed';

    // sanity ceiling, in km/h
    const MAX_KMH = 400;

    public function show($deviceId)
    {
        $device = $this->findDevice($deviceId);

        if (!$device) {
            return $this->notFound();
        }

        $this->checkException('alerts', 'view');

        return $this->payload($device, $this->managedAlert($device));
    }

    public function update(Request $request, $deviceId)
    {
        $device = $this->findDevice($deviceId);

        if (!$device) {
            return $this->notFound();
        }

        $alert = $this->managedAlert($device);

        $validator = Validator::make($request->all(), [
            'limit'         => ($alert ? 'sometimes' : 'required') . '|numeric|min:1',
            'active'        => 'sometimes|boolean',
            'notifications' => 'sometimes|array',
        ]);

        if ($validator->fails()) {
            return Response::json(['status' => 0, 'errors' => $validator->errors()], 422);
        }

        if ($request->has('limit')) {
            $limitKmh = round(Formatter::speed()->reverse((float) $request->input('limit')));

            if ($limitKmh < 1 || $limitKmh > self::MAX_KMH) {
                return Response::json([
                    'status' => 0,
                    'errors' => ['limit' => ['The limit is out of range.']],
                ], 422);
            }
        }

        $notifications = null;

        if ($request->has('notifications')) {
            $result = $this->normalizeNotifications((array) $request->input('notifications'));

            if (isset($result['error'])) {
                return Response::json(['status' => 0, 'errors' => $result['error']], 422);
            }

            $notifications = $result['notifications'];
        }

        if ($alert) {
            $this->checkException('alerts', 'update', $alert);
        } else {
            $this->checkException('alerts', 'store');
        }

        beginTransaction();
        try {
            if (!$alert) {
                // new limit: push notification by default, as long as the customer's account allows it
                if ($notifications === null) {
                    $default = $this->normalizeNotifications(['push' => ['active' => 1]]);
                    $notifications = isset($default['error']) ? [] : $default['notifications'];
                }

                $alert = new Alert([
                    'name'          => 'Overspeed limit - ' . $device->name,
                    'type'          => 'overspeed',
                    'active'        => $request->has('active') ? (int) $request->boolean('active') : 1,
                    'notifications' => $notifications,
                    'overspeed'     => $request->input('limit'),
                ]);
                $alert->data = array_merge($alert->data ?? [], [self::MARKER_KEY => self::MARKER_VALUE]);

                $this->user->alerts()->save($alert);
                $alert->devices()->sync([$device->id]);
            } else {
                if ($request->has('limit')) {
                    $alert->overspeed = $request->input('limit');
                }
                if ($request->has('active')) {
                    $alert->active = (int) $request->boolean('active');
                }
                if ($notifications !== null) {
                    $alert->notifications = $notifications;
                }

                $alert->save();
            }
        } catch (\Exception $e) {
            rollbackTransaction();
            throw $e;
        }

        commitTransaction();

        return $this->payload($device, $alert->fresh());
    }

    public function destroy($deviceId)
    {
        $device = $this->findDevice($deviceId);

        if (!$device) {
            return $this->notFound();
        }

        $alert = $this->managedAlert($device);

        if (!$alert) {
            return Response::json(['status' => 0, 'message' => 'No overspeed limit is set for this device'], 404);
        }

        $this->checkException('alerts', 'remove', $alert);

        $this->user->alerts()->where('id', $alert->id)->delete();

        return Response::json(['status' => 1]);
    }

    protected function findDevice($deviceId)
    {
        return $this->user->accessibleDevices()->where('devices.id', (int) $deviceId)->first();
    }

    protected function notFound()
    {
        return Response::json(['status' => 0, 'message' => 'Device not found'], 404);
    }

    /** The overspeed alert this endpoint manages for the logged-in user on the device (or null). */
    protected function managedAlert($device): ?Alert
    {
        return $this->overspeedAlerts($device)->first(function (Alert $alert) {
            return Arr::get($alert->data ?? [], self::MARKER_KEY) === self::MARKER_VALUE;
        });
    }

    /** Every overspeed alert of the logged-in user attached to the device. */
    protected function overspeedAlerts($device)
    {
        $ids = DB::table('alert_device')->where('device_id', $device->id)->pluck('alert_id')->all();

        if (!$ids) {
            return collect();
        }

        return Alert::whereIn('id', $ids)
            ->where('user_id', $this->user->id)
            ->where('type', 'overspeed')
            ->orderBy('id')
            ->get();
    }

    protected function payload($device, ?Alert $alert)
    {
        $managedId = $alert ? $alert->id : null;

        // the customer's own alerts made elsewhere also fire, so show them as well
        $others = $this->overspeedAlerts($device)
            ->reject(function (Alert $a) use ($managedId) {
                return $a->id === $managedId;
            })
            ->map(function (Alert $a) {
                return [
                    'alert_id' => (int) $a->id,
                    'name'     => $a->name,
                    'limit'    => Formatter::speed()->format($a->getOverspeed()),
                    'active'   => (bool) $a->active,
                ];
            })->values()->all();

        return Response::json([
            'status'    => 1,
            'device'    => ['id' => (int) $device->id, 'name' => $device->name],
            'unit'      => Formatter::speed()->unit(),
            'overspeed' => $alert ? [
                'alert_id'      => (int) $alert->id,
                'limit'         => Formatter::speed()->format($alert->getOverspeed()),
                'limit_kmh'     => (float) $alert->getOverspeed(),
                'active'        => (bool) $alert->active,
                'notifications' => $alert->notifications ?: new \stdClass(),
            ] : null,
            'other_overspeed_alerts' => $others,
        ]);
    }

    /**
     * Same checks as the alert form: known notification types, enabled for this customer, valid input.
     *
     * @return array ['notifications' => [...]] or ['error' => [...]]
     */
    protected function normalizeNotifications(array $input): array
    {
        $provider = (new NotificationProvider($this->user))->clearFilters();
        $result   = [];

        foreach ($input as $name => $data) {
            $data = (array) $data;

            try {
                $notification = $provider->find((string) $name);
            } catch (\InvalidArgumentException $e) {
                return ['error' => ["notifications.$name" => 'Notification type not supported.']];
            }

            if (!$notification->isEnabled($this->user)) {
                return ['error' => ["notifications.$name.active" => trans('front.not_available')]];
            }

            $validator = $notification->validate($data);

            if ($validator->fails()) {
                return ['error' => ["notifications.$name.input" => $validator->errors()->first()]];
            }

            $result[$name] = Arr::only($data, ['active', 'input']);
        }

        return ['notifications' => $result];
    }
}
