<?php

namespace Tobuli\Helpers\Alerts\Notification;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ServerException;
use Tobuli\Entities\Device;
use Tobuli\Entities\Event;
use Tobuli\Entities\SendQueue;
use Tobuli\Helpers\Alerts\Notification\Input\InputAwareInterface;
use Tobuli\Helpers\Alerts\Notification\Input\InputInitTrait;
use Tobuli\Helpers\Alerts\Notification\Input\InputMeta;
use Tobuli\Helpers\Alerts\Notification\Send\SendException;
use Tobuli\Helpers\Alerts\Notification\Send\SendingInterface;
use Tobuli\Helpers\Formatter\Facades\Formatter;
use Tobuli\Services\ConditionService;
use Tobuli\Services\EventWriteService;
use Tobuli\Services\FcmService;

class PushNotification extends AbstractNotification implements InputAwareInterface, SendingInterface
{
    use InputInitTrait;

    private bool $defaultInputActive = true;
    private ?string $defaultInputValue = null;
    private FcmService $fcmService;

    /** A call alert older than this (seconds) is sent as a normal notification, without ringing. */
    const CALL_ALERT_MAX_AGE = 600;

    public function __construct()
    {
        $this->fcmService = new FcmService();
    }

    public function getInput(array $alertData): InputMeta
    {
        return $this->initInput($alertData)
            ->setInput(null)
            ->setTitle(trans('validation.attributes.push_notification'));
    }

    public function canSend(SendQueue $sendQueue): bool
    {
        return $this->isEnabled($sendQueue->user);
    }

    public function send(SendQueue $sendQueue, $receiver): void
    {
        $device = $sendQueue->data instanceof Device ? $sendQueue->data : $sendQueue->data->device;

        if (in_array($sendQueue->type, [Event::TYPE_IDLE_DURATION, Event::TYPE_POI_IDLE_DURATION], true)) {
            if (!$device || $device->getEngineStatus() !== true) {
                return;
            }

            $speed = $device->getSpeed($device->positionTraccar());

            if (!is_numeric($speed) || (float) $speed !== 0.0) {
                return;
            }
        }

        // MotoTrack: the queued event is rebuilt from JSON with only its fillable fields, so it has no id and no
        // created_at (events are mass inserted). Look the saved row up, so the push carries the same id and times
        // as the portal bell / popup and the app's notification list.
        $saved = $this->savedEvent($sendQueue);

        // MotoTrack: the send queue was behind - an alert saved long ago is not pushed now
        if ($saved && EventWriteService::isLate($saved->getRawOriginal('created_at'))) {
            return;
        }

        switch ($sendQueue->type) {
            case 'expiring_user':
            case 'expired_user':
                $type = 'front.'.$sendQueue->type;
                $title = trans($type).' '.$sendQueue->user->email;
                $body = $sendQueue->user->email;
                break;
            case 'expiring_device':
            case 'expired_device':
            case 'expiring_sim':
            case 'expired_sim':
                $type = 'front.'.$sendQueue->type;
                $title = trans($type).' '.$device->name;
                $body = $device->name;
                break;
            default:
                $title = ($device->name ?? '') . ' ' . $sendQueue->data->message;
                $body = trans('front.speed') . ': ' . Formatter::speed()->human($sendQueue->data->speed);

                if (in_array($sendQueue->type, ['zone_out', 'zone_in'])) {
                    $body .= "\n" . trans('front.geofence') . ': ' . $sendQueue->data->geofence->name;

                    $sendQueue->data->makeHidden('geofence');
                }

                // Where it happened (power cut, ignition on / off, overspeed...), first so it shows even when the
                // notification is folded
                $address = $this->findAddress($sendQueue->data, $device);
                if ($address) {
                    $body = "\u{1F4CD} " . $address . "\n" . $body;
                }

                // When it happened (Bangladesh time, same as the portal). A push can arrive late (phone off,
                // no internet: kept up to 24 h), so the alert time must be in the text, not only the arrival time.
                $eventTime = $this->eventTime($sendQueue->data);
                if ($eventTime) {
                    $body .= "\n\u{1F552} " . Formatter::time()->convert($eventTime, 'd M Y, h:i A');
                }
                break;
        }

        $data = $sendQueue->data ? $sendQueue->data->toArray() : [];

        if ($sendQueue->data instanceof Event) {
            $eventTime = $this->eventTime($sendQueue->data);

            // one time format for the app: Bangladesh time with its offset, so it can never be read as UTC
            if ($eventTime) {
                $data['time'] = Formatter::time()->convert($eventTime);
                $data['event_time'] = date('Y-m-d\TH:i:sP', strtotime($data['time']));
            }

            if ($saved) {
                $data['id'] = $saved->id;
                $data['event_id'] = (string) $saved->id;
                $data['created_at'] = Formatter::time()->convert($saved->getRawOriginal('created_at'));
            }

            // the text of the alert exactly as the portal and the app list show it
            $data['message'] = $sendQueue->data->message;
        }

        // The vehicle, for the MotoTrack app's call screen (name big, plate under it). FCM data values are text.
        if ($device) {
            $data['vehicle_name'] = (string) $device->name;
            $data['plate_number'] = (string) ($device->plate_number ?? '');
        }

        // MotoTrack app: power cut and geofence in / out ring the phone like a call (each kind has its own switch and
        // recorded message in the app). These go data-only (FcmService), so
        // the app is woken up even when closed; `body` is sent because a data-only push has no notification text.
        if ($this->isCallAlert($sendQueue->type, $title) && $this->shouldRing($sendQueue, $device)) {
            $data['call_alert'] = '1';
            $data['data_only'] = '1';
            $data['body'] = $body;
        }

        // same tag as the web app's own popup for this event (web-push.js), so the browser shows it once
        if ($saved) {
            $data['notification_tag'] = 'mt-event-' . $saved->id;
        }

        try {
            $this->fcmService->send($sendQueue->user, $title, $body, $data);
        } catch (ConnectException | ClientException | ServerException $e) {
            throw new SendException($e->getMessage(), $e->getCode(), $e);
        }
    }

