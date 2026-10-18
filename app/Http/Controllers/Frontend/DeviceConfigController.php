<?php

namespace App\Http\Controllers\Frontend;

use App\Exceptions\PermissionException;
use App\Http\Controllers\Controller;
use CustomFacades\ModalHelpers\DeviceModalHelper;
use CustomFacades\Repositories\DeviceRepo;
use CustomFacades\Validators\DeviceConfiguratorFormValidator;
use Tobuli\Entities\ApnConfig;
use Tobuli\Entities\Device;
use Tobuli\Entities\DeviceConfig;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Helpers\SMS\SMSGatewayManager;
use Tobuli\Services\DeviceConfigService;
use Auth;

class DeviceConfigController extends Controller
{
    private $configService;

    public function __construct(DeviceConfigService $configService)
    {
        $this->configService = $configService;

        parent::__construct();
    }

    public function index($deviceId = null)
    {
        if (! $this->canConfigure()) {
            throw new PermissionException(['id' => trans('front.dont_have_permission')]);
        }

        // MotoTrack: admins open the activation modal from the Devices table for any device
        if (isset($deviceId) && $this->user->isAdmin()) {
            $device = Device::find($deviceId);
            $this->checkException('devices', 'show', $device);

            if (trim((string) $device->sim_number) === '') {
                throw new ValidationException([
                    'sim_number' => 'This device has no SIM number. Add the SIM number in Edit first.',
                ]);
            }

            $devices = collect([$device->id => $device->nameWithSimNumber]);
        } else {
            $devices = $this->user
                ->devices_sms
                ->pluck('nameWithSimNumber', 'id');
        }

        if (isset($deviceId) && is_null($devices->get($deviceId))) {
            throw new ValidationException([
                trans('validation.required', ['attribute' => trans('validation.attributes.sim_number')])
            ]);
        }

        $deviceConfigs = DeviceConfig::active()
            ->get()
            ->pluck('fullName', 'id');
        $apnConfigs = ApnConfig::active()
            ->get()
            ->pluck('name', 'id');

        return view('front::DeviceConfig.index', [
            'devices' => $devices,
            'device_id' => $deviceId,
            'device_configs' => $deviceConfigs,
            'apn_configs' => $apnConfigs,
        ]);
    }

    public function configure()
    {
        if (! $this->canConfigure()) {
            throw new PermissionException(['id' => trans('front.dont_have_permission')]);
        }

        DeviceConfiguratorFormValidator::validate('configure', $this->data);

        $device = Device::find($this->data['device_id']);
        $this->checkException('devices', 'show', $device);

        $config = DeviceConfig::find($this->data['config_id']);

        $smsSenderService = $this->loadSmsSender();
        $apnData = request()->all(['apn_name', 'apn_username', 'apn_password']);

        if ($this
            ->configService
            ->setSmsManager($smsSenderService)
            ->configureDevice($device->sim_number, $apnData, $config->commands, [
                'device' => $device, 'config' => $config, 'user' => Auth::user(), 'source' => 'Map',
            ])
        ) {
            return ['status' => 2];
        }

        throw new \Exception(trans('validation.cant_configure_device'));
    }

    /**
     * MotoTrack: admins can always send activation commands;
     * other users keep the original rule (Device configuration permission + an SMS gateway).
     */
    private function canConfigure(): bool
    {
        return $this->user->isAdmin() || $this->user->able('configure_device');
    }

    /**
     * MotoTrack: system gateway if "Use as system gateway" is on, else the user's own gateway,
     * else the server SMS gateway from Setup -> SMS gateway.
     */
    private function loadSmsSender()
    {
        if (settings('sms_gateway.use_as_system_gateway')) {
            $gatewayArgs = ['request_method' => 'system'];
        } elseif (Auth::user()->sms_gateway) {
            $gatewayArgs = null;
        } else {
            $gatewayArgs = ['request_method' => 'server'];
        }

        try {
            return (new SMSGatewayManager())->loadSender(Auth::user(), $gatewayArgs);
        } catch (ValidationException $e) {
            throw new ValidationException([
                'config_id' => 'No SMS gateway is set up, so the activation command cannot be sent. Turn it on in Setup -> SMS gateway.',
            ]);
        }
    }

    public function getApnData($id)
    {
        $item = ApnConfig::find($id, ['apn_name', 'apn_username', 'apn_password']);

        if (! $item) {
            return modalError(dontExist('front.apn_configuration'));
        }

        return ['success' => $item];
    }
}
