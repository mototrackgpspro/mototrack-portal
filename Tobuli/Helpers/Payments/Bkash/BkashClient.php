<?php

namespace Tobuli\Helpers\Payments\Bkash;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Tobuli\Helpers\Payments\PaymentOptions;

/**
 * MotoTrack: the calls to bKash. Nothing here knows about orders or vehicles (see BkashGateway).
 *
 * Every call returns bKash's answer as an array, or null when there is no clear answer (timeout, no connection, HTTP 5xx,
 * not JSON). Null means "unknown", never "not paid".
 *
 * Works with both API versions of bKash (config/bkash.php). Answers of v2 are given back with the field names of v1.
 */
class BkashClient
{
    // bKash blocks the app when it asks for a token too often; library authors report 2 calls an hour
    const TOKEN_CALLS_PER_HOUR = 2;
    const TOKEN_KEEP_MINUTES = 50;          // the token lives 60
    const REFRESH_TOKEN_KEEP_DAYS = 27;     // reported to live 30

    private $config;

    /** @param array $config app_key, app_secret, username, password, environment (sandbox | live), version, verified */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /** The client with the keys saved on Admin > Billing > Payment gateways. */
    public static function fromSettings(): self
    {
        $saved = (array) settings('payments.bkash');
        $config = [
            'environment' => ($saved['environment'] ?? '') === 'live' ? 'live' : 'sandbox',
            'version'     => $saved['version'] ?? 'v1',
            'verified'    => $saved['verified'] ?? '',
        ];

        foreach (['app_key', 'app_secret', 'username', 'password'] as $name) {
            $config[$name] = PaymentOptions::reveal($saved[$name] ?? '');
        }

        return new static($config);
    }

    public function isConfigured(): bool
    {
        foreach (['app_key', 'app_secret', 'username', 'password'] as $name) {
            if (empty($this->config[$name])) {
                return false;
            }
        }

        return true;
    }

    public function environment(): string
    {
        return $this->config['environment'] === 'live' ? 'live' : 'sandbox';
    }

    public function isSandbox(): bool
    {
        return $this->environment() === 'sandbox';
    }

    /** Did bKash accept exactly these keys in this environment (see verify)? Customers see bKash only then. */
    public function isVerified(): bool
    {
        return $this->isConfigured() && hash_equals($this->fingerprint(), (string) ($this->config['verified'] ?? ''));
    }

    /**
     * Ask bKash for a token with the saved keys, on both API versions until one accepts them. Always a new token: an
     * older one that still works says nothing about keys that were just changed.
     *
     * @return array ['ok' => bool, 'version' => string, 'fingerprint' => string, 'message' => string] message: why not
     */
    public function verify(): array
    {
        $first = $this->version();
        $refused = [];

        foreach (array_unique([$first, 'v1', 'v2']) as $version) {
            $this->config['version'] = $version;

            if (!$this->mayAskForToken()) {
                $refused[] = 'bKash allows ' . self::TOKEN_CALLS_PER_HOUR . ' checks an hour, so nothing more was tried. Save again in an hour.';
                break;
            }

            $answer = $this->grantToken('grant');

            if ($answer['token']) {
                return ['ok' => true, 'version' => $version, 'fingerprint' => $this->fingerprint(), 'message' => ''];
            }

            $refused[] = 'API ' . $version . ': ' . $answer['message'];
        }

        $this->config['version'] = $first;

        return ['ok' => false, 'version' => $first, 'fingerprint' => '', 'message' => implode('; ', $refused)];
    }

    /** Changes when any key or the environment changes. One way: the keys cannot be read from it. */
    private function fingerprint(): string
    {
        return hash_hmac('sha256', $this->keysAsText(), (string) config('app.key'));
    }

    private function keysAsText(): string
    {
        return implode('|', [
            $this->environment(), $this->config['app_key'], $this->config['app_secret'], $this->config['username'], $this->config['password'],
        ]);
    }

    public function version(): string
    {
        return ($this->config['version'] ?? '') === 'v2' ? 'v2' : 'v1';
    }

