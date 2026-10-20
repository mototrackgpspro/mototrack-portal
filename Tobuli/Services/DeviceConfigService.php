<?php

namespace Tobuli\Services;

use App\Exceptions\ResourseNotFoundException;
use App\Jobs\SendConfigurationCommands;
use CustomFacades\Server;
use Tobuli\Exceptions\ValidationException;
use Tobuli\Helpers\SMS\Services\SendSmsManager;
use Validator;

class DeviceConfigService
{
    private $placeholders;
    private $fieldValidationRules;
    private $defaultData;
    private $smsManager;
    private $lastLogId; // MotoTrack: activation history row of the last send

    public function __construct()
    {
        $this->placeholders = [
            'apn_name' => '%APNNAME%',
            'apn_username' => '%APNUSERNAME%',
            'apn_password' => '%APNPASSWORD%',
            'ip' => '%IP%',
        ];

        $this->fieldValidationRules = [
            'apn_name' => 'required|string|max:255',
            'apn_username' => 'string|max:255',
            'apn_password' => 'string|max:255',
            'ip' => 'required|ip',
        ];

        $this->defaultData = [
            'ip' => Server::ip(),
        ];
    }

    public function setSmsManager($smsManager)
    {
        if ($smsManager instanceof SendSmsManager) {
            $this->smsManager = $smsManager;
        }

        if (! $this->smsManager) {
            throw new ResourseNotFoundException(trans('front.sms_gateway'));
        }

        return $this;
    }

    public function getSmsManager()
    {
        return $this->smsManager;
    }

    /**
     * @param array $context optional: device, config, user, source - stored in the activation history
     */
    public function configureDevice($phoneNumber, $data, $commands, array $context = [])
    {
        if (! $this->smsManager) {
            throw new ResourseNotFoundException(trans('front.sms_gateway'));
        }

        $prepared = $this->prepareCommands($commands, $this->mergeDefaultData($data));

        $logId = DeviceActivationLog::start((string) $phoneNumber, $prepared, $context + [
            'apn_name' => $data['apn_name'] ?? null,
        ]);

        $this->lastLogId = $logId;

        $job = new SendConfigurationCommands(
            $this->smsManager,
            $phoneNumber,
            $prepared,
            $logId
        );

        if (! empty($context['send_now'])) {
            // MotoTrack: send straight away, without waiting for the queue worker.
            // It runs right after the page has answered, so the user does not wait for the SMS delays.
            dispatch($job)->afterResponse();
        } else {
            dispatch($job);
        }

        return true;
    }

    /** MotoTrack: id of the activation history row created by the last configureDevice() call */
    public function getLastLogId()
    {
        return $this->lastLogId;
    }

    private function mergeDefaultData($data)
    {
        return array_merge($this->defaultData, $data);
    }

    private function prepareCommands($commands, $data)
    {
        return array_map(function($command) use($data) {
                return $this->prepareCommand($command, $data);
            },
            $commands);
    }

    private function prepareCommand($command, $data)
    {
        $placeholders = $this->getCommandPlaceholders($command);

        if (empty($placeholders)) {
            return $command;
        }

        $this->validateCommandValues($placeholders, $data);

        $result = $command;

        foreach ($placeholders as $fieldName => $placeholder) {
            $result = str_replace($placeholder, $data[$fieldName] ?? '', $result);
        }

        return $result;
    }

    private function getCommandPlaceholders($command)
    {
        return array_filter($this->placeholders, function($placeholder) use ($command) {
            return strpos($command, $placeholder) !== false;
        });
    }

    private function validateCommandValues($placeholders, $values)
    {
        $rules = $this->getValidationRules($placeholders);

        if (empty($rules)) {
            return;
        }

        $validator = Validator::make($values, $rules);

        if ($validator->fails()) {
            throw new ValidationException($validator->errors());
        }
    }

    private function getValidationRules($placeholders)
    {
        return array_filter($this->fieldValidationRules, function($key) use($placeholders) {
            return isset($placeholders[$key]);
        }, ARRAY_FILTER_USE_KEY);
    }
}
