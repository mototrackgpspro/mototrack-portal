<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\Alert;
use Tobuli\Entities\Geofence;

/**
 * Link a geofence directly to one vehicle from the mobile app.
 *
 * GPSWox has no device <-> geofence table: enter/exit notifications come from alerts
 * (alert_device x alert_geofence). So every link made here is stored as a small alert
 * with exactly ONE device and ONE geofence. Enter/exit events, push notifications and
 * the web alert list work exactly like a normal geofence alert.
 *
 *   GET    api/vehicle-geofences?device_id=5                              list links of a vehicle
 *   POST   api/vehicle-geofences   device_id=5&geofence_id=9&zone=out    link (or change zone)
 *   DELETE api/vehicle-geofences   device_id=5&geofence_id=9             unlink
 *
 * zone: in | out | both (default out = alert when the vehicle LEAVES its geofence)
 */
class VehicleGeofencesController extends Controller
{
    const ZONE_TYPES = [
        'in'   => 'geofence_in',
        'out'  => 'geofence_out',
        'both' => 'geofence_inout',
    ];

    public function index()
    {
        $device = $this->findDevice();
        if (!$device instanceof \Tobuli\Entities\Device) {
            return $device;
        }

        $items = [];

        foreach ($this->pairAlerts($device->id) as $row) {
            $geofence = Geofence::userAccessible($this->user)->find($row->geofence_id);

            if (!$geofence) {
                continue;
            }

            $items[] = $this->format($row->alert_id, $row->type, $row->active, $geofence);
        }

        return response()->json([
            'status'    => 1,
            'device_id' => (int) $device->id,
            'items'     => $items,
        ], 200);
    }

    public function store()
    {
        if (!$this->canManageOwnVehicle()) {
            return response()->json(['status' => 0, 'perm' => 0, 'message' => trans('front.dont_have_permission')], 403);
        }

        $data = request()->all();
        $data['zone'] = strtolower((string) ($data['zone'] ?? 'out'));

        $validator = Validator::make($data, [
            'device_id'   => 'required|integer',
            'geofence_id' => 'required|integer',
            'zone'        => 'in:in,out,both',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 0, 'errors' => $validator->errors()], 422);
        }

        $device = $this->findDevice();
        if (!$device instanceof \Tobuli\Entities\Device) {
            return $device;
        }

        $geofence = $this->findGeofence();
        if (!$geofence instanceof Geofence) {
            return $geofence;
        }

        $type = self::ZONE_TYPES[$data['zone']];
        $name = $this->alertName($geofence, $device);

        DB::beginTransaction();
        try {
            $existing = $this->pairAlerts($device->id, $geofence->id)->first();

            if ($existing) {
                // already linked: only change enter/exit and switch it on
                $alert = Alert::find($existing->alert_id);
                $alert->type   = $type;
                $alert->name   = $name;
                $alert->active = 1;
                $alert->save();
                $created = false;
            } else {
                $alert = $this->user->alerts()->create([
                    'active'        => 1,
                    'type'          => $type,
                    'name'          => $name,
                    'notifications' => [
                        'push'  => ['active' => 1],
                        'popup' => ['active' => 1, 'input' => 10],
                    ],
                ]);

                $alert->devices()->sync([$device->id]);
                $alert->geofences()->sync([$geofence->id]);
                $created = true;
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }

        return response()->json([
            'status'  => 1,
            'created' => $created,
            'item'    => $this->format($alert->id, $alert->type, $alert->active, $geofence),
        ], $created ? 201 : 200);
    }

    public function destroy()
    {
        if (!$this->canManageOwnVehicle()) {
            return response()->json(['status' => 0, 'perm' => 0, 'message' => trans('front.dont_have_permission')], 403);
        }

        $validator = Validator::make(request()->all(), [
            'device_id'   => 'required|integer',
            'geofence_id' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => 0, 'errors' => $validator->errors()], 422);
        }

