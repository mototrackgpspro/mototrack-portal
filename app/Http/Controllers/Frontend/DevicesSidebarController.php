<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\AbstractSidebarItemsController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceGroup;
use Tobuli\Entities\User;
use Tobuli\Sensors\Types\Blocked;

/**
 * @property Device $itemModel
 */
class DevicesSidebarController extends AbstractSidebarItemsController
{
    protected string $repo = 'devices';
    protected string $viewDir = 'front::Objects';
    protected string $nextRoute = 'objects.sidebar';
    protected string $groupClass = DeviceGroup::class;

    private bool $filterAll = false;

    public function index()
    {
        $this->resolveUserFilter();

        return parent::index();
    }

    public function items()
    {
        $this->resolveUserFilter();
        $this->filterAll = true;

        return parent::items();
    }

    /**
     * MotoTrack: device counters of the list (all devices of the account, also the ones that never
     * connected). Expired and "not connected" devices count as offline, so All = Online + Offline.
     */
    public function counts()
    {
        $this->resolveUserFilter();
        $this->filterAll = true;

        // running / idle / stopped split the online ones for the map page status tiles
        $result = ['all' => 0, 'online' => 0, 'offline' => 0, 'expired' => 0, 'running' => 0, 'idle' => 0, 'stopped' => 0];

        $this->getGroupItemsQuery(0, null)->get()->each(function ($device) use (&$result) {
            $expired = $device->isExpired();

            if ($expired) {
                $result['expired']++;
            }

            $status = $device->getStatus();

            if ($expired || $status === Device::STATUS_OFFLINE || $status === Device::STATUS_BLOCKED) {
                $result['offline']++;
            } else {
                $result['online']++;

                if ($status === Device::STATUS_ONLINE) {
                    $result['running']++;
                } elseif ($status === Device::STATUS_ENGINE) {
                    $result['idle']++;
                } else {
                    $result['stopped']++;
                }
            }

            $result['all']++;
        });

        return response()->json($result);
    }

    public function groups()
    {
        $this->resolveUserFilter();

        return parent::groups();
    }

    protected function getGroups()
    {
        $groups = parent::getGroups();

        if ($this->allAccounts()) {
            $groups->setCollection($groups->getCollection()->map(function (array $group) {
                $group['next'] .= (strpos($group['next'], '?') !== false ? '&' : '?') . 'account=all';

                return $group;
            }));
        } elseif (request('user_id')) {
            $userId = request('user_id');

            $groups->setCollection($groups->getCollection()->map(function (array $group) use ($userId) {
                $group['next'] .= (strpos($group['next'], '?') !== false ? '&' : '?') . 'user_id=' . $userId;

                return $group;
            }));
        }

        return $groups;
    }

    protected function getGroupItems($groupId, $search)
    {
        $result = parent::getGroupItems($groupId, $search);

        if ($this->allAccounts())
            $result->appends(['account' => 'all']);
        elseif (request('user_id'))
            $result->appends(['user_id' => request('user_id')]);

        return $result;
    }

    /**
     * MotoTrack: the map sidebar search also finds a device by its customer - name, phone or
     * email - and by device id or customer id, besides the usual device name, IMEI, plate number, SIM.
     */
    protected function applySearch($query, $search)
    {
        $search = trim((string) $search);

        if ($search === '') {
            return $query;
        }

        $like = '%' . addcslashes($search, '%_\\') . '%';
        $isId = ctype_digit($search);

        return $query->where(function ($q) use ($search, $like, $isId) {
            // device name, IMEI, plate number, SIM number ... (Device::$searchable)
            $q->where(function ($q) use ($search) {
                $q->search($search);
            });

            if ($isId) {
                $q->orWhere('devices.id', (int) $search);
            }

            // customer attached to the device
            $q->orWhereHas('users', function ($u) use ($search, $like, $isId) {
                $u->where(function ($u) use ($search, $like, $isId) {
                    $u->where('users.phone_number', 'like', $like)
                        ->orWhere('users.alt_phone_number', 'like', $like)
                        ->orWhere('users.email', 'like', $like)
                        ->orWhere('users.username', 'like', $like)
                        ->orWhereHas('client', function ($c) use ($like) {
                            $c->where('first_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like)
                                ->orWhereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like]);
                        });

                    if ($isId) {
                        $u->orWhere('users.id', (int) $search);
                    }
                });
            });
        });
    }

    /** the logged in user switched the list to one account of the Account List */
    private bool $switched = false;

    /**
     * Admin, or a user who may see the Account List (National, Supervisor, manager ...): "All Accounts" lists the
     * devices of every account he can access (User::userAccessible).
     */
    private function allAccounts(): bool
    {
        return request('account') === 'all'
            && ! $this->switched
            && ($this->user->isAdmin() || $this->user->perm('users', 'view'));
    }

    private function resolveUserFilter()
    {
        if ( ! request('user_id'))
            return;

        if ($this->user->isAdmin()) {
            $target = User::find(request('user_id'));
        } elseif ($this->user->perm('users', 'view')) {
            // only an account he is allowed to see (National: every customer)
            $target = User::userAccessible($this->user)->where('users.id', (int) request('user_id'))->first();
        } else {
            return;
        }

        if ($target) {
            $this->user = $target;
            $this->switched = true;
        }
    }

    protected function getGroupItemsQuery($groupId, $search)
    {
        if ($this->allAccounts()) {
            $userIds = User::userAccessible($this->user)
                ->where('group_id', '!=', 1)
                ->pluck('id')
                ->all();

            $userIds[] = $this->user->id;

            // each device only once, even when it is attached to several users
            // (a join on user_device_pivot returned one row per user -> wrong group counts)
            $query = Device::query()
                ->select('devices.*')
                ->whereIn('devices.id', function ($q) use ($userIds) {
                    $q->select('device_id')->from('user_device_pivot')->whereIn('user_id', $userIds);
                })
                ->with(['traccar', 'sensors' => function (HasMany $query) {
                    $types = ['speed'];

                    if (Blocked::isEnabled()) {
                        $types[] = 'blocked';
                    }

                    $query->whereIn('type', $types);
                }]);

            if ($search) {
                $this->applySearch($query, $search);
            }

            if ($this->filterAll) {
                return $query->filter(request()->all());
            }

            // groups are the admin's own groups: a device is in a group when the admin put it there,
            // every other device is "Ungrouped"
            $adminId = $this->user->id;

            if ($groupId) {
                return $query->whereIn('devices.id', function ($q) use ($adminId, $groupId) {
                    $q->select('device_id')->from('user_device_pivot')
                        ->where('user_id', $adminId)
                        ->where('group_id', $groupId);
                });
            }

            return $query->whereNotIn('devices.id', function ($q) use ($adminId) {
                $q->select('device_id')->from('user_device_pivot')
                    ->where('user_id', $adminId)
                    ->where('group_id', '>', 0);
            });
        }

        $query = $this->user
            ->devices()
            ->with(['traccar', 'sensors' => function (HasMany $query) {
                $types = ['speed'];

                if (Blocked::isEnabled()) {
                    $types[] = 'blocked';
                }

                $query->whereIn('type', $types);
            }]);

        if ($search) {
            $this->applySearch($query, $search);
        }

        //optimization form db index
        $query->whereIn('devices.id', function($q) use ($groupId) {
            $q->select('device_id')->from('user_device_pivot')->where('user_id', $this->user->id);

            if (!$this->filterAll)
                $q->where('group_id', $groupId);

        });

        return $this->filterAll
            ? $query->filter(request()->all())
            : $query->filterGroupId($groupId);
    }
}
