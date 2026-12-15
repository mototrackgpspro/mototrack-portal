<?php namespace ModalHelpers;

use App\Exceptions\DeviceLimitException;
use App\Exceptions\PermissionException;
use App\Transformers\ApiV1\DeviceFullJsonTransformer;
use App\Transformers\ApiV1\DeviceFullTransformer;
use App\Transformers\Device\DeviceMapFullTransformer;
use App\Transformers\Device\DeviceMapTransformer;
use App\Transformers\Event\EventLatestTransformer;
use Carbon\Carbon;
use CustomFacades\ModalHelpers\SensorModalHelper;
use CustomFacades\ModalHelpers\ServiceModalHelper;
use CustomFacades\Repositories\DeviceGroupRepo;
use CustomFacades\Repositories\DeviceIconRepo;
use CustomFacades\Repositories\DeviceRepo;
use CustomFacades\Repositories\DeviceSensorRepo;
use CustomFacades\Repositories\SensorGroupRepo;
use CustomFacades\Repositories\TimezoneRepo;
use CustomFacades\Repositories\UserRepo;
use CustomFacades\Repositories\DeviceCameraRepo;
use CustomFacades\Validators\DeviceConfiguratorFormValidator;
use CustomFacades\Validators\DeviceFormValidator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Tobuli\Entities\ApnConfig;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceConfig;
use Tobuli\Entities\DeviceModel;
use Tobuli\Entities\DeviceType;
use Tobuli\Entities\Event;
use Tobuli\Entities\User;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Helpers\SMS\SMSGatewayManager;
use Tobuli\Services\AlertSoundService;
use Tobuli\Services\CustomValuesService;
use Tobuli\Services\DeviceConfigService;
use Formatter;
use Tobuli\Services\DeviceSensorsService;
use Tobuli\Services\DeviceService;
use Tobuli\Services\DeviceUsersService;
use Tobuli\Services\EntityLoader\UsersLoader;
use Tobuli\Services\FractalSerializers\WithoutDataArraySerializer;
use Tobuli\Services\FractalTransformerService;

class DeviceModalHelper extends ModalHelper
{
    private $device_fuel_measurements = [];
    private $configService;
    private $customValueService;
    private $deviceService;

    /**
     * @var DeviceUsersService
     */
    private $deviceUsersService;

    /**
     * @var FractalTransformerService
     */
    private $transformerService;

    /**
     * @var UsersLoader
     */
    private $usersLoader;

    public function __construct(
        DeviceConfigService $configService,
        DeviceService $deviceService,
        CustomValuesService $customValueService,
        FractalTransformerService $transformerService
    ) {
        parent::__construct();

        $this->device_fuel_measurements = [
            [
                'id' => 1,
                'title' => trans('front.l_km'),
                'fuel_title' => trans('front.liters'),
                'distance_title' => '100 ' . strtolower(trans('front.kilometers')),
                'cost_title' => strtolower(trans('front.liter')),
            ],
            [
                'id' => 2,
                'title' => trans('front.mpg'),
                'fuel_title' => trans('front.miles'),
                'distance_title' => strtolower(trans('front.gallon')),
                'cost_title' => strtolower(trans('front.gallon')),
            ],
            [
                'id' => 3,
                'title' => trans('front.kwh_km'),
                'fuel_title' => trans('front.kwhs'),
                'distance_title' => strtolower(trans('front.kilometer')),
                'cost_title' => strtolower(trans(trans('front.kwh'))),
            ],
            [
                'id' => 4,
                'title' => trans('front.l_h'),
                'fuel_title' => trans('front.liters'),
                'distance_title' => strtolower(trans('front.hour')),
                'cost_title' => strtolower(trans('front.liter')),
            ],
            [
                'id' => 5,
                'title' => trans('front.km_l'),
                'fuel_title' => trans('front.kilometers'),
                'distance_title' => strtolower(trans('front.liter')),
                'cost_title' => strtolower(trans('front.liter')),
            ],
        ];

        $this->icons_types = [
            'arrow' => trans('front.arrow'),
            'rotating' => trans('front.rotating_icon'),
            'icon' => trans('front.icon')
        ];

        $this->device_icon_colors = [
            'green'  => trans('front.green'),
            'yellow' => trans('front.yellow'),
            'red'    => trans('front.red'),
            'blue'   => trans('front.blue'),
            'orange' => trans('front.orange'),
            'black'  => trans('front.black'),
            'gray'   => 'Gray',
        ];

        $this->fuel_detect_stop_durations = [
            60 => '1 ' . trans('front.minute_short'),
            120 => '2 ' . trans('front.minute_short'),
            180 => '3 ' . trans('front.minute_short'),
            300 => '5 ' . trans('front.minute_short'),
        ];

        $this->expiration_date_select = [
            '0000-00-00 00:00:00' => trans('front.unlimited'),
            '1' => trans('validation.attributes.expiration_date')
        ];

        $this->configService = $configService;
        $this->deviceService = $deviceService;
        $this->customValueService = $customValueService;
        $this->transformerService = $transformerService->setSerializer(WithoutDataArraySerializer::class);
        $this->deviceUsersService = new DeviceUsersService();

        $this->usersLoader = new UsersLoader($this->user);
        $this->usersLoader->setRequestKey('user_id');
    }

