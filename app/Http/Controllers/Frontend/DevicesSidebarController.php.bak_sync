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

    public function groups()
    {
        $this->resolveUserFilter();

        return parent::groups();
    }

    protected function getGroups()
    {
        $groups = parent::getGroups();

        if ($this->user->isAdmin() && request('account') === 'all') {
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

        if ($this->user->isAdmin() && request('account') === 'all')
            $result->appends(['account' => 'all']);
        elseif (request('user_id'))
            $result->appends(['user_id' => request('user_id')]);

        return $result;
    }

    private function resolveUserFilter()
    {
        if ( ! $this->user->isAdmin())
            return;

        if ( ! request('user_id'))
            return;

        $target = User::find(request('user_id'));

        if ($target)
            $this->user = $target;
    }

    protected function getGroupItemsQuery($groupId, $search)
    {
        if ($this->user->isAdmin() && request('account') === 'all') {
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
                $query->search($search);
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
            $query->search($search);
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
