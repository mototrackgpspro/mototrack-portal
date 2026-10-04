<?php

namespace Cmsv6;

use Illuminate\Support\Facades\Cache;
use Tobuli\Entities\Device;
use Tobuli\Entities\User;

/**
 * Links CMSV6 devices (devIdno) with MotoTrack devices (IMEI)
 * and answers "which CMSV6 devices may this user see?".
 */
class DeviceDirectory
{
    /** @var Cmsv6Client */
    protected $client;

    protected $map;

    public function __construct(Cmsv6Client $client, array $deviceMap)
    {
        $this->client = $client;
        $this->map = $deviceMap; // devIdno => imei
    }

    /**
     * All CMSV6 devices visible to the API account, cached for 10 minutes.
     * [devIdno => ['devIdno' => .., 'plate' => .., 'channels' => int, 'channel_names' => [..]]]
     */
    public function cmsDevices(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('cmsv6.devices');
        }

        return Cache::remember('cmsv6.devices', 600, function () {
            $out = [];

            foreach ($this->client->vehicles() as $v) {
                $plate = $v['nm'] ?? ($v['vehiIdno'] ?? ($v['id'] ?? ''));
                $names = array_values(array_filter(explode(',', (string) ($v['chnName'] ?? ''))));

                // Newer versions: devices under "dl"; older: flat "devIdno" on the vehicle.
                $devices = $v['dl'] ?? [];
                if (!$devices && !empty($v['devIdno'])) {
                    $devices = [['id' => $v['devIdno'], 'cc' => $v['chnCount'] ?? count($names)]];
                }

                foreach ($devices as $d) {
                    $devIdno = (string) ($d['id'] ?? $d['devIdno'] ?? '');
                    if ($devIdno === '') {
                        continue;
                    }
                    $channels = (int) ($d['cc'] ?? $d['chnCount'] ?? count($names));

                    $out[$devIdno] = [
                        'devIdno'       => $devIdno,
                        'plate'         => $plate,
                        'channels'      => max(1, $channels),
                        'channel_names' => $names,
                    ];
                }
            }

            return $out;
        });
    }

    public function imeiFor(string $devIdno): string
    {
        return $this->map[$devIdno] ?? $devIdno;
    }

    public function devIdnoFor(string $imei): string
    {
        $flip = array_flip($this->map);
        return (string) ($flip[$imei] ?? $imei);
    }

    /** devIdnos from CMSV6 that exist as MotoTrack devices. [devIdno => imei] */
    public function linkedDevices(): array
    {
        return Cache::remember('cmsv6.linked', 300, function () {
            $pairs = [];
            foreach (array_keys($this->cmsDevices()) as $devIdno) {
                $pairs[$devIdno] = $this->imeiFor($devIdno);
            }

            $existing = Device::whereIn('imei', array_values($pairs))->pluck('imei')->all();
            $existing = array_flip($existing);

            return array_filter($pairs, function ($imei) use ($existing) {
                return isset($existing[$imei]);
            });
        });
    }

    /** MotoTrack devices the user can access AND that exist in CMSV6. */
    public function devicesForUser(User $user)
    {
        $imeis = array_values($this->linkedDevices());

        return $this->scopeForUser($user)
            ->whereIn('imei', $imeis ?: ['__none__'])
            ->with('users')
            ->orderBy('name')
            ->get()
            ->map(function (Device $device) use ($user) {
                return $this->present($device, $user);
            })
            ->values();
    }

    /** One device, only if the user may access it and it is linked to CMSV6. Null otherwise. */
    public function findForUser(User $user, $deviceId): ?array
    {
        $device = $this->scopeForUser($user)->where('id', $deviceId)->first();

        if (!$device) {
            return null;
        }

        $devIdno = $this->devIdnoFor($device->imei);

        if (!isset($this->cmsDevices()[$devIdno])) {
            return null;
        }

        return $this->present($device, $user);
    }

    protected function scopeForUser(User $user)
    {
        $query = Device::query();

        if ($user->isAdmin() || $user->isSupervisor()) {
            return $query;
        }

        // Sub-query keeps the relation's own OR-conditions inside parentheses.
        $ids = $user->accessibleDevices()->getQuery()->toBase()
            ->reorder()
            ->select('devices.id');

        return $query->whereIn('id', $ids);
    }

    protected function present(Device $device, ?User $viewer = null): array
    {
        $devIdno = $this->devIdnoFor($device->imei);
        $cms = $this->cmsDevices()[$devIdno] ?? ['plate' => '', 'channels' => 1, 'channel_names' => []];

        return [
            'id'            => $device->id,
            'name'          => $device->name,
            'imei'          => $device->imei,
            'devIdno'       => $devIdno,
            'plate'         => $cms['plate'],
            'channels'      => $cms['channels'],
            'channel_names' => $cms['channel_names'],
            'plate_number'  => (string) $device->plate_number,
            'model'         => (string) $device->device_model,
            'sim'           => (string) $device->sim_number,
            'users'         => $this->usersFor($device, $viewer),
        ];
    }

    /**
     * Owners shown next to a device: only users the viewer may see
     * (same rule as the admin Devices list). MotoTrack uses the email as the user name.
     */
    protected function usersFor(Device $device, ?User $viewer): array
    {
        if (!$viewer) {
            return [];
        }

        return $device->users
            ->filter(function (User $u) use ($viewer) {
                return $viewer->can('show', $u);
            })
            ->map(function (User $u) {
                return ['name' => (string) $u->email, 'phone' => (string) $u->phone_number];
            })
            ->values()
            ->all();
    }
}