    public function createData() {
        $perm = request()->get('perm');

        if ($perm == null || ($perm != null && $perm != 1)) {
            if ($perm != null && $perm != 2) {
                if ($this->deviceUsersService->isLimitReached($this->user)) {
                    throw new DeviceLimitException();
                }
            }

            $this->checkException('devices', 'create');
        }

        $icons_type = $this->icons_types;
        $device_icon_colors = $this->device_icon_colors;
        $fuel_detect_sec_after_stop_options = $this->fuel_detect_stop_durations;
        $expiration_date_select = $this->expiration_date_select;
        $device_fuel_measurements = $this->device_fuel_measurements;
        $device_fuel_measurements_select = Arr::pluck($this->device_fuel_measurements, 'title', 'id');

        $device_icons = DeviceIconRepo::getMyIcons($this->user->id);
        $device_icons_grouped = $device_icons
            ->filter(function($icon) { return $icon->type != 'arrow'; })
            ->groupBy('type');

        $users = [];

        $device_groups = DeviceGroupRepo::getWhere(['user_id' => $this->user->id])
            ->pluck('title', 'id')
            ->prepend(trans('front.ungrouped'), '0')
            ->all();

        $timezones = TimezoneRepo::order()
            ->pluck('title', 'id')
            ->prepend(trans('front.default'), '0')
            ->map(function($timezone) { return str_replace('UTC ', '', $timezone); })
            ->all();

        $sensor_groups = isAdmin()
            ? SensorGroupRepo::getWhere([], 'title')
                ->pluck('title', 'id')
                ->prepend(trans('front.none'), '0')
                ->all()
            : [];

        $device_types = DeviceType::active()->get()->pluck('title', 'id')->prepend(trans('front.none'), '');
        $models = $this->getDeviceModels(new Device());

        if ($this->api) {
            $timezones = apiArray($timezones);
            $device_groups = apiArray($device_groups);
            $sensor_groups = apiArray($sensor_groups);
            $models = apiArray($models);
            $users = UserRepo::getUsers($this->user)->toArray();
        }

        $device_configs = [];
        $apn_configs = [];

        if ($this->canConfigureDevice()) {
            $device_configs = DeviceConfig::active()
                ->get()
                ->pluck('fullName', 'id');
            $apn_configs = ApnConfig::active()
                ->get()
                ->pluck('name', 'id');
        }

        // MotoTrack: add-device defaults - Concox / GT06 activation commands and the Banglalink APN
        $default_config_id = null;
        foreach ($device_configs as $id => $name) {
            if (stripos($name, 'concox') !== false || stripos($name, 'gt06') !== false) {
                $default_config_id = $id;
                break;
            }
        }
        $default_apn_id = null;
        foreach ($apn_configs as $id => $name) {
            if (stripos($name, 'banglalink') !== false) {
                $default_apn_id = $id;
                break;
            }
        }

        return compact('device_groups', 'sensor_groups',
            'device_fuel_measurements', 'device_icons', 'users', 'timezones',
            'expiration_date_select', 'device_fuel_measurements_select',
            'icons_type', 'device_icons_grouped', 'device_icon_colors',
            'device_configs', 'apn_configs', 'default_config_id', 'default_apn_id', 'device_types', 'fuel_detect_sec_after_stop_options',
            'models'
        ) + ['device_plans' => $this->devicePlanOptions()];
    }

