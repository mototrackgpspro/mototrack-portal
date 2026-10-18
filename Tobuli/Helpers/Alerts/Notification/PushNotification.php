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
use Tobuli\Services\FcmService;

class PushNotification extends AbstractNotification implements InputAwareInterface, SendingInterface
{
    use InputInitTrait;

    private bool $defaultInputActive = true;
    private ?string $defaultInputValue = null;
    private FcmService $fcmService;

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
                break;
        }

        $data = $sendQueue->data ? $sendQueue->data->toArray() : [];

        // The vehicle, for the MotoTrack app's call screen (name big, plate under it). FCM data values are text.
        if ($device) {
            $data['vehicle_name'] = (string) $device->name;
            $data['plate_number'] = (string) ($device->plate_number ?? '');
        }

        // MotoTrack app: power cut and geofence in / out ring the phone like a call (each kind has its own switch and
        // recorded message in the app). These go data-only (FcmService), so
        // the app is woken up even when closed; `body` is sent because a data-only push has no notification text.
        if ($this->isCallAlert($sendQueue->type, $title)) {
            $data['call_alert'] = '1';
            $data['data_only'] = '1';
            $data['body'] = $body;
        }

        // same tag as the web app's own popup for this event (web-push.js), so the browser shows it once
        if ($sendQueue->data instanceof Event && $sendQueue->data->id) {
            $data['notification_tag'] = 'mt-event-' . $sendQueue->data->id;
        }

        try {
            $this->fcmService->send($sendQueue->user, $title, $body, $data);
        } catch (ConnectException | ClientException | ServerException $e) {
            throw new SendException($e->getMessage(), $e->getCode(), $e);
        }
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
