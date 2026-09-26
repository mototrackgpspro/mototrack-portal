<?php

use Illuminate\Container\Container;
use Illuminate\Translation\ArrayLoader;
use Illuminate\Translation\Translator;
use PHPUnit\Framework\TestCase;
use Tobuli\Entities\Device;
use Tobuli\Entities\SendQueue;
use Tobuli\Entities\TraccarPosition;
use Tobuli\Helpers\Alerts\Notification\PushNotification;
use Tobuli\Helpers\Formatter\Facades\Formatter;
use Tobuli\Services\FcmService;

class IdlePushNotificationTest extends TestCase
{
    /** @dataProvider states */
    public function test_only_confirmed_stationary_engine_on_idling_is_sent($type, $engine, $speed, $expected)
    {
        if (!class_exists('Eloquent')) {
            class_alias(\Illuminate\Database\Eloquent\Model::class, 'Eloquent');
        }

        $previousContainer = Container::getInstance();
        $container = new Container();
        Container::setInstance($container);
        $container->instance('translator', new Translator(new ArrayLoader(), 'en'));
        Formatter::swap(new class {
            public function speed() { return $this; }
            public function human($speed) { return (string) $speed; }
        });

        try {
            $device = $this->createMock(Device::class);
            $device->method('getEngineStatus')->willReturn($engine);
            $position = new TraccarPosition();
            $device->method('positionTraccar')->willReturn($position);
            $device->method('getSpeed')->with($position)->willReturn($speed);

            $event = new class($device) {
                public $device;
                public $message = 'Test alert';
                public $speed = 0;
                public function __construct($device) { $this->device = $device; }
                public function toArray() { return []; }
            };
            $queue = $this->getMockBuilder(SendQueue::class)->onlyMethods(['getAttribute'])->getMock();
            $queue->method('getAttribute')->willReturnMap([
                ['type', $type], ['data', $event], ['user', null],
            ]);

            $fcm = $this->createMock(FcmService::class);
            $fcm->expects($expected ? $this->once() : $this->never())->method('send');
            $reflection = new ReflectionClass(PushNotification::class);
            $notification = $reflection->newInstanceWithoutConstructor();
            $property = $reflection->getProperty('fcmService');
            $property->setAccessible(true);
            $property->setValue($notification, $fcm);

            $notification->send($queue, null);
        } finally {
            Formatter::clearResolvedInstances();
            Container::setInstance($previousContainer);
        }
    }

    public static function states(): array
    {
        $cases = [];
        foreach (['idle_duration', 'poi_idle_duration'] as $type) {
            $cases[$type . ' stationary engine on'] = [$type, true, 0, true];
            $cases[$type . ' string zero'] = [$type, true, '0.00', true];
            $cases[$type . ' moving'] = [$type, true, 10, false];
            $cases[$type . ' engine off'] = [$type, false, 0, false];
            $cases[$type . ' engine unknown'] = [$type, null, 0, false];
            $cases[$type . ' speed unknown'] = [$type, true, null, false];
        }
        $cases['other alerts unchanged'] = ['overspeed', false, 30, true];
        return $cases;
    }
}