    /**
     * MotoTrack: the saved events row of this queued alert (id, created_at), or null. Never throws.
     * Also gives the rebuilt event its created_at, so "Stopped for ..." is counted to the same moment as in the
     * portal (it fell back to the GPS time before and could show a different duration).
     */
    private function savedEvent(SendQueue $sendQueue): ?Event
    {
        $event = $sendQueue->data;

        if (!$event instanceof Event || !$event->device_id || !$event->getAttribute('time')) {
            return null;
        }

        try {
            $saved = Event::query()
                ->select(['id', 'created_at'])
                ->where('user_id', $sendQueue->user_id)
                ->where('device_id', $event->device_id)
                ->where('type', $event->type)
                ->where('time', $event->getAttribute('time'))
                ->when($event->alert_id, function ($query) use ($event) {
                    $query->where('alert_id', $event->alert_id);
                })
                ->orderBy('id', 'desc')
                ->first();
        } catch (\Throwable $e) {
            return null;
        }

        if ($saved && $saved->getRawOriginal('created_at')) {
            $event->setRawAttributes(
                array_merge($event->getAttributes(), ['created_at' => $saved->getRawOriginal('created_at')])
            );
        }

        return $saved;
    }

    /** The GPS time of the alert (stored in Bangladesh time), or null. */
    private function eventTime($event): ?string
    {
        if (!$event instanceof Event) {
            return null;
        }

        $time = $event->getAttribute('time');

        if (empty($time) || substr((string) $time, 0, 4) === '0000' || strtotime((string) $time) < 946684800) {
            return null;
        }

        return (string) $time;
    }