        $device = $this->findDevice();
        if (!$device instanceof \Tobuli\Entities\Device) {
            return $device;
        }

        $alertIds = $this->pairAlerts($device->id, (int) request()->input('geofence_id'))->pluck('alert_id')->all();

        if (empty($alertIds)) {
            return response()->json(['status' => 0, 'message' => 'This geofence is not linked to this vehicle.'], 404);
        }

        // same as the web "delete alert" (AlertModalHelper::destroy); link rows are removed too
        DB::transaction(function () use ($alertIds) {
            DB::table('alert_device')->whereIn('alert_id', $alertIds)->delete();
            DB::table('alert_geofence')->whereIn('alert_id', $alertIds)->delete();
            $this->user->alerts()->whereIn('id', $alertIds)->delete();
        });

        return response()->json(['status' => 1, 'deleted' => count($alertIds)], 200);
    }

    /**
     * The user's geofence alerts that watch exactly this one device and exactly one geofence.
     * Only these are touched here, so alerts made on the web with several devices/geofences stay as they are.
     */
    protected function pairAlerts(int $deviceId, ?int $geofenceId = null)
    {
        $single = function ($table) {
            return DB::table($table)
                ->select('alert_id')
                ->groupBy('alert_id')
                ->havingRaw('COUNT(*) = 1');
        };

        $query = DB::table('alerts')
            ->join('alert_device', 'alert_device.alert_id', '=', 'alerts.id')
            ->join('alert_geofence', 'alert_geofence.alert_id', '=', 'alerts.id')
            ->where('alerts.user_id', $this->user->id)
            ->whereIn('alerts.type', array_values(self::ZONE_TYPES))
            ->where('alert_device.device_id', $deviceId)
            ->whereIn('alerts.id', $single('alert_device'))
            ->whereIn('alerts.id', $single('alert_geofence'))
            ->select('alerts.id as alert_id', 'alerts.type', 'alerts.active', 'alert_geofence.geofence_id')
            ->orderBy('alerts.id');

        if ($geofenceId) {
            $query->where('alert_geofence.geofence_id', $geofenceId);
        }

        return $query->get();
    }

    /**
     * Any active (non-demo) user may link/unlink geofences on THEIR OWN vehicles.
     * No "Alerts -> Edit" permission needed: findDevice() only returns the user's own devices
     * and findGeofence() only the user's own geofences, so nobody can touch someone else's data.
     */
    protected function canManageOwnVehicle(): bool
    {
        return $this->user && !$this->user->isDemo();
    }

    protected function findDevice()
    {
        $id = request()->input('device_id') ?: request()->input('vehicle_id');

        if (empty($id) || !is_numeric($id)) {
            return response()->json([
                'status' => 0,
                'errors' => ['device_id' => trans('validation.required', ['attribute' => 'device_id'])],
            ], 422);
        }

        $device = $this->user->devices()->find($id);

        return $device ?: response()->json(['status' => 0, 'message' => trans('global.not_found')], 404);
    }

    protected function findGeofence()
    {
        $geofence = Geofence::userAccessible($this->user)->find((int) request()->input('geofence_id'));

        return $geofence ?: response()->json(['status' => 0, 'message' => trans('global.not_found')], 404);
    }

    protected function alertName(Geofence $geofence, $device): string
    {
        return mb_substr($geofence->name . ' - ' . $device->name, 0, 190);
    }

    protected function format($alertId, $type, $active, Geofence $geofence): array
    {
        $zone = array_search($type, self::ZONE_TYPES, true) ?: 'both';

        return [
            'alert_id'      => (int) $alertId,
            'zone'          => $zone,
            'active'        => (bool) $active,
            'geofence_id'   => (int) $geofence->id,
            'geofence_name' => $geofence->name,
            'type'          => $geofence->type ?: Geofence::TYPE_POLYGON,
            'polygon_color' => $geofence->polygon_color,
        ];
    }
}
