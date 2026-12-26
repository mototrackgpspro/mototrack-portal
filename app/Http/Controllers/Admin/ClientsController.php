<?php namespace App\Http\Controllers\Admin;

use App\Exceptions\DeviceLimitException;
use App\Exceptions\PermissionException;
use CustomFacades\Repositories\UserRepo;
use CustomFacades\Validators\ObjectsListSettingsFormValidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\View;
use Tobuli\Entities\Company;
use Tobuli\Entities\DevicePlan;
use Tobuli\Entities\EmailTemplate;
use Tobuli\Entities\MapIcon;
use Tobuli\Entities\Region;
use Tobuli\Entities\SubRegion;
use Tobuli\Entities\User;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Helpers\Password;
use Tobuli\Importers\Geofence\GeofenceImportManager;
use Tobuli\Importers\POI\POIImportManager;
use Tobuli\Importers\Route\RouteImportManager;
use Tobuli\Reports\ReportTypesUserConfig;
use Tobuli\Services\CustomValuesService;
use Tobuli\Services\DeviceUsersService;
use Tobuli\Services\AuthManager;
use Tobuli\Repositories\BillingPlan\BillingPlanRepositoryInterface as BillingPlan;
use Tobuli\Repositories\Device\DeviceRepositoryInterface as Device;
use Tobuli\Repositories\TraccarDevice\TraccarDeviceRepositoryInterface as TraccarDevice;
use Tobuli\Services\PermissionService;
use Tobuli\Services\ScheduleService;
use Tobuli\Services\UserClientService;
use Tobuli\Services\UserCompanyService;
use Tobuli\Services\UserService;
use Tobuli\Services\EntityLoader\DevicesGroupLoader;
use Tobuli\Services\EntityLoader\DevicesLoader;
use Tobuli\Validation\ClientFormValidator;
use Validator;

class ClientsController extends BaseController
{
    /**
     * @var ClientFormValidator
     */
    private $clientFormValidator;

    private $section = 'clients';
    /**
     * @var Device
     */
    private $device;
    /**
     * @var TraccarDevice
     */
    private $traccarDevice;

    private $permissionService;

    /**
     * @var UserService
     */
    private $userService;

    private $userClientService;
    private $userCompanyService;
    private ReportTypesUserConfig $reportTypesConfig;

    /**
     * @var DeviceUsersService
     */
    private $deviceUsersService;

    /**
     * @var CustomValuesService
     */
    private $customValueService;

    /**
     * @var DevicesLoader
     */
    private $devicesLoader;

    function __construct(
        ClientFormValidator $clientFormValidator,
        Device $device,
        TraccarDevice $traccarDevice,
        PermissionService $permissionService
    ) {
        parent::__construct();

        $this->clientFormValidator = $clientFormValidator;
        $this->device = $device;
        $this->traccarDevice = $traccarDevice;
        $this->permissionService = $permissionService;

        $this->userService = new UserService();

        $this->userClientService = new UserClientService();
        $this->userCompanyService = new UserCompanyService();
        $this->reportTypesConfig = new ReportTypesUserConfig();
        $this->customValueService = new CustomValuesService();
        $this->deviceUsersService = new DeviceUsersService();
    }

    protected function afterAuth($user)
    {
        $this->devicesLoader = new DevicesGroupLoader($user);
        $this->devicesLoader->setRequestKey('objects');
    }