    /** @return array|null { statusCode: "0000", paymentID, bkashURL, ... } */
    public function createPayment(float $amount, string $invoice, string $payerReference, string $callbackUrl): ?array
    {
        $body = [
            'payerReference'        => $payerReference,
            'callbackURL'           => $callbackUrl,
            'amount'                => number_format($amount, 2, '.', ''),
            'currency'              => 'BDT',
            'intent'                => 'sale',
            'merchantInvoiceNumber' => $invoice,
        ];

        if ($this->version() === 'v1') {
            $body['mode'] = '0011'; // checkout without a saved wallet
        }

        return $this->call('create', $body, $invoice);
    }

    /** Takes the money of a payment the customer approved. Never repeat it after a null answer: use queryPayment(). */
    public function executePayment(string $paymentId): ?array
    {
        return $this->call('execute', [$this->paymentIdField() => $paymentId], $paymentId);
    }

    /** @return array|null { transactionStatus: "Initiated"|"Completed", trxID, amount, currency, merchantInvoice... } */
    public function queryPayment(string $paymentId): ?array
    {
        return $this->call('query', [$this->paymentIdField() => $paymentId], $paymentId);
    }

    private function paymentIdField(): string
    {
        return $this->version() === 'v2' ? 'paymentId' : 'paymentID';
    }

    /**
     * @param string $path create | execute | query
     * @param string $about our invoice or bKash's payment id, for the log
     */
    private function call(string $path, array $body, string $about): ?array
    {
        $token = $this->token();

        if (!$token) {
            return null;
        }

        $answer = $this->send($path, $body, $token);

        // the saved token was refused: get a new one and try once more (bKash did nothing with a 401)
        if ($answer['http'] === 401 && ($token = $this->token(true))) {
            $answer = $this->send($path, $body, $token);
        }

        $data = $answer['data'];

        Log::info('bKash: ' . $path, [
            'http'          => $answer['http'],
            'about'         => $about,
            'paymentID'     => $data['paymentID'] ?? null,
            'status'        => $data['transactionStatus'] ?? null,
            'trxID'         => $data['trxID'] ?? null,
            'statusCode'    => $data['statusCode'] ?? ($data['errorCode'] ?? null),
            'statusMessage' => $data['statusMessage'] ?? ($data['errorMessage'] ?? ($data['message'] ?? null)),
        ]);

        // only an answer of the payment system itself counts; {"message": "Endpoint request timed out"} does not
        $isAnswer = is_array($data) && (isset($data['statusCode']) || isset($data['errorCode']) || isset($data['transactionStatus']));

        return $isAnswer && $answer['http'] < 500 ? $data : null;
    }

    private function send(string $path, array $body, string $token): array
    {
        $answer = $this->post($this->url($path), ['Authorization: ' . $token, 'X-APP-Key: ' . $this->config['app_key']], $body);
        $answer['data'] = self::withV1Names($answer['data']);

        return $answer;
    }

    /** v2 uses other names for the same fields: add the v1 names, which the rest of the code reads. */
    public static function withV1Names(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        $names = [
            'paymentId'      => 'paymentID',
            'trxId'          => 'trxID',
            'bKashURL'       => 'bkashURL',
            'payerAccount'   => 'customerMsisdn',
            'externalCode'   => 'statusCode',
            'errorMessageEn' => 'statusMessage',
        ];

        foreach ($names as $v2 => $v1) {
            if (isset($data[$v2]) && !isset($data[$v1])) {
                $data[$v1] = $data[$v2];
            }
        }

        return $data;
    }

    private function url(string $path): string
    {
        $version = config('bkash.versions.' . $this->version());

        return config('bkash.hosts.' . $this->environment()) . $version['base'] . $version['paths'][$path];
    }

    /**
     * One token for every server and request, kept in the shared cache. Only one request at a time asks bKash for it.
     */
    private function token(bool $wasRefused = false): ?string
    {
        $key = $this->cacheKey();
        $saved = $this->savedToken($key . '_token');

        if ($saved && !$wasRefused) {
            return $saved;
        }

        try {
            return Cache::lock($key . '_lock', 70)->block(40, function () use ($key, $saved, $wasRefused) {
                // another request got a new one while this one waited
                $now = $this->savedToken($key . '_token');
                if ($now && !($wasRefused && $now === $saved)) {
                    return $now;
                }

                return $this->requestToken($key);
            });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            Log::warning('bKash: no token, another request is still waiting for one');

            return null;
        }
    }

