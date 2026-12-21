<?php

namespace App\ErpApi\Http;

use App\ErpApi\Support\ErpApiException;
use App\ErpApi\Support\ErpSafe;
use App\ErpApi\Support\ErpTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tobuli\Entities\Alert;
use Tobuli\Entities\Geofence;
use Tobuli\Entities\User;

/**
 * GET    /erp-api/v1/geofences[?imei=]
 * GET    /erp-api/v1/geofences/{id}
 * POST   /erp-api/v1/geofences
 * PUT    /erp-api/v1/geofences/{id}
 * DELETE /erp-api/v1/geofences/{id}
 *
 * Geofences belong to the client's MotoTrack user (the same ones the user sees on the map).
 * Which devices are watched, and for entering / leaving / both, is kept in ONE MotoTrack alert rule per geofence,
 * named "[ERP] <geofence name>" (type geofence_in / geofence_out / geofence_inout). Its events reach the ERP webhook
 * as geofence_enter / geofence_exit through erp:dispatch-alerts. Alert rules made by hand in MotoTrack are not touched.
 */
class GeofenceController extends BaseController
{
    const ALERT_PREFIX = '[ERP] ';

    const MODES = [
        'enter' => 'geofence_in',
        'exit'  => 'geofence_out',
        'both'  => 'geofence_inout',
    ];

    const MAX_POINTS = 500;
    const DEFAULT_COLOR = '#d000df';

    public function index(Request $request)
    {
        $user  = $this->client($request)->user;
        $query = Geofence::userOwned($user)->orderBy('name');

        if ($request->filled('imei')) {
            $device = $this->findDevice($request, $request->input('imei'));

            $ids = DB::table('alert_geofence')
                ->join('alerts', 'alerts.id', '=', 'alert_geofence.alert_id')
                ->join('alert_device', 'alert_device.alert_id', '=', 'alerts.id')
                ->where('alerts.user_id', $user->id)
                ->where('alert_device.device_id', $device->id)
                ->pluck('alert_geofence.geofence_id')
                ->merge(Geofence::userOwned($user)->where('device_id', $device->id)->pluck('id'))
                ->unique()->all();

            $query->whereIn('id', $ids ?: [0]);
        }

        $geofences = $query->limit(1000)->get();
        $links     = $this->erpLinks($user, $geofences->pluck('id')->all());

        $items = $geofences->map(function (Geofence $g) use ($links) {
            return $this->present($g, $links[$g->id] ?? null);
        })->values();

        return response()->json(['count' => $items->count(), 'items' => $items]);
    }

    public function show(Request $request, $id)
    {
        $user     = $this->client($request)->user;
        $geofence = $this->findGeofence($user, $id);

        return response()->json($this->present($geofence, $this->erpLinks($user, [$geofence->id])[$geofence->id] ?? null));
    }