    /**
     * MotoTrack: web device form rules.
     *  - IMEI: exactly 15 digits (spaces removed).
     *  - SIM number: exactly 11 digits, starting with 01 (spaces / dashes removed, +880 / 880 changed to 0).
     * For a new device both are checked; for an edited device only the field that was changed.
     * The API (mobile app) is not changed.
     */
    protected function checkImeiAndSim($item = null): void
    {
        if ($this->api) {
            return;
        }

        $errors = [];

        if (array_key_exists('imei', $this->data) && $this->data['imei'] !== null) {
            $imei = preg_replace('/\s+/', '', (string) $this->data['imei']);
            $this->data['imei'] = $imei;

            $changed = ! $item || $imei !== trim((string) $item->imei);

            if ($changed && ! preg_match('/^\d{15}$/', $imei)) {
                $errors['imei'] = 'IMEI must be exactly 15 digits (now ' . strlen($imei) . ').';
            }
        }

        if (array_key_exists('sim_number', $this->data) && trim((string) $this->data['sim_number']) !== '') {
            $sim = preg_replace('/[\s\-()]+/', '', (string) $this->data['sim_number']);

            if (strpos($sim, '+880') === 0) {
                $sim = '0' . substr($sim, 4);
            } elseif (strpos($sim, '880') === 0 && strlen($sim) === 13) {
                $sim = '0' . substr($sim, 3);
            }

            $this->data['sim_number'] = $sim;

            $changed = ! $item || $sim !== trim((string) $item->sim_number);

            if ($changed && ! preg_match('/^01\d{9}$/', $sim)) {
                $errors['sim_number'] = 'SIM number must be exactly 11 digits, like 01XXXXXXXXX.';
            }
        }

        if ($errors) {
            throw new ValidationException($errors);
        }
    }

    public function create()
    {
        $this->checkException('devices', 'store');

        if ($this->deviceUsersService->isLimitReached($this->user)) {
            throw new DeviceLimitException();
        }

        $this->data['imei'] = isset($this->data['imei']) ? trim($this->data['imei']) : null;

        // MotoTrack: optional driver from the "Assign driver" section (read before onlyEditables drops it)
        $driverData = $this->driverInput();

        // MotoTrack: device plan, required in the web form (read before onlyEditables drops it)
        $planId = $this->devicePlanInput();

        // MotoTrack: vehicle type for the list picture (read before onlyEditables drops it)
        $vehicleType = $this->vehicleTypeInput();

        if (array_key_exists('enable_expiration_date', $this->data) && empty($this->data['enable_expiration_date'])) {
            $this->data['expiration_date'] = null;
        }

        if (!empty($this->data['expiration_date'])) {
            $this->data['expiration_date'] = Formatter::time()->reverse($this->data['expiration_date']);
        }

        $this->data['icon_colors'] = $this->setIconColors();

        $this->data = onlyEditables(new Device(), $this->user, $this->data);

        $this->setAbleUsers();
        $this->usersReachedLimit();

        // MotoTrack: IMEI exactly 15 digits, SIM number exactly 11 digits (01XXXXXXXXX)
        $this->checkImeiAndSim();

        DeviceFormValidator::validate('create', $this->data);

        $this->validateDevicePlan($planId);

        if ($driverData) {
            $this->validateDriverInput($driverData);
        }

        // MotoTrack: SIM number is required when a device is added from the web form (API / mobile app unchanged)
        if (!$this->api
            && $this->user->can('edit', new Device(), 'sim_number')
            && trim((string)($this->data['sim_number'] ?? '')) === ''
        ) {
            throw new ValidationException([
                'sim_number' => trans('validation.required', ['attribute' => trans('validation.attributes.sim_number')]),
            ]);
        }

        // MotoTrack: check the activation SMS settings before the device is saved,
        // so a missing SMS gateway or brand does not leave a saved device with a failed SMS
        if ($this->data['configure_device'] ?? false) {
            if (! $this->canConfigureDevice()) {
                throw new PermissionException(['id' => trans('front.dont_have_permission')]);
            }

            DeviceConfiguratorFormValidator::validate('configure', $this->data);
            $this->loadActivationSmsSender();
        }

        $device = $this->deviceService->create($this->data);

        // MotoTrack: the admin who adds a device always keeps it (other users are optional)
        if (!$this->api && $this->user->isAdmin()) {
            $device->users()->syncWithoutDetaching([$this->user->id]);
        }

        if ($planId) {
            $device->plans()->sync([$planId]);
        }

        if ($vehicleType !== null) {
            $this->saveVehicleType($device, $vehicleType);
        }

        if ($driverData) {
            $this->assignNewDriver($device, $driverData);
        }

        if ($this->data['configure_device'] ?? false) {
            $this->configureDevice($device);
        }

        return ['status' => 1, 'id' => $device->id,];
    }

