<?php namespace App\Http\Controllers\Frontend;

use App\Exceptions\PermissionException;
use App\Http\Controllers\Controller;
use App\Transformers\Device\DeviceMapFullTransformer;
use App\Transformers\Device\DeviceMapTransformer;
use CustomFacades\ModalHelpers\DeviceModalHelper;
use CustomFacades\Repositories\DeviceRepo;
use CustomFacades\Server;
use Formatter;
use FractalTransformer;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;
use ModalHelpers\SendCommandModalHelper;
use Tobuli\Services\UserOpenGroupService;

class ObjectsController extends Controller {

    const LOAD_LIMIT = 100;

    function __construct()
    {
        parent::__construct();

        Server::setMemoryLimit(config('server.device_memory_limit'));
    }

    public function index()
    {
        $version = Config::get('tobuli.version');
        $devices = [];

        $history = [
            'start' => Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d'),
            'end' => Formatter::time()->convert(date('Y-m-d H:i:s'), 'Y-m-d'),
            'end_time' => '23:45',
        ];

        $dashboard = $this->user->getSettings('dashboard.enabled');

        $user_panel_users = null;
        $user_panel_all = null;
        $selected_user_id = null;

        // MotoTrack: Account List panel is for Admin / Staff only (never shown on customer accounts, group_id = 2)
        if ((int) $this->user->group_id !== 2 && ($this->user->isAdmin() || $this->user->perm('users', 'view'))) {
            $user_panel_users = $this->buildUserPanelTree();
            $user_panel_all = $this->userPanelAllCounts();

            $user_id = (int) request('user_id');
            if ($user_id) {
                $selected_user_id = $user_id;
            } elseif ($this->user->isAdmin()) {
                $selected_user_id = 'all';
            }
        }

        return view('front::Objects.index')
            ->with(compact('devices', 'history', 'version', 'dashboard', 'user_panel_users', 'user_panel_all', 'selected_user_id'));
    }

    public function items() {
        if ( ! $this->user->perm('devices', 'view') )
            throw new PermissionException();

        $user = $this->user;

        $allAccounts = request('account') === 'all' && ($this->user->isAdmin() || $this->user->perm('users', 'view'));

        if (request('user_id')) {
            $target = null;

            if ($this->user->isAdmin()) {
                $target = \Tobuli\Entities\User::find(request('user_id'));
            } elseif ($this->user->perm('users', 'view')) {
                // Account List of a National / Supervisor / manager: only an account he may see
                $target = \Tobuli\Entities\User::userAccessible($this->user)->where('users.id', (int) request('user_id'))->first();
            }

            if ($target)
                $user = $target;
        }

        $full   = request()->get('full');
        $cursor = request()->get('cursor');

        if ($allAccounts) {
            $userIds = \Tobuli\Entities\User::userAccessible($this->user)
                ->where('group_id', '!=', 1)
                ->pluck('id')
                ->all();

            $userIds[] = $this->user->id;

            $pagination = \Tobuli\Entities\Device::query()
                ->select('devices.*')
                ->join('user_device_pivot', 'user_device_pivot.device_id', '=', 'devices.id')
                ->whereIn('user_device_pivot.user_id', $userIds)
                ->distinct()
                ->filter(request()->all())
                ->wasConnected()
                ->when(!$full, function($query) {
                    $query->visible();
                })
                ->clearOrdersBy()
                ->when(!$cursor, function($query) {
                    $query->where('devices.id', '>', 0);
                })
                ->cursorPaginate(500);

            $pagination->getCollection()->each(function ($device) {
                $device->setRelation('pivot', $device->users()->newExistingPivot([
                    'group_id' => 0,
                    'active' => true,
                ]));
            });
        } else {
            $pagination = $user
                ->devices()
                ->filter(request()->all())
                ->wasConnected()
                ->when(!$full, function($query) {
                    $query->visible();
                })
                ->clearOrdersBy()
                //optizime first page load
                ->when(!$cursor, function($query) {
                    $query->where('devices.id', '>', 0);
                })
                ->cursorPaginate(500);
        }

        if ($allAccounts) {
            $pagination->appends(['account' => 'all']);
        }

        if ($user !== $this->user) {
            $pagination->appends(['user_id' => $user->id]);
        }

        $devices = $pagination;

        if ($full) {
            \Tobuli\Services\DeviceDistance::instance()->preloadOdometer($devices->pluck('id')->all());
        }

        $transformer = $full ? DeviceMapFullTransformer::class : DeviceMapTransformer::class;

        return response()->json(
            FractalTransformer::cursorPaginate($devices, $transformer)->toArray()
        );
    }