    public function store(Request $request)
    {
        $user = $this->client($request)->user;
        $data = $this->validated($request, null);
        $this->logAs($user);

        $devices = $this->devicesFromImeis($request, $data['imeis'] ?? []);
        $mode    = $data['alert'] ?? ($devices ? 'both' : 'none');

        DB::beginTransaction();
        try {
            $geofence = new Geofence();
            $geofence->user_id = $user->id;
            $geofence->group_id = null;
            $this->fill($geofence, $data);
            $geofence->save();

            $this->syncAlert($user, $geofence, $mode, $devices);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        DB::commit();

        Log::info('ERP API geofence created', ['client' => $this->client($request)->client_id, 'geofence' => $geofence->id]);

        return response()->json($this->presentFresh($user, $geofence), 201);
    }

    public function update(Request $request, $id)
    {
        $user     = $this->client($request)->user;
        $geofence = $this->findGeofence($user, $id);
        $data     = $this->validated($request, $geofence);
        $this->logAs($user);

        $current = $this->erpLinks($user, [$geofence->id])[$geofence->id] ?? null;

        $devices = array_key_exists('imeis', $data)
            ? $this->devicesFromImeis($request, $data['imeis'])
            : ($current ? $this->devices($request)->whereIn('devices.imei', $current['imeis'])->get()->all() : []);

        $mode = $data['alert'] ?? ($current['alert'] ?? ($devices ? 'both' : 'none'));

        DB::beginTransaction();
        try {
            $this->fill($geofence, $data);
            $geofence->save();

            $this->syncAlert($user, $geofence, $mode, $devices);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        DB::commit();

        Log::info('ERP API geofence updated', ['client' => $this->client($request)->client_id, 'geofence' => $geofence->id]);

        return response()->json($this->presentFresh($user, $geofence));
    }

    public function destroy(Request $request, $id)
    {
        $user     = $this->client($request)->user;
        $geofence = $this->findGeofence($user, $id);
        $this->logAs($user);

        DB::beginTransaction();
        try {
            $this->syncAlert($user, $geofence, 'none', []);
            DB::table('alert_geofence')->where('geofence_id', $geofence->id)->delete();
            $geofence->delete();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
        DB::commit();

        Log::info('ERP API geofence deleted', ['client' => $this->client($request)->client_id, 'geofence' => (int)$id]);

        return response()->json(['deleted' => true, 'id' => (int)$id]);
    }

    // -------------------------------------------------------------------------

    /** MotoTrack's change log records the account user as the author, marked as coming from the ERP API */
    private function logAs(User $user): void
    {
        app()->instance('mototrack.change_log_causer', $user);
        app()->instance('mototrack.change_log_source', 'ERP API');
    }

    private function findGeofence(User $user, $id): Geofence
    {
        $geofence = ctype_digit((string)$id) ? Geofence::userOwned($user)->find((int)$id) : null;

        if (!$geofence) {
            throw new ErpApiException('GEOFENCE_NOT_FOUND', "No geofence with id {$id} in this account.", 404);
        }

        return $geofence;
    }

    /**
     * Body: name, type (circle|polygon), center {lat,lng} + radius (metres) for a circle, polygon [{lat,lng}, ...]
     * for a polygon, color (#rrggbb), active (bool), imeis [..], alert (enter|exit|both|none).
     * $existing = null when creating (name and shape are then required).
     */
    private function validated(Request $request, ?Geofence $existing): array
    {
        $data = [];

        if ($request->has('name') || !$existing) {
            $name = ErpSafe::text($request->input('name', ''), 'name');
            if ($name === '') {
                throw new ErpApiException('INVALID_PARAMETER', 'name is required.', 422);
            }
            $data['name'] = $name;
        }

        $type = $request->input('type', $existing ? $existing->type : null);
        if (!in_array($type, [Geofence::TYPE_CIRCLE, Geofence::TYPE_POLYGON], true)) {
            throw new ErpApiException('INVALID_PARAMETER', 'type must be circle or polygon.', 422);
        }

        $shapeSent = $request->has('type') || $request->has('center') || $request->has('radius') || $request->has('polygon');

        if (!$existing || $shapeSent) {
            $data['type'] = $type;

            if ($type === Geofence::TYPE_CIRCLE) {
                $center = $request->input('center', $existing && $existing->type === Geofence::TYPE_CIRCLE ? $existing->center : null);
                $data['center'] = $this->point($center, 'center');

                $radius = $request->input('radius', $existing && $existing->type === Geofence::TYPE_CIRCLE ? $existing->radius : null);
                if (!is_numeric($radius) || $radius < 10 || $radius > 200000) {
                    throw new ErpApiException('INVALID_PARAMETER', 'radius must be a number of metres between 10 and 200000.', 422);
                }
                $data['radius'] = round((float)$radius, 2);
            } else {
                $points = $request->input('polygon');
                if ($points === null && $existing && $existing->type === Geofence::TYPE_POLYGON) {
                    $points = json_decode($existing->coordinates, true);
                }
                if (!is_array($points) || count($points) < 3 || count($points) > self::MAX_POINTS) {
                    throw new ErpApiException('INVALID_PARAMETER', 'polygon must be a list of 3 to ' . self::MAX_POINTS . ' points {lat, lng}.', 422);
                }
                $data['polygon'] = array_values(array_map(function ($p, $i) {
                    return $this->point($p, "polygon[{$i}]");
                }, $points, array_keys($points)));
            }
        }

        if ($request->has('color')) {
            $color = (string)$request->input('color');
            if (!preg_match('/^#[0-9a-fA-F]{6}$/', $color)) {
                throw new ErpApiException('INVALID_PARAMETER', 'color must look like #ff4f01.', 422);
            }
            $data['color'] = strtolower($color);
        }

        if ($request->has('active')) {
            $data['active'] = filter_var($request->input('active'), FILTER_VALIDATE_BOOLEAN);
        }

        if ($request->has('imeis')) {
            $raw = $request->input('imeis');
            $raw = is_array($raw) ? $raw : explode(',', (string)$raw);
            $data['imeis'] = array_values(array_unique(array_filter(array_map(function ($v) {
                return is_scalar($v) ? trim((string)$v) : '';
            }, array_slice($raw, 0, 500)), 'strlen')));
        }

        if ($request->has('alert')) {
            $alert = (string)$request->input('alert');
            if ($alert !== 'none' && !isset(self::MODES[$alert])) {
                throw new ErpApiException('INVALID_PARAMETER', 'alert must be enter, exit, both or none.', 422);
            }
            $data['alert'] = $alert;
        }

        return $data;
    }

    private function point($p, string $field): array
    {
        $lat = is_array($p) ? ($p['lat'] ?? null) : null;
        $lng = is_array($p) ? ($p['lng'] ?? null) : null;

        if (!is_numeric($lat) || !is_numeric($lng) || abs($lat) > 90 || abs($lng) > 180) {
            throw new ErpApiException('INVALID_PARAMETER', "{$field} needs lat (-90..90) and lng (-180..180).", 422);
        }

        return ['lat' => round((float)$lat, 8), 'lng' => round((float)$lng, 8)];
    }

    /** @return \Tobuli\Entities\Device[] */
    private function devicesFromImeis(Request $request, array $imeis): array
    {
        $devices = [];

        foreach ($imeis as $imei) {
            $devices[] = $this->findDevice($request, $imei);   // 404 DEVICE_NOT_FOUND for a device of another account
        }

        return $devices;
    }

    private function fill(Geofence $geofence, array $data): void
    {
        if (array_key_exists('name', $data)) {
            $geofence->name = $data['name'];
        }

        if (array_key_exists('type', $data)) {
            $geofence->type = $data['type'];

            if ($data['type'] === Geofence::TYPE_CIRCLE) {
                $geofence->center  = $data['center'];
                $geofence->radius  = $data['radius'];
                $geofence->polygon = [];
            } else {
                $geofence->polygon = $data['polygon'];
                $geofence->center  = null;
                $geofence->radius  = null;
            }
        }

        if (array_key_exists('color', $data) || !$geofence->exists) {
            $geofence->polygon_color = $data['color'] ?? self::DEFAULT_COLOR;
        }

        if (array_key_exists('active', $data) || !$geofence->exists) {
            $geofence->active = $data['active'] ?? true;
        }
    }

    /**
     * The ERP's alert rule for a geofence: created, changed or removed so that it watches $devices for $mode.
     */
    private function syncAlert(User $user, Geofence $geofence, string $mode, array $devices): void
    {
        $alerts = $this->erpAlertsQuery($user, [$geofence->id])->get();
        $alert  = $alerts->shift();

        // more than one ERP rule for the same geofence: keep one
        foreach ($alerts as $extra) {
            $this->deleteAlert($extra);
        }

        if ($mode === 'none' || !$devices) {
            if ($alert) {
                $this->deleteAlert($alert);
            }

            return;
        }

        if (!$alert) {
            $alert = new Alert();
            $alert->user_id = $user->id;
        }

        $alert->type          = self::MODES[$mode];
        $alert->name          = mb_substr(self::ALERT_PREFIX . $geofence->name, 0, 255);
        $alert->active        = $geofence->active ? 1 : 0;
        $alert->notifications = $alert->notifications ?: [];
        $alert->save();

        DB::table('alert_geofence')->where('alert_id', $alert->id)->delete();
        DB::table('alert_geofence')->insert(['alert_id' => $alert->id, 'geofence_id' => $geofence->id]);

        $keep = array_map(function ($d) {
            return (int)$d->id;
        }, $devices);

        DB::table('alert_device')->where('alert_id', $alert->id)->whereNotIn('device_id', $keep)->delete();
        $have = DB::table('alert_device')->where('alert_id', $alert->id)->pluck('device_id')->map('intval')->all();

        $rows = [];
        foreach (array_diff($keep, $have) as $deviceId) {
            $rows[] = ['alert_id' => $alert->id, 'device_id' => $deviceId];
        }
        if ($rows) {
            DB::table('alert_device')->insert($rows);
        }
    }

    private function deleteAlert(Alert $alert): void
    {
        DB::table('alert_device')->where('alert_id', $alert->id)->delete();
        DB::table('alert_geofence')->where('alert_id', $alert->id)->delete();
        $alert->delete();
    }

    private function erpAlertsQuery(User $user, array $geofenceIds)
    {
        return Alert::query()
            ->where('alerts.user_id', $user->id)
            ->where('alerts.name', 'like', self::ALERT_PREFIX . '%')
            ->whereIn('alerts.type', array_values(self::MODES))
            ->whereIn('alerts.id', DB::table('alert_geofence')->whereIn('geofence_id', $geofenceIds ?: [0])->select('alert_id'))
            ->orderBy('alerts.id');
    }

    /** @return array [geofence_id => ['alert' => enter|exit|both, 'imeis' => [...]]] */
    private function erpLinks(User $user, array $geofenceIds): array
    {
        if (!$geofenceIds) {
            return [];
        }

        $modeByType = array_flip(self::MODES);
        $links = [];

        $rows = DB::table('alerts')
            ->join('alert_geofence', 'alert_geofence.alert_id', '=', 'alerts.id')
            ->leftJoin('alert_device', 'alert_device.alert_id', '=', 'alerts.id')
            ->leftJoin('devices', 'devices.id', '=', 'alert_device.device_id')
            ->where('alerts.user_id', $user->id)
            ->where('alerts.name', 'like', self::ALERT_PREFIX . '%')
            ->whereIn('alerts.type', array_values(self::MODES))
            ->whereIn('alert_geofence.geofence_id', $geofenceIds)
            ->select('alert_geofence.geofence_id', 'alerts.type', 'devices.imei')
            ->orderBy('alerts.id')
            ->get();

        foreach ($rows as $row) {
            $gid = (int)$row->geofence_id;
            $links[$gid] = $links[$gid] ?? ['alert' => $modeByType[$row->type] ?? 'none', 'imeis' => []];
            if ($row->imei !== null && !in_array($row->imei, $links[$gid]['imeis'], true)) {
                $links[$gid]['imeis'][] = $row->imei;
            }
        }

        return $links;
    }

    private function presentFresh(User $user, Geofence $geofence): array
    {
        $geofence = Geofence::find($geofence->id);

        return $this->present($geofence, $this->erpLinks($user, [$geofence->id])[$geofence->id] ?? null);
    }

    private function present(Geofence $g, ?array $link): array
    {
        $isCircle = $g->type === Geofence::TYPE_CIRCLE;
        $polygon  = [];

        if (!$isCircle) {
            foreach ((array)json_decode($g->coordinates, true) as $p) {
                if (isset($p['lat'], $p['lng'])) {
                    $polygon[] = ['lat' => (float)$p['lat'], 'lng' => (float)$p['lng']];
                }
            }
        }

        $center = $isCircle ? $g->center : null;

        return [
            'id'         => (int)$g->id,
            'name'       => $g->name,
            'type'       => $g->type ?: Geofence::TYPE_POLYGON,
            'active'     => (bool)$g->active,
            'color'      => $g->polygon_color,
            'center'     => $center ? ['lat' => (float)$center['lat'], 'lng' => (float)$center['lng']] : null,
            'radius'     => $isCircle ? (float)$g->radius : null,
            'polygon'    => $polygon,
            'alert'      => $link['alert'] ?? 'none',
            'imeis'      => $link['imeis'] ?? [],
            'created_at' => ErpTime::out($g->created_at),
            'updated_at' => ErpTime::out($g->updated_at),
        ];
    }
}