    private function requestToken(string $key): ?string
    {
        $attempts = $this->savedToken($key . '_refresh') ? ['refresh', 'grant'] : ['grant'];

        foreach ($attempts as $path) {
            if (!$this->mayAskForToken()) {
                return null;
            }

            $answer = $this->grantToken($path);

            if ($answer['token']) {
                return $answer['token'];
            }
        }

        return null;
    }

    /**
     * One call to bKash for a token; a token we get is saved.
     *
     * @param string $path grant | refresh
     * @return array ['token' => string|null, 'message' => string] message: why not, safe to show to the admin
     */
    private function grantToken(string $path): array
    {
        $key = $this->cacheKey();
        $body = ['app_key' => $this->config['app_key'], 'app_secret' => $this->config['app_secret']];

        if ($path === 'refresh') {
            $body['refresh_token'] = $this->savedToken($key . '_refresh');
        }

        $answer = $this->post($this->url($path), [
            'username: ' . $this->config['username'],
            'password: ' . $this->config['password'],
        ], $body);
        $data = self::withV1Names($answer['data']);
        $token = $data['id_token'] ?? ($data['idToken'] ?? null);

        if ($token) {
            Cache::put($key . '_token', Crypt::encryptString($token), now()->addMinutes(self::TOKEN_KEEP_MINUTES));

            $refresh = $data['refresh_token'] ?? ($data['refreshToken'] ?? null);
            if ($refresh) {
                Cache::put($key . '_refresh', Crypt::encryptString($refresh), now()->addDays(self::REFRESH_TOKEN_KEEP_DAYS));
            }

            return ['token' => $token, 'message' => ''];
        }

        $message = $answer['http'] === 0
            ? 'no connection to bKash'
            : trim(($data['statusCode'] ?? '') . ' ' . ($data['statusMessage'] ?? ($data['message'] ?? 'no clear answer'))) . ' (HTTP ' . $answer['http'] . ')';

        // never log the body here: it holds the keys / tokens
        Log::error('bKash: token ' . $path . ' failed', ['version' => $this->version(), 'message' => $message]);
        Cache::forget($key . '_refresh');

        return ['token' => null, 'message' => $message];
    }

    /** All keys are in it: a token of old keys is never used after a key was changed. */
    private function cacheKey(): string
    {
        return 'bkash_' . $this->version() . '_' . hash('sha256', $this->keysAsText());
    }

    /** bKash's limit is for the merchant app, so a corrected secret does not start a new count. */
    private function mayAskForToken(): bool
    {
        $key = 'bkash_calls_' . md5($this->version() . '|' . $this->environment() . '|' . $this->config['app_key'] . '|' . $this->config['username']);
        Cache::add($key, 0, now()->addHour());

        if (Cache::increment($key) > self::TOKEN_CALLS_PER_HOUR) {
            Log::error('bKash: token not requested, the limit of ' . self::TOKEN_CALLS_PER_HOUR . ' calls an hour is reached');

            return false;
        }

        return true;
    }

    /** Lengths only, to spot an empty, cut off or swapped field without showing a key. */
    public function keyLengths(): array
    {
        return array_map('strlen', array_intersect_key($this->config, array_flip(['app_key', 'app_secret', 'username', 'password'])));
    }

    private function savedToken(string $key): ?string
    {
        $value = Cache::get($key);

        try {
            return $value ? Crypt::decryptString($value) : null;
        } catch (\Throwable $e) {
            return null; // saved by a server with another APP_KEY
        }
    }

    /** @return array ['http' => int (0 = no answer), 'data' => array|null] */
    protected function post(string $url, array $headers, array $body): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER     => array_merge(['Content-Type: application/json', 'Accept: application/json'], $headers),
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_SLASHES),
        ]);

        $answer = curl_exec($ch);
        $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($answer === false) {
            Log::error('bKash: no connection', ['url' => $url, 'error' => curl_error($ch)]);
            $http = 0;
        }

        $data = is_string($answer) ? json_decode($answer, true) : null;

        return ['http' => $http, 'data' => is_array($data) ? $data : null];
    }
}