    public function itemsSimple() {

        $deviceCollection = $this->user->devices()
            ->search(Request::input('search_phrase'))
            ->orderBy('name', 'asc')
            ->paginate(15);

        return view('front::Objects.itemsSimple')->with(compact('deviceCollection'));
    }

    public function itemsJson() {
        $data = DeviceModalHelper::itemsJson();

        return $data;
    }

    public function changeGroupStatus()
    {
        if (isDemoUser()) {
            return;
        }

        $id = $this->data['id'];

        (new UserOpenGroupService($this->user->deviceGroups()))
            ->changeStatus($id);
    }

    public function changeAlarmStatus()
    {
        if (!array_key_exists('id', $this->data) && array_key_exists('device_id', $this->data))
            $this->data['id'] = $this->data['device_id'];
        $item = DeviceRepo::find($this->data['id']);
        if (empty($item) || (!$item->users->contains($this->user->id) && !isAdmin()))
            return ['status' => 0];

        $position = $item->positions()->orderBy('time', 'desc')->first();

        $sendCommandModalHelper = new SendCommandModalHelper();
        $sendCommandModalHelper->setData([
            'device_id' => $item->id,
            'type' => $item->alarm == 0 ? 'alarmArm' : 'alarmDisarm'
        ]);
        $result = $sendCommandModalHelper->gprsCreate();

        $alarm = $item->alarm;

        if ($result['status'] == 1) {
            $tr = TRUE;
            $times = 1;
            $val = '';
            if (isset($position)) {
                while($tr && $times < 6) {
                    $positions = $item->positions()->where('time', '>', $position->time)->orderBy('time', 'asc')->get();
                    if ($times >= 5)
                        $positions = $item->positions()->select('other')->orderBy('time', 'desc')->limit(2)->get();
                    foreach ($positions as $pos) {
                        preg_match('/<'.preg_quote('alarm', '/').'>(.*?)<\/'.preg_quote('alarm', '/').'>/s', $pos->other, $matches);
                        if (!isset($matches['1']))
                            continue;

                        $val = $matches['1'];
                        if ($val == 'lt' || $val == 'mt' || $val == 'lf') {
                            $tr = FALSE;
                            break;
                        }
                    }

                    $times++;
                    sleep(1);
                }
            }

            $status = 0;

            if (!$tr) {
                if (($item->alarm == 0 && $val == 'lt') || ($item->alarm == 1 && $val == 'mt')) {
                    $status = 1;
                    $alarm = $item->alarm == 1 ? 0 : 1;
                    DeviceRepo::update($item->id, [
                        'alarm' => $alarm
                    ]);
                }
            }

            return ['status' => $status, 'alarm' => intval($alarm), 'error' => trans('front.unexpected_error')];
        }
        else {
            return ['status' => 0, 'alarm' => intval($alarm), 'error' => isset($result['error']) ? $result['error'] : ''];
        }
    }

    public function alarmPosition()
    {
        $item = DeviceRepo::find($this->data['id']);
        if (empty($item) || (!$item->users->contains($this->user->id) && !isAdmin()))
            return response()->json(['status' => 0]);

        $sendCommandModalHelper = new SendCommandModalHelper();
        $sendCommandModalHelper->setData([
            'device_id' => $item->id,
            'type' => 'positionSingle'
        ]);
        $result = $sendCommandModalHelper->gprsCreate();

        if ($result['status'] == 1)
            return ['status' => 1];
        else
            return ['status' => 0, 'error' => isset($result['error']) ? $result['error'] : ''];
    }

