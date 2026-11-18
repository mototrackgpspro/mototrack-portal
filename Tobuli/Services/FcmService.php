<?php

namespace Tobuli\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\RequestOptions;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Response;
use Tobuli\Entities\FcmToken;
use Tobuli\Entities\FcmTokenableInterface;
use Tobuli\Helpers\FirebaseConfig;

class FcmService
{
    private FirebaseConfig $firebaseConfig;
    private Client $client;
    private string $firebaseUrl;

    public function __construct()
    {
        $this->firebaseConfig = new FirebaseConfig();
    }

    public function setFcmToken(FcmTokenableInterface $tokenable, string $fcmToken)
    {
        // A phone token belongs to one owner only: remove it from everyone else,
        // so the phone stops getting other accounts' alerts
        $ownIds = $tokenable->fcmTokens()->where('token', $fcmToken)->pluck('id');

        // MotoTrack: a user with push notifications disabled keeps no phone token (the phone is still freed from
        // other accounts above/below, so it does not get their alerts either)
        if (self::pushDisabled($tokenable)) {
            FcmToken::where('token', $fcmToken)->delete();
            return;
        }

        FcmToken::where('token', $fcmToken)
            ->whereNotIn('id', $ownIds)
            ->delete();

        $token = $tokenable->fcmTokens()->firstOrNew(['token' => $fcmToken]);
        $token->save();
    }

    /**
     * @param Model&FcmTokenableInterface $tokenable
     */
    public function send($tokenable, $title, $body, array $data = [])
    {
        if (!$tokenable instanceof FcmTokenableInterface) {
            return;
        }

        // MotoTrack: the user turned push notifications off ("Disable push notifications" in the edit user form)
        if (self::pushDisabled($tokenable)) {
            return;
        }

        $tokens = $tokenable->fcmTokens->pluck('token')->toArray();

        if (!$tokens) {
            return;
        }

        $payload = array_merge($data, ['title' => $title, 'content' => $body]);

        $this->sendToTokens($tokens, $title, $body, $payload);
    }

    /** MotoTrack: true when this owner (a user) has push notifications switched off */
    public static function pushDisabled($tokenable): bool
    {
        return $tokenable instanceof \Tobuli\Entities\User && (bool) ($tokenable->push_disabled ?? false);
    }

    public function sendToTokens(array $tokens, string $title, string $body, ?array $payloadData = null): void
    {
        $message = $this->buildMessage($title, $body, $payloadData);

        if ($this->firebaseConfig->isCustomConfig()) {
            $this->sendDirect($tokens, $message);
            return;
        }

        // user has custom config but did not upload firebase-config.json yet
        if (config('fcm.http.sender_id')) {
            return;
        }

        $this->sendViaBridge($tokens, $message);
    }

    private function sendDirect(array $tokens, array $message): void
    {
        $firstError = null;

        foreach ($tokens as $token) {
            $message['message']['token'] = $token;

            try {
                $this->getClient()->post($this->getFirebaseUrl(), [
                    RequestOptions::JSON => $message,
                    RequestOptions::HEADERS => ['Authorization' => 'Bearer ' . $this->firebaseConfig->getAccessToken()],
                ]);
            } catch (ClientException $exception) {
                $data = json_decode($exception->getResponse()->getBody()->getContents(), true) ?? [];

                // MotoTrack: one bad phone never stops the user's other phones: remember the error, go on
                if (!$this->handleSendError($token, $exception->getCode(), $data)) {
                    $firstError = $firstError ?? $exception;
                }
            }
        }

        if ($firstError) {
            throw $firstError;
        }
    }

    private function sendViaBridge(array $tokens, array $message): void
    {
        $firstError = null;

        foreach ($tokens as $token) {
            $message['message']['token'] = $token;

            try {
                $this->getClient()->post(config('fcm.http.bridge_url'), [
                    RequestOptions::JSON => $message,
                ])->getBody()->getContents();
            } catch (ClientException $exception) {
                $data = json_decode($exception->getResponse()->getBody()->getContents(), true) ?? [];

                // MotoTrack: one bad phone never stops the user's other phones: remember the error, go on
                if (!$this->handleSendError($token, $exception->getCode(), $data)) {
                    $firstError = $firstError ?? $exception;
                }
            }
        }

        if ($firstError) {
            throw $firstError;
        }
    }