    /**
     * MotoTrack: device plans for the Add / Edit device form, cheapest first. The device's current plan stays
     * in the list even when it has been switched off, so an older device can be saved without changing it.
     */
    private function devicePlanOptions($currentPlanId = null): array
    {
        return \Tobuli\Entities\DevicePlan::query()
            ->where(function ($q) use ($currentPlanId) {
                $q->where('active', 1);
                if ($currentPlanId) {
                    $q->orWhere('id', $currentPlanId);
                }
            })
            ->orderBy('price')
            ->get()
            ->mapWithKeys(function ($plan) {
                return [$plan->id => $plan->title . ' - ' . $plan->formatPriceDuration()];
            })
            ->all();
    }

    /**
     * MotoTrack: "Vehicle type" from the device form. null = not sent (API / other forms: leave it as it is),
     * '' = Automatic, otherwise one of the types in Objects/partials/mt_vehicle_types.php.
     */
    private function vehicleTypeInput(): ?string
    {
        if (!array_key_exists('vehicle_type', $this->data)) {
            return null;
        }

        require_once base_path('Tobuli/Views/Frontend/Objects/partials/mt_vehicle_types.php');

        $type = trim((string) $this->data['vehicle_type']);

        if ($type !== '' && !isset(mt_vehicle_rules()[$type])) {
            throw new ValidationException(['vehicle_type' => 'Choose a vehicle type from the list.']);
        }

        return $type;
    }

