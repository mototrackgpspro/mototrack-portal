<?php

namespace App\Jobs;

use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Tobuli\Entities\Device;
use Tobuli\Entities\Event;
use Formatter;
use Tobuli\Entities\SmsTemplate;
use Tobuli\Entities\User;
use Tobuli\Services\EventWriteService;

class ConfirmUnpluggedAlert extends Job implements ShouldQueue
{
    use InteractsWithQueue, SerializesModels;

    private $event_data;
    private $duration;
    private $device;
    private $user;
    private $sensor;

    public function __construct($event_data, $duration)
    {
        $this->duration = $duration;
        $this->event_data = $event_data;
        $this->device = Device::find($this->event_data['device_id']);
        $this->user = User::find($this->event_data['user_id']);
        $this->sensor = $this->device->getSensorByType('plugged');

        Formatter::byUser($this->user);
    }

    public function handle()
    {
        if (!$this->sensor)
            return;

        if($this->isPluggedIn())
            return;

        $event = new Event($this->event_data);
        $event->channels = $this->event_data['channels'];

        $writer = new EventWriteService();
        $writer->muteLate([$event], (int) $this->duration);
        $writer->write([$event]);

        if (!EventWriteService::isLate($this->event_data['time'], (int) $this->duration))
            $this->sendUnpluggedSms();
    }

    protected function sendUnpluggedSms()
    {
        if (empty($this->user) || empty($this->user->phone_number))
            return;

        $template = SmsTemplate::getTemplate(Event::TYPE_UNPLUGGED, $this->user, 'event');

        if (empty($template))
            return;

        $event = new Event($this->event_data);

        $sms = $template->buildTemplate($event, $this->user);

        sendSMS($this->user->phone_number, $sms['body'], $this->user);
    }

    protected function isPluggedIn()
    {
        $positions = $this->device->positions()
            ->whereBetween('time', [
                Carbon::parse($this->event_data['time']),
                Carbon::parse($this->event_data['time'])->addSeconds($this->duration)
            ])
            ->orderBy('time', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        foreach($positions as $position) {
            if ($this->sensor->getValuePosition($position))
                return true;
        }

        return false;
    }
}