    /**
     * MotoTrack: "Today Activity" of the vehicle details panel on the map (read only, cached 60 seconds).
     * Same rules as the Engine report: a step while moving is Running, a step while standing (data still coming)
     * is Idle, a gap longer than 5 minutes or no data is Stop. Engine hours = Running + Idle.
     * Distance comes from DeviceDistance (the Playback / reports km).
     */
    public function todayActivity($id)
    {
        $id = (int) $id;

        $device = $this->user->isAdmin()
            ? \Tobuli\Entities\Device::with('traccar')->find($id)
            : $this->user->accessibleDevices()->with('traccar')->where('devices.id', $id)->first();

        if ( ! $device) {
            return response()->json(['status' => 0], 404);
        }

        $today = \App\Support\ReportTime::show(date('Y-m-d H:i:s'), 'Y-m-d');
        $start = strtotime(\App\Support\ReportTime::from($today . ' 00:00:00'));
        $end   = time();

        $compute = function () use ($device, $start, $end) {
            $result = [
                'status'       => 1,
                'distance'     => 0,
                'running'      => 0,
                'idle'         => 0,
                'stop'         => 0,
                'engine_hours' => 0,
                'overspeeds'   => 0,
                'avg_speed'    => 0,
                'max_speed'    => 0,
            ];

            $running = 0;
            $idle    = 0;
            $max     = 0.0;
            $minMove = 3;
            $gapMax  = 300;   // a gap longer than 5 minutes counts as stop

            if ($device->traccar) {
                try {
                    $prev = null;

                    $rows = $device->positions()
                        ->where('valid', '>', 0)
                        ->where('time', '>=', date('Y-m-d H:i:s', $start))
                        ->where('time', '<=', date('Y-m-d H:i:s', $end))
                        ->orderBy('time')
                        ->select(['time', 'speed'])
                        ->cursor();

                    foreach ($rows as $pos) {
                        $ts    = strtotime((string) $pos->getAttributes()['time']);
                        $speed = (float) $pos->speed;
                        $max   = max($max, $speed);

                        if ($prev) {
                            $gap = $ts - $prev[0];

                            if ($gap > 0 && $gap <= $gapMax) {
                                if ($prev[1] > $minMove) {
                                    $running += $gap;
                                } else {
                                    $idle += $gap;
                                }
                            }
                        }

                        $prev = [$ts, $speed];
                    }
                } catch (\Throwable $e) {
                    // no position table yet: zero activity
                }

                try {
                    $result['distance'] = round(\Tobuli\Services\DeviceDistance::instance()->todayKm($device), 2);
                } catch (\Throwable $e) {
                    $result['distance'] = 0;
                }
            }

            try {
                $result['overspeeds'] = (int) \Tobuli\Entities\Event::where('device_id', $device->id)
                    ->where('type', \Tobuli\Entities\Event::TYPE_OVERSPEED)
                    ->where('time', '>=', date('Y-m-d H:i:s', $start))
                    ->distinct()
                    ->count('time');
            } catch (\Throwable $e) {
                $result['overspeeds'] = 0;
            }

            $period = max(0, $end - $start);

            $result['running']      = $running;
            $result['idle']         = $idle;
            $result['stop']         = max(0, $period - $running - $idle);
            $result['engine_hours'] = $running + $idle;
            $result['max_speed']    = (int) round($max);
            $result['avg_speed']    = $running > 0 ? (int) round($result['distance'] / ($running / 3600)) : 0;

            return $result;
        };

        $key = 'mt-today-activity:v1:' . $device->id . ':' . date('Y-m-d', $start) . ':' . intdiv($end, 60);

        try {
            $data = \Illuminate\Support\Facades\Cache::store('redis')->remember($key, 60, $compute);
        } catch (\Throwable $e) {
            $data = $compute();
        }

        return response()->json($data);
    }

    /**
     * MotoTrack: "All Accounts" count. Each device is counted once, even when it is attached to
     * several accounts (adding up the per-account counts counted shared devices twice).
     * Same devices as the "All Accounts" list: the accessible accounts' devices plus the viewer's own.
     */
    private function userPanelAllCounts(): array
    {
        $userIds = \Tobuli\Entities\User::userAccessible($this->user)
            ->where('group_id', '!=', 1)
            ->pluck('id')
            ->all();

        $userIds[] = $this->user->id;

        $row = DB::table('user_device_pivot')
            ->whereIn('user_id', $userIds)
            ->selectRaw('COUNT(DISTINCT device_id) AS total, COUNT(DISTINCT CASE WHEN active = 1 THEN device_id END) AS active')
            ->first();

        return [
            'active' => (int) ($row->active ?? 0),
            'total'  => (int) ($row->total ?? 0),
        ];
    }