    private function handleSendError(string $token, int $code, $data): bool
    {
        if (!is_array($data)) {
            $data = (array)$data;
        }

        if ($code === Response::HTTP_UNPROCESSABLE_ENTITY) {
            $invalidToken = isset($data['message.token']);

            if ($invalidToken) {
                FcmToken::where('token', $token)->delete();
            }

            return $invalidToken && count($data) === 1;
        }

        // MotoTrack: the message is error.message. It was read from error.details (where it never is), so a token
        // that is "not a valid FCM registration token" was never removed and stopped the whole send.
        $msg = (string) ($data['error']['message'] ?? '');

        // no details: an unusable token is still recognised by the message / status
        if (!isset($data['error']['details']) || !is_array($data['error']['details'])) {
            if (stripos($msg, 'registration token') !== false || ($data['error']['status'] ?? '') === 'NOT_FOUND') {
                FcmToken::where('token', $token)->delete();
                return true;
            }

            return false;
        }

        $data = $data['error']['details'];

        $badToken = false;
        $otherError = false;

        foreach ($data as $details) {
            // entries without errorCode (e.g. google.rpc.BadRequest "message.token" field violation) only describe it
            if (!is_array($details) || !isset($details['errorCode'])) {
                continue;
            }

            $code = $details['errorCode'];

            // https://firebase.google.com/docs/reference/fcm/rest/v1/ErrorCode
            switch (true) {
                case $code === 'INVALID_ARGUMENT' && stripos($msg, 'registration token') !== false:
                case $code === 'UNREGISTERED':
                case $code === 'SENDER_ID_MISMATCH':
                    $badToken = true;
                    break;
                default:
                    $otherError = true;
            }
        }

        // a phone token Firebase does not accept any more (app removed, logged out, other Firebase project): removed,
        // so it is not tried again; the user's other phones still get the push
        if ($badToken) {
            FcmToken::where('token', $token)->delete();
        }

        return $badToken && !$otherError;
    }

    private function buildMessage(string $title, string $body, ?array $payloadData = null): array
    {
        $message = [
            'token' => null,
            'notification' => [
                'title' => $title,
                'body' => $body,
            ],
        ];

        if ($payloadData) {
            $message['data'] = $payloadData;
        }

        if (isset($message['data'])) {
            array_walk($message['data'], function (&$value) {
                if (is_string($value)) {
                    return;
                }

                if (is_scalar($value)) {
                    $value = (string)$value;
                } else {
                    $value = json_encode($value);
                }
            });
        }

        $channelId = config('fcm.channel_id');
        $sound = config('fcm.sound');
        // How long Firebase keeps trying to deliver a push to a phone that is off, asleep or without internet.
        // It was 20 minutes, so alerts that happened while the phone slept were thrown away and never reached the
        // notification drawer. 24 hours keeps them. https://firebase.google.com/docs/cloud-messaging/concept-options#ttl
        $ttl = 24 * 60 * 60;

        $message['android']['ttl'] = $ttl . 's';
        // High priority: delivered at once even when the phone is in Doze / battery saving. With normal priority
        // Android holds alerts back and can drop them. https://firebase.google.com/docs/cloud-messaging/android/message-priority
        $message['android']['priority'] = 'high';
        $message['apns']['headers'] = ['apns-expiration' => (string)(time() + $ttl)];

        $android = array_filter([
            'sound' => $sound,
            'channel_id' => $channelId,
        ]);

        if ($android) {
            $message['android']['notification'] = $android;
        }

        // MotoTrack app call alerts (power cut, geofence out; see PushNotification): sent data-only. A push with a
        // notification part is drawn by Android without waking the app, so the app could not ring like a call.
        // The app draws the drawer notification for these itself.
        if (($payloadData['data_only'] ?? null) === '1') {
            unset($message['notification'], $message['android']['notification']);
        }

        $apple = array_filter(['sound' => $sound]);

        if ($apple) {
            $message['apns']['payload'] = ['aps' => $apple];
        }

        // web push (browser) notifications: show the MotoTrack logo
        // tag: one id per alert/message. The browser keeps only ONE notification per tag, so a second
        // copy of the same alert (open web app popup, old leftover token) replaces the first instead of stacking.
        // Alerts pass `notification_tag` (mt-event-{id}), the web app uses the same tag for its own popup.
        $message['webpush']['notification'] = [
            'icon' => rtrim(config('app.url'), '/') . '/images/push-icon.png',
            'tag'  => $payloadData['notification_tag'] ?? ('mt-' . uniqid('', true)),
        ];

        return ['message' => $message];
    }

    private function getFirebaseUrl(): string
    {
        if (isset($this->firebaseUrl)) {
            return $this->firebaseUrl;
        }

        $projectId = $this->firebaseConfig->getCustomConfig()['project_id'] ?? '';

        return $this->firebaseUrl = "v1/projects/$projectId/messages:send";
    }

    private function getClient(): Client
    {
        if (isset($this->client)) {
            return $this->client;
        }

        $uri = $this->firebaseConfig->isCustomConfig()
            ? 'https://fcm.googleapis.com'
            : null;

        // client does not handle access token without providing base_uri
        return $this->client = new Client(array_filter(['base_uri' => $uri]));
    }
}