    private function saveVehicleType(Device $device, string $type): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasColumn('devices', 'vehicle_type')) {
            return;   // migration not run yet
        }

        DB::table('devices')->where('id', $device->id)->update(['vehicle_type' => $type === '' ? null : $type]);
        $device->vehicle_type = $type === '' ? null : $type;
    }

    private function devicePlanInput(): ?int
    {
        return empty($this->data['plan_id']) ? null : (int) $this->data['plan_id'];
    }

    /** Required in the web form only (the mobile app / API add devices without a plan). */
    private function validateDevicePlan(?int $planId, $currentPlanId = null): void
    {
        if ($this->api) {
            return;
        }

        $valid = $planId && \Tobuli\Entities\DevicePlan::where('id', $planId)
            ->where(function ($q) use ($planId, $currentPlanId) {
                $q->where('active', 1);
                if ($currentPlanId && (int) $currentPlanId === $planId) {
                    $q->orWhere('id', $planId);
                }
            })
            ->exists();

        if (! $valid) {
            throw new ValidationException(['plan_id' => 'Please select the device plan.']);
        }
    }

    /**
     * MotoTrack: driver fields of the Add device form, or null when "Assign driver" is not ticked.
     */
    private function driverInput(): ?array
    {
        if (empty($this->data['assign_driver']) || !$this->user->perm('drivers', 'edit')) {
            return null;
        }

        $value = function ($key) {
            $v = trim((string) ($this->data[$key] ?? ''));

            return $v === '' ? null : $v;
        };

        return [
            'name'        => $value('driver_name'),
            'phone'       => $value('driver_phone'),
            'email'       => $value('driver_email'),
            'rfid'        => $value('driver_rfid'),
            'description' => $value('driver_description'),
        ];
    }

    private function validateDriverInput(array $driver): void
    {
        $validator = Validator::make(
            [
                'driver_name'        => $driver['name'],
                'driver_phone'       => $driver['phone'],
                'driver_email'       => $driver['email'],
                'driver_rfid'        => $driver['rfid'],
                'driver_description' => $driver['description'],
            ],
            [
                'driver_name'        => 'required|string|max:255',
                'driver_phone'       => 'nullable|string|max:255',
                'driver_email'       => 'nullable|email|max:255',
                'driver_rfid'        => 'nullable|string|max:255|unique:user_drivers,rfid,NULL,id,user_id,' . $this->user->id,
                'driver_description' => 'nullable|string|max:255',
            ],
            [],
            [
                'driver_name'        => 'driver name',
                'driver_phone'       => 'driver phone',
                'driver_email'       => 'driver email',
                'driver_rfid'        => 'RFID card',
                'driver_description' => 'description',
            ]
        );

        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }
    }

    /**
     * Saves the driver in user_drivers, links it to the device and makes it the device's current driver.
     */
    private function assignNewDriver(Device $device, array $driver): void
    {
        $userDriver = \Tobuli\Entities\UserDriver::create($driver + ['user_id' => $this->user->id]);

        $userDriver->devices()->syncWithoutDetaching([$device->id]);

        $device->changeDriver($userDriver, null, true);

        $userDriver->device_id = $device->id;
        $userDriver->save();
    }

    public function editData() {
        $device_id = $this->data['id']
            ?? request()->route('id')
            ?? $this->data['device_id']
            ?? null;

        $item = Device::find($device_id);

        $this->checkException($item && $item->isBeacon() ? 'beacons' : 'devices', 'edit', $item);

        $timezone_id = $item->timezone_id;
        $group_id = $this->user->devices()->find($item->id)->pivot->group_id ?? null;

        $icons_type = $this->icons_types;
        $device_icon_colors = $this->device_icon_colors;
        $fuel_detect_sec_after_stop_options = $this->fuel_detect_stop_durations;
        $expiration_date_select = $this->expiration_date_select;
        $device_fuel_measurements = $this->device_fuel_measurements;
        $device_fuel_measurements_select = Arr::pluck($this->device_fuel_measurements, 'title', 'id');

        $device_icons = DeviceIconRepo::getMyIcons($this->user->id);
        
        $device_icons_grouped = [];

        foreach ($device_icons as $dicon) {
            if ($dicon['type'] == 'arrow') {
                continue;
            }

            if (!array_key_exists($dicon['type'], $device_icons_grouped)) {
                $device_icons_grouped[$dicon['type']] = [];
            }

            $device_icons_grouped[$dicon['type']][] = $dicon;
        }

        $device_groups = DeviceGroupRepo::getWhere(['user_id' => $this->user->id])
            ->pluck('title', 'id')
            ->prepend(trans('front.ungrouped'), '0')
            ->all();

        $sensors = SensorModalHelper::paginated($item->id);
        $services = ServiceModalHelper::paginated($item->id);

        $detects = $this->getDetectSensors($item);
        $engine_hours = $detects['engine_hours'];
        $detect_engine = $detects['engine'];
        $detect_distance = $detects['distance'];
        $detect_speed = $detects['speed'];

        $timezones = TimezoneRepo::order()
            ->pluck('title', 'id')
            ->prepend(trans('front.default'), '0')
            ->map(function($timezone) { return str_replace('UTC ', '', $timezone); })
            ->all();

        $sensor_groups = isAdmin()
            ? SensorGroupRepo::getWhere([], 'title')
                ->pluck('title', 'id')
                ->prepend(trans('front.none'), '0')
                ->all()
            : [];

        $models = $this->getDeviceModels($item);

        $users = [];
        $sel_users = [];
        if ($this->api) {
            $device_groups = apiArray($device_groups);
            $timezones = apiArray($timezones);
            $models = apiArray($models);
            $users = UserRepo::getUsers($this->user)->toArray();
            $sel_users = $item->users->pluck('id', 'id')->all();
        }

        $device_cameras = DeviceCameraRepo::searchAndPaginate(['filter' => ['device_id' => $device_id]], 'id', 'desc', 10);

        $device_types = DeviceType::active()->get()->pluck('title', 'id')->prepend(trans('front.none'), '');

        return compact('device_id', 'engine_hours', 'detect_engine', 'detect_distance', 'detect_speed',
            'device_groups', 'sensor_groups', 'item',
            'device_fuel_measurements', 'device_icons', 'sensors', 'services',
            'expiration_date_select', 'timezones',
            'users', 'sel_users', 'group_id', 'timezone_id',
            'device_fuel_measurements_select', 'icons_type',
            'device_icons_grouped', 'device_icon_colors', 'device_cameras', 'device_types',
            'fuel_detect_sec_after_stop_options', 'models'
        ) + ['device_plans' => $this->devicePlanOptions($item->plan_id)];
    }

    public function edit()
    {
        $this->data['id'] = $this->data['id']
            ?? $this->data['device_id']
            ?? null;

        $item = Device::find($this->data['id']);

        $this->checkException('devices', 'update', $item);

        if ($item->isBeacon())
            throw new ValidationException(['id' => 'Device is kind of beacon.']);

        if ( ! empty($this->data['timezone_id']) && $this->data['timezone_id'] != 57 && $item->isCorrectUTC()) {
            throw new ValidationException(['timezone_id' => 'Device time is correct. Check your timezone Setup -> Main -> Timezone']);
        }

        if (array_key_exists('enable_expiration_date', $this->data) && empty($this->data['enable_expiration_date'])) {
            $this->data['expiration_date'] = null;
        }

        if (!empty($this->data['expiration_date'])) {
            $this->data['expiration_date'] = Formatter::time()->reverse($this->data['expiration_date']);
        }

        $this->data['icon_colors'] = $this->setIconColors($item);

        // MotoTrack: device plan, required in the web form (read before onlyEditables drops it);
        // only checked when the form sent it, so other web actions that save a device without it keep working
        $planSent = array_key_exists('plan_id', $this->data);
        $planId = $this->devicePlanInput();

        // MotoTrack: vehicle type for the list picture (only when the form sent it; read before onlyEditables drops it)
        $vehicleType = $this->vehicleTypeInput();

        $this->data = onlyEditables($item, $this->user, $this->data);

        $this->setAbleUsers($item);

        $this->usersReachedLimit($item);

        // MotoTrack: IMEI exactly 15 digits, SIM number exactly 11 digits - checked when they are changed,
        // so older devices with a different ID can still be edited
        $this->checkImeiAndSim($item);

        DeviceFormValidator::validate('update', $this->data, $item->id);

        if ($planSent) {
            $this->validateDevicePlan($planId, $item->plan_id);
        }

        // MotoTrack: SIM number cannot be cleared when a device is edited from the web form (API / mobile app unchanged)
        if (!$this->api
            && array_key_exists('sim_number', $this->data)
            && trim((string)$this->data['sim_number']) === ''
        ) {
            throw new ValidationException([
                'sim_number' => trans('validation.required', ['attribute' => trans('validation.attributes.sim_number')]),
            ]);
        }

        $oldImei = trim((string) $item->imei);

        $this->deviceService->update($item, $this->data);

        if ($planId) {
            $item->plans()->sync([$planId]);
        }

        if ($vehicleType !== null) {
            $this->saveVehicleType($item, $vehicleType);
        }

        // MotoTrack: a different tracker was put on this device -> start its times clean
        if (array_key_exists('imei', $this->data) && trim((string) $this->data['imei']) !== '' && trim((string) $this->data['imei']) !== $oldImei) {
            $this->resetTrackerTimes($item);
        }

        return ['status' => 1, 'id' => $item->id];
    }

    /**
     * MotoTrack: when the IMEI changes (tracker replaced), the "latest time" saved from the old tracker
     * can be wrong (e.g. local time instead of UTC = hours in the future). GPSWox only shows a new GPS fix
     * when it is newer than that time, so the new tracker's positions would be ignored and the map
     * would not update. Reset the times to 10 minutes ago (UTC) so the next fix becomes the current one.
     * The last location is kept (same vehicle).
     */
    private function resetTrackerTimes(Device $item): void
    {
        try {
            if (! $item->traccar_device_id) {
                return;
            }

            $traccar = $item->traccar()->getRelated();
            $table = $traccar->getTable();
            $connection = $traccar->getConnectionName();
            $schema = \Schema::connection($connection);
            $baseline = date('Y-m-d H:i:s', time() - 600); // Bangladesh time, like every stored time

            $update = [];

            foreach (['time', 'device_time'] as $column) {
                if ($schema->hasColumn($table, $column)) {
                    $update[$column] = $baseline;
                }
            }

            // other "last ... at" times: only fix the ones that are in the future
            $optional = ['moved_at', 'stoped_at', 'move_begin_at', 'stop_begin_at', 'parked_end_at',
                'engine_on_at', 'engine_off_at', 'engine_changed_at'];

            foreach ($optional as $column) {
                if ($schema->hasColumn($table, $column)) {
                    $update[$column] = \DB::raw('IF(`' . $column . '` > \'' . $baseline . '\', \'' . $baseline . '\', `' . $column . '`)');
                }
            }

            if ($update) {
                \DB::connection($connection)->table($table)->where('id', $item->traccar_device_id)->update($update);
            }
        } catch (\Throwable $e) {
            \Log::warning('MotoTrack resetTrackerTimes device ' . $item->id . ': ' . $e->getMessage());
        }
    }

    public function resetAppUuid(int $id): array
    {
        /** @var Device $item */
        $item = Device::findOrFail($id);

        $this->checkException('devices', 'edit', $item);

        $item->app_uuid = null;
        $success = $item->save();

        return ['status' => (int)$success, 'id' => $item->id];
    }

    public function destroy()
    {
        $imei = $this->data['imei'] ?? null;

        if (!is_null($imei)) {
            $item = DeviceRepo::whereImei($imei);
        } else {
            $device_id = $this->data['id'] ?? $this->data['device_id'] ?? null;
            $item = DeviceRepo::find($device_id);
        }

        $this->checkException('devices', 'remove', $item);

        $this->deviceService->delete($item);

        return ['status' => 1, 'id' => $item->id, 'deleted' => 1];
    }

    public function detach()
    {
        $device_id = $this->data['id']
            ?? $this->data['device_id']
            ?? null;

        $item = DeviceRepo::find($device_id);

        $this->checkException('devices', 'own', $item);

        $item->users()->detach($this->user->id);

        return ['status' => 1];
    }

    public function changeActive()
    {
        $validator = Validator::make($this->data, [
            'id' => 'required_without:group_id',
            'group_id' => 'required_without:id',
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }

        $active = (isset($this->data['active']) && filter_var($this->data['active'], FILTER_VALIDATE_BOOLEAN)) ? 1 : 0;

        if (array_key_exists('group_id', $this->data)) {
            $updateCount = $this->deviceUsersService->setVisibleGroups($this->user, $this->data['group_id'], $active);
        } else {
            $updateCount = $this->deviceUsersService->setVisibleDevices($this->user, $this->data['id'], $active);
        }

        return ['status' => $updateCount ? 1 : 0];
    }

    public function itemsJson()
    {
        $this->checkException('devices', 'view');

        $now  = time();
        $time = empty($this->data['time']) ? $now - 5 : intval($this->data['time']);

        $query = empty($this->data['id']) ? $this->user->devices() : $this->user->accessibleDevices();

        $items = $query
            ->filter($this->data)
            ->updatedOrStatusChangedAfter($time, $now) // MotoTrack: also vehicles that went offline / stopped with no new data
            ->clearOrdersBy()
            ->get();

        $transformer = $this->api ? DeviceFullJsonTransformer::class : DeviceMapTransformer::class;

        $items = $this->transformerService->collection($items, $transformer)->toArray();

        if ($this->user->perm('events', 'view')) {
            $eventTime = ($now - $time > 300) ? $now - 300 : $time;

            $events = Event::userAccessible($this->user)->higherTime($eventTime, $this->data['id'] ?? null)->get();
            $events = $events->filter(fn ($event) => Arr::get($event, 'alert.notifications.popup.active', true));
            $events = $this->transformerService->collection($events, EventLatestTransformer::class)->toArray();
        } else {
            $events = [];
        }

        return [
            'items' => $items,
            'events' => $events,
            'time' => $now,
            'version' => Config::get('tobuli.version')
        ];
    }

    private function getDeviceModels(Device $item): array
    {
        if (!$this->user->can('view', $item, 'model_id')) {
            return [];
        }

        return DeviceModel::where(
            fn (Builder $query) => $query->where('active', 1)->orWhere('id', $item->model_id)
        )
            ->pluck('title', 'id')
            ->prepend(trans('front.none'), '')
            ->all();
    }

    private function usersReachedLimit($device = null)
    {
        if (empty($this->data['user_id'])) {
            return;
        }

        $users = $this->deviceUsersService->getUsersReachedLimit($this->data['user_id'], $device);

        if (!$users->isEmpty()) {
            throw new ValidationException(['user_id' => trans('validation.attributes.devices_limit') . ': ' . $users->implode('email', ', ')]);
        }
    }

    private function configureDevice(Device $device)
    {
        if (! $this->canConfigureDevice()) {
            throw new PermissionException(['id' => trans('front.dont_have_permission')]);
        }

        DeviceConfiguratorFormValidator::validate('configure', $this->data);

        $config = DeviceConfig::find($this->data['config_id']);

        $smsSenderService = $this->loadActivationSmsSender();
        $apnData = request()->all(['apn_name', 'apn_username', 'apn_password']);

        // MotoTrack: the APN SMS is sent only when "Also send APN SMS" is ticked in the add-device form
        $commands = $config->commands;
        if (request()->has('send_apn') && ! request()->input('send_apn')) {
            $commands = array_values(array_filter((array) $commands, function ($command) {
                $command = strtoupper(trim((string) $command));
                return strpos($command, 'APN') !== 0 && strpos($command, '%APN') === false;
            }));
        }

        if ($this
            ->configService
            ->setSmsManager($smsSenderService)
            ->configureDevice($device->sim_number, $apnData, $commands, [
                'device' => $device, 'config' => $config, 'user' => $this->user, 'source' => 'Add device',
                'send_now' => true, // MotoTrack: activation SMS goes out immediately, not via the queue
            ])
        ) {
            return ['status' => 2];
        }

        throw new \Exception(trans('validation.cant_configure_device'));
    }

    /**
     * MotoTrack: admins can always send the activation SMS from the add-device form.
     * Other users keep the original rule (Device configuration permission + an SMS gateway).
     */
    private function canConfigureDevice(): bool
    {
        return $this->user->isAdmin() || $this->user->able('configure_device');
    }

    /**
     * MotoTrack: SMS sender for the activation SMS.
     * System gateway if "Use as system gateway" is on, else the user's own gateway,
     * else (admins) the server SMS gateway from Setup -> SMS gateway.
     */
    private function loadActivationSmsSender()
    {
        if (settings('sms_gateway.use_as_system_gateway')) {
            $gatewayArgs = ['request_method' => 'system'];
        } elseif ($this->user->sms_gateway) {
            $gatewayArgs = null;
        } else {
            $gatewayArgs = ['request_method' => 'server'];
        }

        try {
            return (new SMSGatewayManager())->loadSender($this->user, $gatewayArgs);
        } catch (ValidationException $e) {
            throw new ValidationException([
                'configure_device' => 'No SMS gateway is set up, so the activation SMS cannot be sent. '
                    . 'Turn it on in Setup -> SMS gateway, or untick "Send activation SMS".',
            ]);
        }
    }

    private function setAbleUsers($device = null)
    {
        if (!$this->api) {
            unset($this->data['user_id']);
        }

        if (!(isAdmin() && $this->user->can('edit', new User()))){
            unset($this->data['user_id']);
        }

        if (is_null($device) && empty($this->data['user_id']) ) {
            $this->data['user_id'] = [$this->user->id];
        }

        if ($this->usersLoader->hasSelect()) {
            if ($device)
                $this->usersLoader->setQueryStored($device->users());
            $this->data['user_id'] = $this->usersLoader;
        } else {
            if ($users = $this->data['user_id'] ?? []) {
                $this->data['user_id'] = User::userAccessible($this->user)->whereIn('id', $users)->pluck('id')->all();
            }
        }
    }

    protected function setIconColors($item = null)
    {
        // default colours for new devices: moving green, stopped red, offline black, engine idle yellow, power cut orange
        $newDeviceColors = [
            'moving'    => 'green',
            'stopped'   => 'red',
            'offline'   => 'black',
            'engine'    => 'yellow',
            'power_cut' => 'orange',
        ];

        $icon_colors = $item
            ? $item->icon_colors + settings('device.status_colors.colors')
            : $newDeviceColors + (array) settings('device.status_colors.colors');

        foreach ($icon_colors as $status => $color) {
            $key = "icon_$status";

            if (array_key_exists($key, $this->data) && array_key_exists($this->data[$key], $this->device_icon_colors)) {
                $icon_colors[$status] = $this->data[$key];
            }
        }

        // power cut colour (not part of the default status colours)
        if (array_key_exists('icon_power_cut', $this->data) && array_key_exists($this->data['icon_power_cut'], $this->device_icon_colors)) {
            $icon_colors['power_cut'] = $this->data['icon_power_cut'];
        }

        return $icon_colors;
    }

    protected function getDetectSensors($device)
    {
        $engine_hours = [
            'gps' => trans('front.gps')
        ];

        $engine = [
            'gps' => trans('front.gps')
        ];

        $speed = [
            'gps' => trans('front.gps')
        ];

        $distance = [
            'gps' => trans('front.gps')
        ];

        $sensors = $device->sensors()
            ->whereIn('type', ['acc', 'engine', 'ignition', 'engine_hours', 'odometer', 'speed_ecm'])
            ->get();

        foreach ($sensors as $sensor) {

            $title = trans('front.sensor') . ': ' . $sensor->type_title;

            switch ($sensor->type) {
                case 'acc':
                case 'engine':
                case 'ignition':
                    $engine_hours[$sensor->type] = $title;
                    $engine[$sensor->type] = $title;
                    break;
                case 'engine_hours':
                    $engine_hours[$sensor->type] = $title;
                    break;
                case 'odometer':
                    $distance[$sensor->type] = $title;
                    break;
                case 'speed_ecm':
                    $speed[$sensor->type] = $title;
                    break;
            }
        }

        return [
            'engine_hours' => $engine_hours,
            'engine'       => $engine,
            'distance'     => $distance,
            'speed'        => $speed,
        ];
    }
}