    private function buildUserPanelTree()
    {
        $users = \Tobuli\Entities\User::userAccessible($this->user)
            ->where('group_id', '!=', 1)
            ->with('client:id,first_name,last_name')
            ->orderBy('email')
            ->get(['id', 'email', 'phone_number', 'username', 'alt_phone_number', 'manager_id', 'client_id', 'region_id', 'sub_region_id']);

        $counts = DB::table('user_device_pivot')
            ->select('user_id', DB::raw('COUNT(*) as total'), DB::raw('SUM(active) as active'))
            ->whereIn('user_id', $users->pluck('id')->all())
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        // MotoTrack: each account's vehicles [user_id => [device_id => active]]. A region or sub region counts every
        // vehicle once: a manager has copies of his region customers' vehicles, and adding up the accounts' counts
        // counted those twice (Chattogram showed 51 while it has 28 vehicles).
        $deviceMaps = [];
        DB::table('user_device_pivot')
            ->whereIn('user_id', $users->pluck('id')->all())
            ->orderBy('user_id')
            ->get(['user_id', 'device_id', 'active'])
            ->each(function ($row) use (&$deviceMaps) {
                $deviceMaps[$row->user_id][$row->device_id] = !empty($deviceMaps[$row->user_id][$row->device_id]) || (int) $row->active === 1;
            });

        $groupCounts = function (array $children) use ($deviceMaps) {
            $devices = [];
            foreach ($children as $child) {
                foreach ($child['_devices'] ?? [] as $deviceId => $isActive) {
                    $devices[$deviceId] = !empty($devices[$deviceId]) || $isActive;
                }
            }

            return [$devices, count(array_filter($devices)), count($devices)];
        };

        $bySubRegion = [];
        $byRegion    = [];
        $unassigned  = [];

        foreach ($users as $user) {
            $client = $user->client;
            $name = null;
            if ($client && trim(($client->first_name ?? '') . ' ' . ($client->last_name ?? ''))) {
                $name = trim($client->first_name . ' ' . $client->last_name);
            }

            $node = [
                'id'       => $user->id,
                'name'     => $name,
                'email'    => $user->email,
                // searched by the account list box: phone, username, alternative phone
                'search'   => trim(implode(' ', array_filter([$user->phone_number, $user->username, $user->alt_phone_number]))),
                'children' => [],
                'active'   => (int) ($counts[$user->id]->active ?? 0),
                'total'    => (int) ($counts[$user->id]->total ?? 0),
                '_devices' => $deviceMaps[$user->id] ?? [],
            ];

            if ($user->sub_region_id) {
                $bySubRegion[$user->sub_region_id][] = $node;
            } elseif ($user->region_id) {
                $byRegion[$user->region_id][] = $node;
            } else {
                $unassigned[] = $node;
            }
        }

        $regions = \Tobuli\Entities\Region::with('subRegions')->orderBy('title')->get();

        $tree = [];

        foreach ($regions as $region) {
            $regionNode = [
                'id'       => null,
                'name'     => $region->title,
                'email'    => null,
                'children' => [],
                'active'   => 0,
                'total'    => 0,
            ];

            $subRegions = $region->subRegions->sortBy('title');

            foreach ($subRegions as $subRegion) {
                $subNode = [
                    'id'       => null,
                    'name'     => $subRegion->title,
                    'email'    => null,
                    'children' => $bySubRegion[$subRegion->id] ?? [],
                    'active'   => 0,
                    'total'    => 0,
                ];

                list($subNode['_devices'], $subNode['active'], $subNode['total']) = $groupCounts($subNode['children']);

                $regionNode['children'][] = $subNode;
            }

            foreach ($byRegion[$region->id] ?? [] as $child) {
                $regionNode['children'][] = $child;
            }

            list(, $regionNode['active'], $regionNode['total']) = $groupCounts($regionNode['children']);

            $tree[] = $this->withoutDeviceMaps($regionNode);
        }

        foreach ($unassigned as $node) {
            $tree[] = $this->withoutDeviceMaps($node);
        }

        return $tree;
    }

    /** The vehicle lists were only needed for the counts: the page does not get them. */
    private function withoutDeviceMaps(array $node): array
    {
        unset($node['_devices']);

        foreach ($node['children'] as $index => $child) {
            $node['children'][$index] = $this->withoutDeviceMaps($child);
        }

        return $node;
    }
}
