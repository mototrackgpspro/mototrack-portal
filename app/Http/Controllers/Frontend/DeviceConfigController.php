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
use Tobuli\Protocols\Commands;
use Tobuli\Services\Commands\SendCommandService;
use Tobuli\Services\DeviceActivationLog;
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

    /**
     * MotoTrack: "Device command" window (GPRS free + SMS fallback) opened from the Devices table Actions menu.
     * The command list is in config/mt_sms_commands.php.
     */
    public function smsCommand($deviceId, $command = null)
    {
        if (! $this->canConfigure()) {
            throw new PermissionException(['id' => trans('front.dont_have_permission')]);
        }

        $device = Device::with('traccar')->find($deviceId);
        $this->checkException('devices', 'show', $device);

        $isOnline = $device->isConnected();
        $hasSim   = trim((string) $device->sim_number) !== '';

        if (! $isOnline && ! $hasSim) {
            $this->requireSimNumber($device);
        }

        $options = [];
        $map = [];

        foreach (config('mt_sms_commands', []) as $group => $items) {
            foreach ($items as $key => $item) {
                $options[$group][$key] = $item['label'];
                $map[$key] = [
                    'commands' => $item['commands'],
                    'note'     => $item['note'] ?? '',
                    'danger'   => ! empty($item['danger']),
                ];
            }
        }

        if (! isset($map[$command])) {
            $command = key($map);
        }

        return view('front::DeviceConfig.sms_command', [
            'device'         => $device,
            'options'        => $options,
            'map'            => $map,
            'command'        => $command,
            'isOnline'       => $isOnline,
            'hasSim'         => $hasSim,
            'defaultChannel' => $isOnline ? 'gprs' : 'sms',
        ]);
    }

    public function sendSmsCommand()
    {
        if (! $this->canConfigure()) {
            throw new PermissionException(['id' => trans('front.dont_have_permission')]);
        }

        $device = Device::with('traccar')->find($this->data['device_id'] ?? null);
        $this->checkException('devices', 'show', $device);

        $item = $this->findSmsCommand($this->data['command'] ?? null);

        if (! $item) {
            throw new ValidationException(['command' => 'Choose a command.']);
        }

        $channel = ($this->data['channel'] ?? 'gprs') === 'sms' ? 'sms' : 'gprs';

        if ($channel === 'gprs') {
            return $this->sendGprsCommand($device, $item);
        }

        $this->requireSimNumber($device);

        try {
            $smsSenderService = $this->loadSmsSender();
        } catch (ValidationException $e) {
            throw new ValidationException([
                'command' => 'No SMS gateway is set up, so the command cannot be sent. Turn it on in Setup -> SMS gateway.',
            ]);
        }

        $this->configService
            ->setSmsManager($smsSenderService)
            ->configureDevice($device->sim_number, [], $item['commands'], [
                'device' => $device,
                'config' => (object) ['id' => null, 'brand' => 'SMS command:', 'model' => $item['label']],
                'user'   => Auth::user(),
                'source' => 'Devices list',
            ]);

        return ['status' => 2, 'log_id' => $this->configService->getLastLogId(), 'channel' => 'sms'];
    }

    /**
     * MotoTrack: send preset command(s) over GPRS (free) and log them so the modal can poll tracker replies.
     */
    private function sendGprsCommand(Device $device, array $item)
    {
        if (! $device->isConnected()) {
            throw new ValidationException([
                'command' => 'Device is offline. Switch to SMS to send commands while offline.',
            ]);
        }

        $commands  = array_values($item['commands']);
        $traccarId = (int) $device->traccar_device_id;
        $afterPos  = $this->latestPositionId($traccarId);

        $logId = DeviceActivationLog::start((string) $device->sim_number, $commands, [
            'device' => $device,
            'config' => (object) ['id' => null, 'brand' => 'GPRS command:', 'model' => $item['label']],
            'user'   => Auth::user(),
            'source' => 'Devices list (GPRS)',
        ]);

        $svc     = new SendCommandService(Auth::user());
        $results = [];
        $okCount = 0;

        foreach ($commands as $idx => $cmd) {
            if ($idx > 0) {
                usleep(1200000);
            }

            try {
                $res = $svc->gprs([$device], [
                    Commands::KEY_TYPE => Commands::TYPE_CUSTOM,
                    Commands::KEY_DATA => $cmd,
                ], Auth::user())->first();

                $ok = ! empty($res['status']);
                $err = $ok ? null : ($res['error'] ?? $res['message'] ?? 'Failed to send over GPRS.');
            } catch (\Throwable $e) {
                $ok = false;
                $err = $e->getMessage();
            }

            if ($ok) {
                $okCount++;
            }

            $results[] = [
                'command'           => $cmd,
                'ok'                => $ok,
                'error'             => $err,
                'channel'           => 'gprs',
                'traccar_device_id' => $traccarId,
                'after_pos_id'      => $afterPos,
                'reply'             => null,
                'reply_at'          => null,
            ];
        }

        $total = count($commands);
        $state = $okCount === $total ? 'sent' : ($okCount > 0 ? 'partial' : 'failed');
        $firstErr = null;
        foreach ($results as $r) {
            if (! $r['ok'] && $r['error']) {
                $firstErr = $r['error'];
                break;
            }
        }

        DeviceActivationLog::update($logId, [
            'status'  => $state,
            'results' => json_encode($results, JSON_UNESCAPED_UNICODE),
            'error'   => $firstErr ? substr((string) $firstErr, 0, 500) : null,
            'sent_at' => date('Y-m-d H:i:s'),
        ]);

        return ['status' => 2, 'log_id' => $logId, 'channel' => 'gprs'];
    }

    /**
     * MotoTrack: sending result of an SMS or GPRS command (polled by the modal).
     * For GPRS commands, also reads tracker reply text (<result>...</result>) from traccar positions.
     */
    public function smsCommandStatus($logId)
    {
        if (! $this->canConfigure()) {
            throw new PermissionException(['id' => trans('front.dont_have_permission')]);
        }

        $log = \DB::table(DeviceActivationLog::TABLE)->find($logId);

        if (! $log || (! $this->user->isAdmin() && (int) $log->user_id !== (int) $this->user->id)) {
            return response()->json(['status' => 0, 'error' => 'Not found'], 404);
        }

        $results = json_decode((string) $log->results, true) ?: [];
        $isGprs  = ! empty($results[0]['channel']) && $results[0]['channel'] === 'gprs';
        $waitingReplies = false;

        if ($isGprs) {
            $traccarId = (int) ($results[0]['traccar_device_id'] ?? 0);
            $afterPos  = (int) ($results[0]['after_pos_id'] ?? 0);
            $missing   = false;

            foreach ($results as $r) {
                if (! empty($r['ok']) && ($r['reply'] === null || $r['reply'] === '')) {
                    $missing = true;
                    break;
                }
            }

            if ($missing && $traccarId > 0) {
                $replies = $this->fetchTrackerReplies($traccarId, $afterPos);
                if (! empty($replies)) {
                    $replyIdx = 0;
                    $changed  = false;

                    foreach ($results as $i => $r) {
                        if (empty($r['ok'])) {
                            continue;
                        }
                        if (isset($replies[$replyIdx])) {
                            if (($results[$i]['reply'] ?? null) !== $replies[$replyIdx]['text']) {
                                $results[$i]['reply']    = $replies[$replyIdx]['text'];
                                $results[$i]['reply_at'] = $replies[$replyIdx]['time'];
                                $changed = true;
                            }
                            $replyIdx++;
                        }
                    }

                    if ($changed) {
                        DeviceActivationLog::update($log->id, [
                            'results' => json_encode($results, JSON_UNESCAPED_UNICODE),
                        ]);
                    }
                }
            }

            $stillMissing = false;
            foreach ($results as $r) {
                if (! empty($r['ok']) && ($r['reply'] === null || $r['reply'] === '')) {
                    $stillMissing = true;
                    break;
                }
            }

            $sentTs = $log->sent_at ? strtotime($log->sent_at) : time();
            $waitingReplies = $stillMissing && (time() - $sentTs) < 25;
        }

        return [
            'status'          => 1,
            'channel'         => $isGprs ? 'gprs' : 'sms',
            'state'           => $log->status,
            'commands'        => json_decode($log->commands, true) ?: [],
            'results'         => $results,
            'waiting_replies' => $waitingReplies,
            'error'           => $log->error,
            'sent_at'         => $log->sent_at,
        ];
    }

    private function latestPositionId(int $traccarId): int
    {
        if ($traccarId <= 0) {
            return 0;
        }

        try {
            return (int) \DB::connection('traccar_mysql')
                ->table('positions_' . $traccarId)
                ->useWritePdo()
                ->max('id');
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function fetchTrackerReplies(int $traccarId, int $afterPosId): array
    {
        try {
            $rows = \DB::connection('traccar_mysql')
                ->table('positions_' . $traccarId)
                ->useWritePdo()
                ->select(['id', 'server_time', 'other'])
                ->where('id', '>', $afterPosId)
                ->where('other', 'LIKE', '%<result>%')
                ->orderBy('id', 'asc')
                ->limit(20)
                ->get();

            $out = [];
            foreach ($rows as $row) {
                if (preg_match('/<result>(.*?)<\/result>/s', (string) $row->other, $m)) {
                    $text = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_XML1, 'UTF-8'));
                    if ($text !== '') {
                        $out[] = [
                            'id'   => (int) $row->id,
                            'text' => $text,
                            'time' => (string) $row->server_time,
                        ];
                    }
                }
            }

            return $out;
        } catch (\Throwable $e) {
            return [];
        }
    }

    private function findSmsCommand($key)
    {
        foreach (config('mt_sms_commands', []) as $items) {
            if ($key && isset($items[$key])) {
                return $items[$key];
            }
        }

        return null;
    }

    private function requireSimNumber($device)
    {
        if (trim((string) $device->sim_number) === '') {
            throw new ValidationException([
                'sim_number' => 'This device has no SIM number. Add the SIM number in Edit first.',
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