    /**
     * The address of the alert's place, or null. Never throws and never waits long: a push must go out even when no
     * address can be found. Tries the address stored on the event, then the server geocoder, then Google Geocoding
     * (main settings Google Maps key; it needs "Geocoding API" enabled and no website-only restriction).
     */
    private function findAddress($data, $device): ?string
    {
        try {
            $latitude = null;
            $longitude = null;

            if ($data instanceof Event) {
                $stored = $this->cleanAddress($data->getAttribute('address'));
                if ($stored) {
                    return $stored;
                }
                $latitude = $data->latitude;
                $longitude = $data->longitude;
            } elseif ($device && $device->traccar) {
                $latitude = $device->traccar->lastValidLatitude;
                $longitude = $device->traccar->lastValidLongitude;
            }

            if (!is_numeric($latitude) || !is_numeric($longitude) || ((float) $latitude == 0 && (float) $longitude == 0)) {
                return null;
            }

            try {
                $address = $this->cleanAddress(getGeoAddress($latitude, $longitude));
                if ($address) {
                    return $address;
                }
            } catch (\Throwable $e) {
                // the server geocoder failed: try Google
            }

            return $this->googleAddress($latitude, $longitude);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function googleAddress($latitude, $longitude): ?string
    {
        $key = settings('main_settings.google_maps_key');
        if (empty($key)) {
            return null;
        }

        $response = (new Client(['timeout' => 4, 'connect_timeout' => 3]))->get(
            'https://maps.googleapis.com/maps/api/geocode/json',
            ['query' => ['latlng' => round((float) $latitude, 6) . ',' . round((float) $longitude, 6), 'key' => $key]]
        );
        $json = json_decode((string) $response->getBody(), true);

        if (($json['status'] ?? '') !== 'OK' || empty($json['results']) || !is_array($json['results'])) {
            return null;
        }

        // the first real place, not a plus code ("8Q7X+2F Bogura" says nothing to a customer)
        foreach ($json['results'] as $result) {
            if (!empty($result['formatted_address']) && !in_array('plus_code', $result['types'] ?? [], true)) {
                return $this->cleanAddress($result['formatted_address']);
            }
        }

        return null;
    }

    /** Plain text, without the country at the end (every customer is in Bangladesh); null for "-" or nothing. */
    private function cleanAddress($address): ?string
    {
        if (!is_string($address)) {
            return null;
        }

        $address = trim(strip_tags($address));
        $address = preg_replace('/,\s*Bangladesh$/i', '', $address);

        return ($address === '' || $address === '-') ? null : $address;
    }

    /**
     * MotoTrack: a call alert rings only when it is still true. Otherwise it goes as a normal notification (still shown,
     * no call). Not ringing:
     *  - a power cut without a "powerCut" alarm from the tracker itself
     *  - an old alert (the queue was behind, or it is sent again): older than CALL_ALERT_MAX_AGE
     *  - a power cut that is already over: the tracker sent a newer position that no longer meets the alert's
     *    conditions (for example a short voltage drop while starting the engine)
     * Geofence alerts ring as before.
     */
    private function shouldRing(SendQueue $sendQueue, $device): bool
    {
        try {
            $event = $sendQueue->data;
            $eventTime = $this->eventTime($event);

            if ($eventTime && (time() - strtotime($eventTime)) > self::CALL_ALERT_MAX_AGE) {
                return false;
            }

            if ($sendQueue->type === 'zone_in' || $sendQueue->type === 'zone_out') {
                return true;
            }

            return $this->hasPowerCutAlarm($device, $eventTime)
                && !$this->isPowerBack($event, $device, $eventTime);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * A power cut rings only when the tracker itself sent a "powerCut" alarm around this event. "charge = false" alone
     * is not enough. "alarm" is never carried over from an older position, so it is what the tracker really sent.
     * When it cannot be confirmed (no alarm, no data, lookup failed) there is no call, only the normal notification.
     */
    private function hasPowerCutAlarm($device, ?string $eventTime): bool
    {
        if (!$device || !$eventTime) {
            return false;
        }

        try {
            // from 2 minutes before: the tracker may send the alarm just before the data that matched the alert
            return $device->positions()
                ->where('time', '>=', date('Y-m-d H:i:s', strtotime($eventTime) - 120))
                ->where('other', 'like', '%powercut%')
                ->reorder('time')
                ->limit(50)
                ->get()
                ->contains(function ($position) {
                    return stripos((string) ($position->parameters['alarm'] ?? ''), 'powercut') !== false;
                });
        } catch (\Throwable $e) {
            \Log::warning('Power cut call check failed: ' . $e->getMessage());

            return false;
        }
    }

    /** true when the vehicle's latest position (newer than the alert) no longer meets the power cut alert's conditions. */
    private function isPowerBack($event, $device, ?string $eventTime): bool
    {
        if (!$event instanceof Event || !$device || !$eventTime || !$event->alert_id) {
            return false;
        }

        $latest = $device->positionTraccar();
        if (!$latest || empty($latest->time) || strtotime($latest->time) <= strtotime($eventTime)) {
            return false; // no newer position yet: cannot tell
        }

        $alert = $event->alert;
        if (!$alert) {
            return false;
        }

        $message = mb_strtolower(trim((string) $event->getRawOriginal('message') ?: (string) ($event->getAttributes()['message'] ?? '')));

        foreach ($alert->events_custom as $eventCustom) {
            $customMessage = mb_strtolower(trim((string) $eventCustom->message));
            $isThisOne = $message !== '' ? $customMessage === $message
                : (mb_strpos($customMessage, 'power cut') !== false || mb_strpos($customMessage, 'power disconnect') !== false);
            if (!$isThisOne || empty($eventCustom->conditions) || !is_array($eventCustom->conditions)) {
                continue;
            }
            if ($eventCustom->protocol != '*' && $eventCustom->protocol != $latest->protocol) {
                continue;
            }

            $parameters = $latest->parameters;
            $parameters['speed'] = $device->getSpeed($latest);

            foreach ($eventCustom->conditions as $condition) {
                $value = array_key_exists($condition['tag'], $parameters) ? $parameters[$condition['tag']] : null;
                if ($value === null) {
                    // not reported (an "alarm" is sent only once): look at the charge signal instead
                    return $this->isChargeRestored($device, $latest, $eventTime);
                }
                if (!ConditionService::check($condition['type'], $value, $condition['tag_value'])) {
                    return true; // the condition is no longer met: power is back
                }
            }

            return false; // still met: the power is still cut
        }

        return false;
    }

    /**
     * true only when the data since the alert shows the power going off AND coming back. A "charge = true" alone is not
     * proof: it can be an old value carried over into newer positions (mergeable protocols), and a real cut must ring.
     */
    private function isChargeRestored($device, $latest, string $eventTime): bool
    {
        if (!$this->chargeIs($latest, ['true', '1'])) {
            return false;
        }

        return $device->positions()
            ->where('time', '>=', date('Y-m-d H:i:s', strtotime($eventTime)))
            ->where('time', '<=', date('Y-m-d H:i:s', strtotime($latest->time)))
            ->reorder('time')
            ->limit(50)
            ->get()
            ->contains(function ($position) {
                return $this->chargeIs($position, ['false', '0']);
            });
    }

    private function chargeIs($position, array $values): bool
    {
        $parameters = $position->parameters;

        return isset($parameters['charge']) && in_array(strtolower(trim((string) $parameters['charge'])), $values, true);
    }

    /** Power cut (custom alert worded "power cut" / "power disconnected") or a vehicle entering / leaving a geofence. */
    private function isCallAlert($type, $title): bool
    {
        if ($type === 'zone_out' || $type === 'zone_in') {
            return true;
        }

        $text = mb_strtolower((string) $title);

        return mb_strpos($text, 'power cut') !== false || mb_strpos($text, 'power disconnect') !== false;
    }
}