    public function index()
    {
        $this->checkException('users', 'view');

        $input = array_merge(['limit' => 25], request()->input());
        $sort = $input['sorting'] ?? ($this->api ? ['sort_by' => 'users.id', 'sort' => 'desc'] : ['sort_by' => 'email', 'sort' => 'asc']);

        // MotoTrack: deleted users filter - '' = current users (default), 'only' = deleted users, 'with' = both
        $deleted = (string) ($input['deleted'] ?? '');

        $items = User::userAccessible($this->user)
            ->when($deleted === 'only', function (Builder $query) { $query->onlyTrashed(); })
            ->when($deleted === 'with', function (Builder $query) { $query->withTrashed(); })
            ->withCount('subusers')
            ->withCount('devices')
            ->with('client:id,first_name,last_name')
            ->with('manager:id,email,phone_number,client_id', 'manager.client:id,first_name,last_name')
            ->with('billing_plan:id,title')
            // MotoTrack: search by name, username, email or phone (phone also as +880 / 880 / spaced)
            ->when(trim((string) ($input['search_phrase'] ?? '')) !== '', function (Builder $query) use ($input) {
                $phrase = trim((string) $input['search_phrase']);
                $digits = preg_replace('/\D+/', '', $phrase);

                $query->where(function (Builder $q) use ($phrase, $digits) {
                    $q->search($phrase)
                      ->orWhereRaw("CONCAT_WS(' ', (SELECT clients.first_name FROM clients WHERE clients.id = users.client_id), (SELECT clients.last_name FROM clients WHERE clients.id = users.client_id)) LIKE ?", ['%' . $phrase . '%']);

                    if (strlen($digits) >= 4) {
                        $tail = strlen($digits) > 10 ? substr($digits, -10) : $digits;
                        $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(%s, ''), ' ', ''), '-', ''), '+', ''), '(', ''), ')', '')";
                        $q->orWhereRaw(sprintf($clean, 'users.phone_number') . ' LIKE ?', ['%' . $tail . '%'])
                          ->orWhereRaw(sprintf($clean, 'users.alt_phone_number') . ' LIKE ?', ['%' . $tail . '%'])
                          ->orWhereRaw(sprintf($clean, 'users.username') . ' LIKE ?', ['%' . $tail . '%']);
                    }
                });
            })
            ->filter($input['filter'] ?? [])
            ->when(!empty($input['search_device']), function (Builder $query) use ($input) {
                $query->whereHas('devices', function(Builder $query) use ($input){
                    $query->where('devices.imei', 'LIKE', '%' . $input['search_device'] . '%');
                });
            })
            ->orderByRaw('users.group_id = 1 DESC') // MotoTrack: admin accounts always first
            // MotoTrack: then A to Z by the name shown in the list (client name, else phone, else email),
            // unless a column header was clicked to sort
            ->when(!$this->api && empty($input['sorting']), function (Builder $query) {
                $query->orderByRaw(
                    "LOWER(COALESCE("
                    . "(SELECT NULLIF(TRIM(CONCAT_WS(' ', clients.first_name, clients.last_name)), '') FROM clients WHERE clients.id = users.client_id), "
                    . "NULLIF(TRIM(users.phone_number), ''), users.email)) ASC"
                );
            })
            ->toPaginator($input['limit'], $sort['sort_by'], $sort['sort']);

        $section = $this->section;

        return $this->api
            ? $items
            : View::make('admin::' . ucfirst($this->section) . '.' . (Request::ajax() ? 'table' : 'index'))
                ->with(compact('items', 'input', 'section'));
    }

    public function create(BillingPlan $billingPlanRepo)
    {
        $this->checkException('users', 'create');

        $managers = UserRepo::getOtherManagers(0)
            ->load('client')
            ->mapWithKeys(fn ($u) => [$u->id => $u->getDisplayName()])
            ->prepend('-- ' . trans('admin.select') . ' --', '0')
            ->all();

        $maps = getAvailableMaps();

        $plans = [];

        if (settings('main_settings.enable_plans')) {
            $plans = $billingPlanRepo->getWhere([], 'objects', 'asc')
                ->pluck('title', 'id')
                ->prepend('-- ' . trans('admin.select') . ' --', '0')
                ->all();
        }

        $objects_limit = null;

        if ($this->user->hasDeviceLimit()) {
            $objects_limit = $this->deviceUsersService->getManagerFreeLimit($this->user);
        }

        $grouped_permissions = $this->permissionService->group(
            $this->permissionService->getByUserRole($this->user->isAdmin() ? null : $this->user)
        );

        $permission_values = $this->permissionService->getUserDefaults();

        //$devices = groupDevices($this->user->accessibleDevicesWithGroups()->get(), $this->user);
        $devices = [];
        $numeric_sensors = config('tobuli.numeric_sensors');
        $settings = UserRepo::getListViewSettings(null);
        $fields = config('tobuli.listview_fields');
        listviewTrans(null, $settings, $fields);

        $companies = Company::orderBy('name')
                ->userAccessible($this->user)
                ->pluck('name', 'id')
                ->prepend('-- ' . trans('admin.select') . ' --', '')
                ->all();

        $regions = Region::orderBy('title')
                ->pluck('title', 'id')
                ->prepend('-- ' . trans('admin.select') . ' --', '')
                ->all();

        $device_plans = $this->devicePlanOptions();
        $user_device_plans = [];

        return View::make('admin::' . ucfirst($this->section) . '.create')->with(compact(
            'managers', 'maps', 'plans', 'objects_limit', 'grouped_permissions', 'devices', 'fields',
            'settings', 'numeric_sensors', 'permission_values', 'companies', 'regions',
            'device_plans', 'user_device_plans'
        ));
    }

    public function store(BillingPlan $billingPlanRepo)
    {
        $this->checkException('users', 'store');

        $input = Request::all();
        unset($input['id']);

        $input = onlyEditables(new \Tobuli\Entities\User(), $this->user, $input);

        $input['region_id'] = !empty($input['region_id']) ? $input['region_id'] : null;
        $input['sub_region_id'] = !empty($input['sub_region_id']) ? $input['sub_region_id'] : null;
        $this->assertRegion();

        if ($this->user->hasDeviceLimit()) {
            $input['enable_devices_limit'] = 1;
        }

        if (isset($input['expiration_date'])) {
            $input['expiration_date'] = \Formatter::time()->reverse($input['expiration_date']);
            $input['subscription_expiration'] = $input['expiration_date'];
        }

        if (isset($input['role_id'])) {
            $input['group_id'] = $input['role_id'];
        }

        if (!empty($input['password_generate'])) {
            $input['password'] = $input['password_confirmation'] = Password::generate();
        }

        // Email is optional (removed from the form), phone number is required
        if (array_key_exists('email', $input) && trim((string) $input['email']) === '') {
            $input['email'] = null;
        }
        $input = $this->normalizeContactInput($input);

        $this->clientFormValidator->validate('create', $input);
        $this->assertUniqueContacts($input);
        $this->assertClientName($input, new \Tobuli\Entities\User());
        $devicePlanIds = $this->devicePlanIdsFromInput($input);
        $input = $this->validateUserType($input);
        $this->validateLoginPeriods(new \Tobuli\Entities\User(), $input);

        if (request()->input('columns', [])) {
            ObjectsListSettingsFormValidator::validate('update', request()->all(['columns']));
        }

        if ($this->user->hasDeviceLimit()) {
            $objects_limit = $this->deviceUsersService->getManagerFreeLimit($this->user);
            if ($objects_limit < $input['devices_limit']) {
                throw new ValidationException(['devices_limit' => trans('front.devices_limit_reached')]);
            }
        }

        $plan = array_key_exists('billing_plan_id', $input)
            ? $billingPlanRepo->find($input['billing_plan_id'])
            : null;

        if ( ! empty($plan)) {
            $input['devices_limit'] = $plan->objects;

            if (empty($input['subscription_expiration'])) {
                $input['subscription_expiration'] = date('Y-m-d H:i:s',
                    strtotime(date('Y-m-d H:i:s') . " + {$plan->duration_value} {$plan->duration_type}"));
            }
        }


        $this->checkDeviceLimit(null, $input);

        if (!$this->user->can('edit', new \Tobuli\Entities\User(), 'client_id')) {
            unset($input['company_id'], $input['client_id'], $input['client'], $input['company']);
        }

        if (isset($input['company'])) {
            unset($input['company_id']);
        }

        beginTransaction();

        try {
            $user = $this->userService->create($input);

            if (empty($input['email_verification'])) {
                $user->markEmailAsVerified();
            }

            $this->syncDevices($user, $input);

            // MotoTrack: a Manager gets every vehicle of his region
            $this->assignRegionDevicesToManager($user->fresh());

            // MotoTrack: the new account's expiration date is also the expiry date of its devices
            if ($fresh = $user->fresh()) {
                $fresh->applyExpirationToDevices();
            }

            if (isset($input['client'])) {
                $this->userClientService->setUser($user)->update($input['client']);
            }

            if (isset($input['company'])) {
                $this->userCompanyService->setUser($user)->update($input['company']);
            }

            if (isset($input['report_types'])) {
                $this->reportTypesConfig->store($user, $input['report_types'] ?: []);
            }

            if (empty($plan)) {
                if (array_key_exists('perms', $input)) {
                    $permissions = $this->permissionService->getByUser($user, $input['perms']);
                } else {
                    $permissions = $this->permissionService->getUserDefaults();
                }

                $this->userService->setPermissions($user, $permissions);
            }

            if (request()->input('columns', [])) {
                $user->setSettings('listview', ['columns' => array_values(request()->get('columns', []))]);
            }

            if ($this->user->can('edit', $user, 'custom_fields')) {
                $customValues = $input['custom_fields'] ?? null;
                $this->customValueService->saveCustomValues($user, $customValues);
            }

            $this->writeLoginMethods($user, $input);

            if (!is_null($devicePlanIds)) {
                $user->devicePlans()->sync($devicePlanIds);
            }

            commitTransaction();
        } catch (\Exception $e) {
            rollbackTransaction();
            throw $e;
        }

        if ( ! empty($input['account_created'])) {
            $this->notifyUser($input, 'account_created');
        }

        return Response::json($this->api ? ['status' => 1, 'item' => $user] : ['status' => 1]);
    }

    public function edit(BillingPlan $billingPlanRepo, $id = null)
    {
        $item = User::find($id);

        $this->checkException('users', 'edit', $item);

        $managers = UserRepo::getOtherManagers($item->id)
            ->load('client')
            ->mapWithKeys(fn ($u) => [$u->id => $u->getDisplayName()])
            ->prepend('-- ' . trans('admin.select') . ' --', '0')
            ->all();
        $maps = getAvailableMaps();
        $plans = [];

        if (settings('main_settings.enable_plans')) {
            $plans = $billingPlanRepo->getWhere([], 'objects', 'asc')
                ->pluck('title', 'id')
                ->prepend('-- ' . trans('admin.select') . ' --', '0')
                ->all();
        }

        $objects_limit = null;

        if ($this->user->hasDeviceLimit()) {
            $objects_limit = $this->deviceUsersService->getManagerFreeLimit($this->user, $item);
        }

        $numeric_sensors = config('tobuli.numeric_sensors');
        $settings = UserRepo::getListViewSettings($id);
        $fields = config('tobuli.listview_fields');
        listviewTrans($id, $settings, $fields);
        //$devices = groupDevices($this->user->accessibleDevicesWithGroups()->get(), $this->user);
        $devices = [];
        $grouped_permissions = $this->permissionService->group(
            $this->permissionService->getByUser($item)
        );
        $permission_values = $item->getPermissions();

        $companies = Company::orderBy('name')
            ->userAccessible($this->user)
            ->pluck('name', 'id')
            ->prepend('-- ' . trans('admin.select') . ' --', '')
            ->all();

        $regions = Region::orderBy('title')
            ->pluck('title', 'id')
            ->prepend('-- ' . trans('admin.select') . ' --', '')
            ->all();

        $sub_regions = [];
        if ($item->region_id) {
            $sub_regions = SubRegion::where('region_id', $item->region_id)
                ->orderBy('title')
                ->pluck('title', 'id')
                ->prepend('-- ' . trans('admin.select') . ' --', '')
                ->all();
        }

        $device_plans = $this->devicePlanOptions($item);
        $user_device_plans = $item->devicePlans()->pluck('device_plans.id')->all();

        return View::make('admin::' . ucfirst($this->section) . '.edit')->with(compact(
            'item', 'permission_values', 'managers', 'maps', 'plans', 'objects_limit', 'grouped_permissions',
            'devices', 'fields', 'settings', 'numeric_sensors', 'companies', 'regions', 'sub_regions',
            'device_plans', 'user_device_plans'
        ));
    }

    public function update(BillingPlan $billingPlanRepo)
    {
        $input = Request::all();
        $id = $input['id'];
        $item = \Tobuli\Entities\User::find($id);

        $this->checkException('users', 'update', $item);

        // MotoTrack: to see below whether the expiration date was changed
        $oldExpiration = $item->subscription_expiration;

        if (config('app.server') == 'demo' && $item->isGod() && ! $this->user->isGod()) {
            return Response::json(['errors' => ['id' => "Can't edit main admin account."]]);
        }

        $input = onlyEditables($item, $this->user, $input);

        $input['region_id'] = !empty($input['region_id']) ? $input['region_id'] : null;
        $input['sub_region_id'] = !empty($input['sub_region_id']) ? $input['sub_region_id'] : null;
        $this->assertRegion();

        if ($this->user->hasDeviceLimit()) {
            $input['enable_devices_limit'] = 1;
            $input['devices_limit'] = $input['devices_limit'] ?? $this->user->devices_limit;
        }

        if (!empty($input['password_generate'])) {
            $input['password'] = $input['password_confirmation'] = Password::generate();
        }

        // Email is optional (removed from the form) - keep the stored one unless it's sent explicitly
        if (array_key_exists('email', $input) && trim((string) $input['email']) === '') {
            $input['email'] = null;
        }
        $input = $this->normalizeContactInput($input);

        $this->clientFormValidator->validate('update', $input, $id);
        $this->assertUniqueContacts($input, $id);
        $this->assertClientName($input, $item);
        $devicePlanIds = $this->devicePlanIdsFromInput($input);
        $input = $this->validateUserType($input);
        $this->validateLoginPeriods($item, $input);

        if (isset($input['role_id'])) {
            $input['group_id'] = $input['role_id'];
        }

        if (empty($input['password'])) {
            unset($input['password']);
        }

        if ( ! empty($input['manager_id']) && $this->managerInfinity($item, $input['manager_id'])) {
            throw new ValidationException([
                'manager_id' => 'Managers infinity loop'
            ]);
        }

        if (!$this->user->can('edit', $item, 'client_id')) {
            unset($input['company_id'], $input['client_id'], $input['client'], $input['company']);
        }

        if (isset($input['company'])) {
            unset($input['company_id']);
        }

        beginTransaction();

        try {
            if (request()->input('columns', [])) {
                ObjectsListSettingsFormValidator::validate('update', request()->all(['columns']));
                $item->setSettings('listview', ['columns' => array_values(request()->get('columns', []))]);
            }

            if (isset($input['expiration_date'])) {
                $input['expiration_date'] = \Formatter::time()->reverse($input['expiration_date']);
                $input['subscription_expiration'] = $input['expiration_date'];
            }

            $plan = null;

            if (array_key_exists('billing_plan_id', $input)) {
                $plan = $billingPlanRepo->find($input['billing_plan_id']);

                if (!empty($plan)) {
                    $input['devices_limit'] = $plan->objects;

                    if (empty($input['subscription_expiration'])) {
                        $input['subscription_expiration'] = date('Y-m-d H:i:s',
                            strtotime(date('Y-m-d H:i:s') . " + {$plan->duration_value} {$plan->duration_type}"));
                    }
                } else {
                    $input['billing_plan_id'] = null;
                }
            }

            if (empty($plan)) {
                $input['billing_plan_id'] = null;
                $input['devices_limit'] = !isset($input['enable_devices_limit']) ? null : $input['devices_limit'];
                $input['subscription_expiration'] = !isset($input['enable_expiration_date']) ? '0000-00-00 00:00:00' : $input['expiration_date'];
            }

            if ($this->user->isManager() && $this->user->id == $item->id) {
                $input['billing_plan_id'] = $item->billing_plan_id;
                $input['devices_limit'] = $item->devices_limit;
                $input['subscription_expiration'] = $item->subscription_expiration;
            } else {
                DB::table('user_permissions')->where('user_id', '=', $item->id)->delete();
                if (array_key_exists('perms', $input)) {
                    $permissions = $this->permissionService->getByUser($item, $input['perms']);
                    $this->userService->setPermissions($item, $permissions);
                }
            }

            if ($this->user->hasDeviceLimit()) {
                $objects_limit = $this->deviceUsersService->getManagerFreeLimit($this->user, $item);

                if ($objects_limit < $input['devices_limit'] && $input['devices_limit'] > $item->devices_limit) {
                    throw new ValidationException(['devices_limit' => trans('front.devices_limit_reached')]);
                }
            }

            $this->checkDeviceLimit($item, $input);

            $this->userService->update($item, $input);

            $this->syncDevices($item, $input);

            // MotoTrack: a Manager gets every vehicle of his region (also when he was moved to another region)
            $this->assignRegionDevicesToManager($item->fresh());

            // MotoTrack: a changed account expiration date becomes the expiry date of the account's devices
            $fresh = $item->fresh();
            if ($fresh && $fresh->subscription_expiration != $oldExpiration) {
                $fresh->applyExpirationToDevices();
            }

            if (isset($input['client'])) {
                $this->userClientService->setUser($item)->update($input['client']);
            }

            if (isset($input['company'])) {
                $this->userCompanyService->setUser($item)->update($input['company']);
            }

            if (isset($input['report_types'])) {
                $this->reportTypesConfig->store($item, $input['report_types'] ?: []);
            }

            if (isset($input['forwards'])) {
                if (empty($input['forwards'])) $input['forwards'] = [];
                $item->forwards()->sync($input['forwards']);
            }

            if ($this->user->can('edit', $item, 'custom_fields')) {
                $customValues = $input['custom_fields'] ?? null;
                $this->customValueService->saveCustomValues($item, $customValues);
            }

            $this->writeLoginMethods($item, $input);

            // MotoTrack: "Disable push notifications" switch. Saved directly (not through onlyEditables / fillable).
            // Turning it on also removes the user's phone tokens, so nothing more can be pushed to his phones.
            if (Request::has('push_disabled')) {
                $pushDisabled = (bool) Request::input('push_disabled');
                DB::table('users')->where('id', $item->id)->update(['push_disabled' => $pushDisabled]);

                if ($pushDisabled) {
                    $item->fcmTokens()->delete();
                }
            }

            if (!is_null($devicePlanIds)) {
                $item->devicePlans()->sync($devicePlanIds);
            }

            commitTransaction();
        } catch (\Exception $e) {
            rollbackTransaction();
            throw $e;
        }

        if (!empty($input['password']) && !empty($input['send_account_password_changed_email'])) {
            $this->notifyUser(array_merge($input, ['email' => $input['email'] ?? $item->email]), 'account_password_changed');
        }

        return Response::json(['status' => 1]);
    }

    /**
     * Device plans for the add / edit user form: active plans, plus inactive ones the user already has.
     */
    private function devicePlanOptions(?User $user = null): array
    {
        $assigned = $user ? $user->devicePlans()->pluck('device_plans.id')->all() : [];

        return DevicePlan::query()
            ->where(function ($q) use ($assigned) {
                $q->where('active', 1);

                if ($assigned) {
                    $q->orWhereIn('id', $assigned);
                }
            })
            ->orderBy('title')
            ->get()
            ->mapWithKeys(fn ($plan) => [
                $plan->id => $plan->title . ' - ' . $plan->formatPriceDuration() . ($plan->active ? '' : ' (inactive)'),
            ])
            ->all();
    }

    /**
     * Device plans picked in the form (null = the form did not send the field, keep what the user has).
     */
    private function devicePlanIdsFromInput(array $input): ?array
    {
        if (!array_key_exists('device_plan_ids', $input)) {
            return null;
        }

        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $input['device_plan_ids']))));

        if ($ids && DevicePlan::whereIn('id', $ids)->count() !== count($ids)) {
            throw new ValidationException(['device_plan_ids' => 'One of the selected device plans does not exist.']);
        }

        return $ids;
    }

    /**
     * Trim/lowercase the email and strip spaces, dashes and brackets from the phone number.
     */
    private function normalizeContactInput(array $input): array
    {
        if (array_key_exists('email', $input)) {
            $email = strtolower(trim((string) $input['email']));
            $input['email'] = $email === '' ? null : $email;
        }

        if (isset($input['phone_number'])) {
            $input['phone_number'] = preg_replace('/[\s\-().]+/', '', trim((string) $input['phone_number']));
        }

        // MotoTrack: alternative phone number (optional) - spaces / dashes removed, +880 / 880 -> 0
        if (array_key_exists('alt_phone_number', $input)) {
            $alt = preg_replace('/[\s\-().]+/', '', trim((string) $input['alt_phone_number']));
            if (strpos($alt, '+880') === 0) {
                $alt = '0' . substr($alt, 4);
            } elseif (strpos($alt, '880') === 0 && strlen($alt) === 13) {
                $alt = '0' . substr($alt, 3);
            }
            $input['alt_phone_number'] = $alt === '' ? null : $alt;
        }

        if (array_key_exists('username', $input)) {
            $username = strtolower(trim((string) $input['username']));
            $input['username'] = $username === '' ? null : $username;
        }

        return $input;
    }

    /**
     * Block duplicate users: same email (case-insensitive) or same phone number.
     * Phones are compared on their last 10 digits, so 01711788477, +8801711788477
     * and 8801711788477 count as the same number.
     */
    private function assertUniqueContacts(array $input, $ignoreId = null): void
    {
        $errors = [];

        // MotoTrack: alternative phone number - optional, 11 digits (01XXXXXXXXX), not the same as the main one
        if (!empty($input['alt_phone_number'])) {
            if (!preg_match('/^01\d{9}$/', $input['alt_phone_number'])) {
                $errors['alt_phone_number'] = 'Alternative phone number must be 11 digits, like 01XXXXXXXXX.';
            } elseif (substr(preg_replace('/\D+/', '', (string) ($input['phone_number'] ?? '')), -10) === substr($input['alt_phone_number'], -10)) {
                $errors['alt_phone_number'] = 'Alternative phone number must be different from the phone number.';
            }
        }

        if (!empty($input['email'])) {
            $exists = User::withTrashed()
                ->whereRaw('LOWER(TRIM(email)) = ?', [$input['email']])
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists();

            if ($exists) {
                $errors['email'] = 'A user with this email already exists.';
            }
        }

        $digits = preg_replace('/\D+/', '', (string) ($input['phone_number'] ?? ''));

        if (strlen($digits) >= 6) {
            $tail = substr($digits, -10);
            $clean = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone_number, ' ', ''), '-', ''), '+', ''), '(', ''), ')', ''), '.', '')";

            $existing = User::query()
                ->whereNotNull('phone_number')
                ->where('phone_number', '!=', '')
                ->whereRaw("RIGHT($clean, ?) = ?", [strlen($tail), $tail])
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->first(['id', 'email', 'phone_number']);

            if ($existing) {
                $errors['phone_number'] = 'A user with this phone number already exists'
                    . ($existing->email ? " ({$existing->email})." : " (user #{$existing->id}).");
            }
        }

        if ($errors) {
            throw new ValidationException($errors);
        }
    }

    /**
     * First and last name (Client tab) are mandatory when the admin is allowed to edit them.
     */
    private function assertClientName(array $input, $item): void
    {
        if (!$this->user->can('edit', $item, 'client_id')) {
            return;
        }

        $errors = [];
        if (trim((string) ($input['client']['first_name'] ?? '')) === '') {
            $errors['client[first_name]'] = 'First name is required (Client tab).';
        }
        if (trim((string) ($input['client']['last_name'] ?? '')) === '') {
            $errors['client[last_name]'] = 'Last name is required (Client tab).';
        }

        if ($errors) {
            throw new ValidationException($errors);
        }
    }

    private function validateLoginPeriods($item, &$input)
    {
        if (!$this->user->can('edit', $item, 'login_periods')) {
            unset($input['login_periods']);
        }

        if (!isset($input['login_periods'])) {
            return;
        }

        if (empty($input['login_periods'])) {
            $input['login_periods'] = null;
        } else {
            $scheduleService = new ScheduleService();
            $scheduleService->validate($input['login_periods'], 'login_periods');
            $input['login_periods'] = $scheduleService->setFormSchedules($input['login_periods']);
        }
    }

    private function writeLoginMethods(\Tobuli\Entities\User $item, array $input)
    {
        if (!settings('user_login_methods.general.user_individual_config')) {
            return;
        }

        if (!isset($input['default_login_methods']) && !isset($input['login_methods'])) {
            return;
        }

        if (!empty($input['default_login_methods'])) {
            $item->loginMethods()->delete();
        } else {
            foreach ($input['login_methods'] ?? [] as $method => $enabled) {
                $item->loginMethods()->updateOrCreate(
                    ['type' => $method],
                    ['type' => $method, 'enabled' => $enabled]
                );
            }
        }
    }

    public function importPoi()
    {
        $users = User::userAccessible($this->user)->orderby('email')->get();

        $icons = MapIcon::all();

        return View::make('admin::' . ucfirst($this->section) . '.import_poi')->with(compact('users', 'icons'));
    }

    public function importPoiSet(POIImportManager $importManager)
    {
        $this->checkException('poi', 'store');

        $validator = Validator::make(request()->all(), [
            'file'       => 'required|file',
            'map_icon_id'=> 'required',
            'user_id'    => 'required|array',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }

        $file = request()->file('file');

        $users = User::userAccessible($this->user)->whereIn('id', request()->get('user_id'))->get();

        if (empty($users)) {
            return response()->json(['status' => 0]);
        }

        foreach ($users as $user) {
            $additionals = [
                'map_icon_id' => request()->get('map_icon_id'),
                'user_id'     => $user->id
            ];
            $importManager->import($file, $additionals);
        }

        return response()->json([
            'status' => 1,
            'message' => trans('front.successfully_saved'),
        ]);
    }

    public function importGeofences()
    {
        $users = User::userAccessible($this->user)->orderby('email')->get();

        return View::make('admin::' . ucfirst($this->section) . '.import_geofences')->with(compact('users'));
    }

    public function importGeofencesSet(GeofenceImportManager $importManager) {
        $this->checkException('geofences', 'store');

        $validator = Validator::make(request()->all(), [
            'user_id'    => 'required|array',
            'file'       => 'required|file',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }

        $file = request()->file('file');

        $users = User::userAccessible($this->user)->whereIn('id', request()->get('user_id'))->get();

        if (empty($users)) {
            return response()->json(['status' => 0]);
        }

        foreach ($users as $user) {
            $additionals = [
                'user_id'     => $user->id
            ];
            $importManager->import($file, $additionals);
        }

        return response()->json([
            'status' => 1,
            'message' => trans('front.successfully_saved'),
        ]);
    }

    public function importRoutes()
    {
        $users = User::userAccessible($this->user)->orderby('email')->get();

        return View::make('admin::' . ucfirst($this->section) . '.import_routes')->with(compact('users'));
    }

    public function importRoutesSet(RouteImportManager $importManager) {
        $this->checkException('routes', 'store');

        $validator = Validator::make(request()->all(), [
            'user_id'    => 'required|array',
            'file'       => 'required|file',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }

        $file = request()->file('file');

        $users = User::userAccessible($this->user)->whereIn('id', request()->get('user_id'))->get();

        if (empty($users)) {
            return response()->json(['status' => 0]);
        }

        foreach ($users as $user) {
            $additionals = [
                'user_id'     => $user->id
            ];
            $importManager->import($file, $additionals);
        }

        return response()->json([
            'status' => 1,
            'message' => trans('front.successfully_saved'),
        ]);
    }

    public function getDevices($id)
    {
        $user = User::find($id);

        $this->checkException('users', 'show', $user);

        $items = $user->devices()->with(['traccar', 'icon', 'plans', 'deviceType'])->get();

        return View::make('admin::Clients.get_devices')->with(compact('items'));
    }

    public function doDestroy()
    {
        return view('admin::' . ucfirst($this->section) . '.destroy',  ['ids' => request('id')]);
    }

    public function destroy($id = null)
    {
        $ids = Request::input('ids', $id);

        if (empty($ids)) {
            return Response::json(['status' => 1]);
        }

        if ( ! is_array($ids)) {
            $ids = [$ids];
        }

        $users = \Tobuli\Entities\User::whereIn('id', $ids)->get();

        foreach ($users as $user) {
            if ( ! $this->user->can('remove', $user)) {
                continue;
            }

            // soft delete: the row stays with `deleted_at`, the user can no longer log in (see restore below)
            $user->deleted_reason = 'admin: ' . $this->user->email;
            $user->save();
            $user->delete();
        }

        return Response::json(['status' => 1]);
    }

    /**
     * Bring a soft deleted user back. The account is active again (the user has to log in again).
     */
    public function restore($id)
    {
        $user = \Tobuli\Entities\User::onlyTrashed()->find($id);

        if (!$user) {
            return Response::json(['status' => 0, 'message' => 'Deleted user not found'], 404);
        }

        if (!$this->user->can('remove', $user)) {
            return Response::json(['status' => 0], 403);
        }

        // MotoTrack: phone, username and email must stay unique - refuse when a current user already uses one of them
        foreach (['phone_number', 'username', 'email'] as $field) {
            $value = trim((string) $user->{$field});
            if ($value === '') {
                continue;
            }
            $taken = \Tobuli\Entities\User::where($field, $value)->where('id', '!=', $user->id)->exists();
            if ($taken) {
                return Response::json([
                    'status'  => 0,
                    'message' => 'Cannot restore: another user already has this ' . str_replace('_', ' ', $field) . ' (' . $value . ').',
                ], 422);
            }
        }

        $user->restore();
        $user->deleted_reason = null;
        $user->active = 1;
        $user->save();

        return Response::json(['status' => 1]);
    }

    public function loginAs($id)
    {
        $item = User::find($id);

        $this->checkException('users', 'login_as', $item);

        return View::make('admin::Clients.login_as')->with(compact('item'));
    }

    public function loginAsAgree($id)
    {
        $item = User::find($id);

        $this->checkException('users', 'login_as', $item);

        if ( ! empty($item)) {
            session()->put('previous_user', $this->user->id);
            auth()->logout();
            auth()->loginUsingId($item->id);
        }

        return Redirect::route('home');
    }

    /**
     * MotoTrack: "Add staff" - a short form for office staff (Manager, Operator, Supervisor, Regional Head, Sales).
     * No device plans, device limit, expiry date, maps or device list: only who they are, their role,
     * their region (where it matters), a password and (for Manager / Operator / Supervisor) their permissions.
     */
    const STAFF_ROLES = [
        PermissionService::GROUP_MANAGER         => 'Manager',
        PermissionService::GROUP_OPERATOR        => 'Operator',
        PermissionService::GROUP_SUPERVISOR      => 'Supervisor',
        PermissionService::GROUP_REGIONAL_HEAD   => 'Regional Head',
        PermissionService::GROUP_SALES           => 'Sales',
        PermissionService::GROUP_NATIONAL        => 'National',
    ];

    /** Roles that work inside one region, so a region is required for them. */
    const STAFF_REGION_ROLES = [
        PermissionService::GROUP_MANAGER,
        PermissionService::GROUP_REGIONAL_HEAD,
        PermissionService::GROUP_SALES,
    ];

    /** Roles whose permissions are set here; Regional Head and Sales have fixed permissions in the staff panel. */
    const STAFF_PERM_ROLES = [
        PermissionService::GROUP_MANAGER,
        PermissionService::GROUP_OPERATOR,
        PermissionService::GROUP_SUPERVISOR,
        PermissionService::GROUP_NATIONAL,
    ];

    public function createStaff()
    {
        $this->checkException('users', 'create');
        $this->assertCanAddStaff();

        $roles = self::STAFF_ROLES;

        $regions = Region::orderBy('title')
            ->pluck('title', 'id')
            ->prepend('-- ' . trans('admin.select') . ' --', '')
            ->all();

        return View::make('admin::Clients.create_staff')->with(compact('roles', 'regions'));
    }

    public function storeStaff()
    {
        $this->checkException('users', 'store');
        $this->assertCanAddStaff();

        $in = Request::all();
        $role = (int) ($in['role_id'] ?? 0);

        if (!array_key_exists($role, self::STAFF_ROLES)) {
            throw new ValidationException(['role_id' => 'Choose a role.']);
        }

        $regionId = !empty($in['region_id']) ? (int) $in['region_id'] : null;

        if (in_array($role, self::STAFF_REGION_ROLES, true) && !$regionId) {
            throw new ValidationException(['region_id' => 'The region field is required for this role.']);
        }

        if ($regionId && !Region::where('id', $regionId)->exists()) {
            throw new ValidationException(['region_id' => 'The selected region does not exist.']);
        }

        $subRegionIds = $this->staffSubRegionIds($in, $role, $regionId);

        $input = [
            'active'                => empty($in['active']) ? 0 : 1,
            'group_id'              => $role,
            'role_id'               => $role,
            'username'              => $in['username'] ?? null,
            'phone_number'          => $in['phone_number'] ?? null,
            'email'                 => $in['email'] ?? null,
            'password'              => $in['password'] ?? null,
            'password_confirmation' => $in['password_confirmation'] ?? null,
            'region_id'             => $regionId,
            'sub_region_id'         => $subRegionIds[0] ?? null,
            'client'                => [
                'first_name' => $in['client']['first_name'] ?? null,
                'last_name'  => $in['client']['last_name'] ?? null,
            ],
            'user_type'             => 'individual',
            'available_maps'        => settings('main_settings.available_maps'),
            'account_created'       => !empty($in['account_created']) ? 1 : 0,
        ];

        $input = $this->normalizeContactInput($input);

        $this->clientFormValidator->validate('create', $input);
        $this->assertUniqueContacts($input);
        $this->assertClientName($input, new \Tobuli\Entities\User());

        beginTransaction();

        try {
            $user = $this->userService->create($input);
            $user->markEmailAsVerified();
            \Tobuli\Services\StaffSubRegions::sync($user, $subRegionIds);

            if (isset($input['client'])) {
                $this->userClientService->setUser($user)->update($input['client']);
            }

            if (in_array($role, self::STAFF_PERM_ROLES, true) && !empty($in['perms']) && is_array($in['perms'])) {
                $permissions = $this->permissionService->getByUser($user, $in['perms']);
            } else {
                $permissions = $this->permissionService->getUserDefaults();
            }

            $this->userService->setPermissions($user, $permissions);

            // a Manager gets every vehicle of his region (same as the normal Add user form)
            if ($role === PermissionService::GROUP_MANAGER) {
                $this->assignRegionDevicesToManager($user->fresh());
            }

            commitTransaction();
        } catch (\Exception $e) {
            rollbackTransaction();
            throw $e;
        }

        if (!empty($input['account_created'])) {
            $this->notifyUser($input, 'account_created');
        }

        return Response::json(['status' => 1]);
    }

    /**
     * MotoTrack: "Staff" page - every account that is not a customer (the "User" role), with search and role filter.
     * Staff roles open in the same modal as "Add staff" to be edited.
     */
    public function staffIndex()
    {
        $this->assertCanAddStaff();

        $q    = trim((string) Request::input('q', ''));
        $role = (int) Request::input('role', 0);

        $items = User::query()
            ->whereNotIn('users.group_id', [PermissionService::GROUP_ADMIN, PermissionService::GROUP_USER])   // no admins, no customers
            ->with('client:id,first_name,last_name', 'region:id,title')
            ->when($role > 0, function ($query) use ($role) {
                $query->where('users.group_id', $role);
            })
            ->when($q !== '', function ($query) use ($q) {
                $digits = preg_replace('/\D+/', '', $q);
                $query->where(function ($w) use ($q, $digits) {
                    $w->where('users.username', 'like', "%{$q}%")
                        ->orWhere('users.email', 'like', "%{$q}%")
                        ->orWhereRaw("CONCAT_WS(' ', (SELECT clients.first_name FROM clients WHERE clients.id = users.client_id), (SELECT clients.last_name FROM clients WHERE clients.id = users.client_id)) LIKE ?", ["%{$q}%"]);
                    if (strlen($digits) >= 4) {
                        $w->orWhere('users.phone_number', 'like', '%' . $digits . '%');
                    }
                });
            })
            ->orderBy('users.group_id')
            ->orderBy('users.username')
            ->paginate(25)
            ->appends(['q' => $q, 'role' => $role ?: '']);

        $roleFilter = ['' => 'All roles'];
        foreach (self::STAFF_ROLES as $id => $title) {
            $roleFilter[$id] = $title;
        }

        return View::make('admin::Clients.staff_list')->with([
            'items'      => $items,
            'q'          => $q,
            'role'       => $role,
            'roleFilter' => $roleFilter,
            'staffRoles' => self::STAFF_ROLES,
        ]);
    }

    private function findStaff($id): User
    {
        $user = User::find($id);

        if (!$user || !array_key_exists((int) $user->group_id, self::STAFF_ROLES)) {
            throw new PermissionException();
        }

        return $user;
    }

    public function editStaff($id)
    {
        $this->assertCanAddStaff();

        $item  = $this->findStaff($id);
        $roles = self::STAFF_ROLES;

        $regions = Region::orderBy('title')
            ->pluck('title', 'id')
            ->prepend('-- ' . trans('admin.select') . ' --', '')
            ->all();

        $subRegions = $item->region_id
            ? ['' => '-- ' . trans('admin.select') . ' --'] + \Tobuli\Entities\SubRegion::where('region_id', $item->region_id)->orderBy('title')->pluck('title', 'id')->all()
            : ['' => '-- ' . trans('admin.select') . ' --'];

        unset($subRegions['']);   // multiple select: no "-- Select --" row
        $selectedSubRegions = \Tobuli\Services\StaffSubRegions::ids($item);

        return View::make('admin::Clients.edit_staff')->with(compact('item', 'roles', 'regions', 'subRegions', 'selectedSubRegions'));
    }

    public function updateStaff()
    {
        $this->assertCanAddStaff();

        $in   = Request::all();
        $user = $this->findStaff($in['id'] ?? 0);
        $role = (int) ($in['role_id'] ?? 0);

        if (!array_key_exists($role, self::STAFF_ROLES)) {
            throw new ValidationException(['role_id' => 'Choose a role.']);
        }

        $oldRole  = (int) $user->group_id;
        $regionId = !empty($in['region_id']) ? (int) $in['region_id'] : null;

        if (in_array($role, self::STAFF_REGION_ROLES, true) && !$regionId) {
            throw new ValidationException(['region_id' => 'The region field is required for this role.']);
        }

        if ($regionId && !Region::where('id', $regionId)->exists()) {
            throw new ValidationException(['region_id' => 'The selected region does not exist.']);
        }

        $subRegionIds = $this->staffSubRegionIds($in, $role, $regionId);

        $input = [
            'active'                => empty($in['active']) ? 0 : 1,
            'group_id'              => $role,
            'role_id'               => $role,
            'username'              => $in['username'] ?? null,
            'phone_number'          => $in['phone_number'] ?? null,
            'email'                 => $in['email'] ?? null,
            'password'              => $in['password'] ?? null,
            'password_confirmation' => $in['password_confirmation'] ?? null,
            'region_id'             => in_array($role, self::STAFF_REGION_ROLES, true) ? $regionId : null,
            'sub_region_id'         => $subRegionIds[0] ?? null,
            'client'                => [
                'first_name' => $in['client']['first_name'] ?? null,
                'last_name'  => $in['client']['last_name'] ?? null,
            ],
            'available_maps'        => settings('main_settings.available_maps'), // only for the validator, not saved
        ];

        if (empty($input['password'])) {
            unset($input['password'], $input['password_confirmation']);
        }

        $input = $this->normalizeContactInput($input);

        $this->clientFormValidator->validate('update', $input, $user->id);
        $this->assertUniqueContacts($input, $user->id);
        $this->assertClientName($input, $user);

        $save = $input;
        unset($save['available_maps'], $save['role_id'], $save['password_confirmation']);

        beginTransaction();

        try {
            $this->userService->update($user, $save);
            \Tobuli\Services\StaffSubRegions::sync($user, $subRegionIds);

            $this->userClientService->setUser($user)->update($input['client']);

            $fresh = $user->fresh();

            if (in_array($role, self::STAFF_PERM_ROLES, true) && !empty($in['perms']) && is_array($in['perms'])) {
                $this->userService->setPermissions($fresh, $this->permissionService->getByUser($fresh, $in['perms']));
            } elseif ($role !== $oldRole && !in_array($role, self::STAFF_PERM_ROLES, true)) {
                $this->userService->setPermissions($fresh, $this->permissionService->getUserDefaults());
            }

            if ($role === PermissionService::GROUP_MANAGER) {
                $this->assignRegionDevicesToManager($fresh);
            }

            commitTransaction();
        } catch (\Exception $e) {
            rollbackTransaction();
            throw $e;
        }

        return Response::json(['status' => 1]);
    }

    private function assertCanAddStaff(): void
    {
        if (!$this->user->isAdmin()) {
            throw new PermissionException();
        }
    }

    public function getPermissionsTable(BillingPlan $billingPlanRepo)
    {
        $user = User::find(request('user_id'));
        $plan = $billingPlanRepo->find(request('id'));

        if ( ! is_null($user)) {
            $this->checkException('users', 'show', $user);
            $permissions = $this->permissionService->getByUser($user);
        } else {
            $permissions = (request()->filled('group_id')) ?
                $this->permissionService->getByGroupId(request('group_id')) :
                $this->permissionService->getByUserRole();
        }

        $is_plan_set = ( ! is_null($plan));

        $item = $is_plan_set ? $plan : $user;

        if ( ! is_null($item)) {
            $permission_values = $item->getPermissions();
        } else {
            $permission_values = (request()->filled('group_id')) ?
                $this->permissionService->getGroupDefaults(request('group_id')) :
                $this->permissionService->getUserDefaults();
        }

        return view('Admin.Clients._perms')->with([
            'permission_values'  => $permission_values,
            'plan'    => $is_plan_set,
            'grouped_permissions' => $this->permissionService->group($permissions),
        ]);
    }

    /** MotoTrack: the staff member's sub regions (several allowed), only ones of the chosen region; none for roles without a region */
    private function staffSubRegionIds(array $in, int $role, ?int $regionId): array
    {
        \Tobuli\Services\StaffSubRegions::ensureTable();   // before the transaction: creating a table ends it

        $ids = array_filter(array_map('intval', (array) ($in['sub_region_ids'] ?? $in['sub_region_id'] ?? [])));

        if (!$ids || !$regionId || !in_array($role, self::STAFF_REGION_ROLES, true)) {
            return [];
        }

        return \Tobuli\Entities\SubRegion::where('region_id', $regionId)
            ->whereIn('id', $ids)
            ->orderBy('title')
            ->pluck('id')
            ->map('intval')
            ->all();
    }

    public function getSubRegions()
    {
        $regionId = request('region_id');
        
        $subRegions = \Tobuli\Entities\SubRegion::where('region_id', $regionId)
            ->orderBy('title')
            ->pluck('title', 'id')
            ->all();
        
        return Response::json($subRegions);
    }

    private function notifyUser(array $data, string $templateName)
    {
        // Email is optional now - nothing to send to users without one
        if (empty($data['email'])) {
            return;
        }

        $template = EmailTemplate::getTemplate($templateName, $this->user);

        try {
            sendTemplateEmail($data['email'], $template, $data);
        } catch (\Exception $e) {
            throw new ValidationException(['id' => 'Failed to send notify mail. Check email settings.']);
        }
    }

    public function setStatus()
    {
        $validator = Validator::make(request()->all(), [
            'id'     => 'required_without:email',
            'email'  => 'required_without:id|email',
            'status' => 'required|in:1,0',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->messages());
        }

        if (request()->filled('id')) {
            $user = \Tobuli\Entities\User::find(request('id'));
        } else {
            $user = \Tobuli\Entities\User::where('email', request('email'))->first();
        }

        $this->checkException('users', 'edit', $user);

        $user->update(['active' => request('status')]);

        return Response::json(['status' => 1]);
    }

    public function setActiveMulti($active)
    {
        $this->data['active'] = (bool)$active;

        $validator = Validator::make($this->data, [
            'id'     => 'required|array',
            'id.*'   => 'integer',
            'active' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->messages());
        }

        \Tobuli\Entities\User::userControllable($this->user)
            ->where('id', '!=', $this->user->id)
            ->whereIn('id', $this->data['id'])
            ->update(['active' => $this->data['active']]);

        return Response::json(['status' => 1]);
    }

    public function setLoginToken(int $id)
    {
        return $this->updateLoginToken($id, function ($user) {
            $this->userService->setLoginToken($user);
        });
    }

    public function unsetLoginToken(int $id)
    {
        return $this->updateLoginToken($id, function ($user) {
            $this->userService->unsetLoginToken($user);
        });
    }

    public function updateLoginToken(int $id, \Closure $callback)
    {
        $user = \Tobuli\Entities\User::findOrFail($id);

        $this->checkException('users', 'edit', $user);

        $can = $this->user->can('edit', $user, 'login_token');

        if (!$can) {
            throw new PermissionException();
        }

        $callback($user);

        return Response::json(['status' => 1, 'login_token' => $user->login_token]);
    }

    private function managerInfinity($user, $manager_id, $managers = [])
    {
        // User cant be his own manager
        if ($manager_id == $user->id) {
            return true;
        }

        $manager = \Tobuli\Entities\User::find($manager_id);

        if ( ! $manager) {
            return false;
        }

        if ( ! $manager->manager_id) {
            return false;
        }

        // Managers infinity loop
        if (in_array($manager->id, $managers)) {
            return true;
        }

        $managers[] = $manager->id;

        return $this->managerInfinity($user, $manager->manager_id, $managers);
    }

    private function checkDeviceLimit($user, $input)
    {
        if (is_null(Arr::get($input, 'devices_limit'))) {
            return;
        }

        if ($this->api) {
            $count = empty($input['objects']) ? 0 : count($input['objects']);
        } else {
            if ($user) {
                $this->devicesLoader->setQueryStored($user->devices());
                $count = $this->devicesLoader->getQuery()->count();
            } else {
                $count = $this->devicesLoader->getSeleted()
                    ? $this->devicesLoader->getSeleted()->count()
                    : 0;
            }
        }

        if ($count && $input['devices_limit'] < $count) {
            throw new ValidationException(['devices_limit' => trans('front.devices_limit_reached')]);
        }
    }

    /**
     * MotoTrack: Region is required in the add / edit user forms. API requests may omit it (so existing API
     * integrations keep working). The posted value is checked, not the filtered input, so it works for every editor.
     */
    private function assertRegion(): void
    {
        if ($this->api) {
            return;
        }

        $regionId = Request::input('region_id');

        if (empty($regionId)) {
            throw new ValidationException(['region_id' => 'The region field is required.']);
        }

        if (!Region::where('id', $regionId)->exists()) {
            throw new ValidationException(['region_id' => 'The selected region does not exist.']);
        }
    }

    /**
     * MotoTrack: a Manager (group 3) gets every vehicle of his region (Tobuli\Services\ManagerRegionDevicesService).
     * The managers:sync-region-devices command keeps doing it every few minutes for vehicles added later.
     */
    private function assignRegionDevicesToManager($user): void
    {
        app(\Tobuli\Services\ManagerRegionDevicesService::class)->syncManager($user);
    }

    private function syncDevices($user, $input)
    {
        if ($this->api) {
            if ( isset($input['objects'])) {
                if (empty($input['objects'])) $input['objects'] = [];

                $user->devices()->sync($input['objects']);

                foreach ($input['objects'] as $device_id) {
                    $device = \Tobuli\Entities\Device::find($device_id);

                    if ($device) {
                        app(\Tobuli\Services\DeviceUsersService::class)->syncAlerts($device, $user->id);
                    }
                }
            }
        } else {
            if ($this->devicesLoader->hasSelect()) {
                $user->devices()->syncLoader($this->devicesLoader);

                $device_ids = $this->devicesLoader->getSeleted()
                    ? $this->devicesLoader->getSeleted()->pluck('id')->all()
                    : [];

                $service = app(\Tobuli\Services\DeviceUsersService::class);

                foreach ($device_ids as $device_id) {
                    $device = \Tobuli\Entities\Device::find($device_id);

                    if ($device) {
                        $service->syncAlerts($device, $user->id);
                    }
                }
            }
        }
    }

    /**
     * User type (individual / corporate): required in the add / edit user forms.
     * API requests may omit it (so existing API integrations keep working).
     */
    protected function validateUserType(array $input): array
    {
        if (array_key_exists('user_type', $input) && ($input['user_type'] === '' || is_null($input['user_type']))) {
            unset($input['user_type']);
        }

        $rule = ($this->api ? 'sometimes' : 'required') . '|in:individual,corporate';

        $validator = Validator::make($input, ['user_type' => $rule], [], ['user_type' => 'User type']);

        if ($validator->fails()) {
            throw new ValidationException($validator->messages());
        }

        return $input;
    }
}