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
 */
class BkashClient
{
    // bKash blocks the app when it asks for a token too often; library authors report 2 calls an hour
    const TOKEN_CALLS_PER_HOUR = 2;
    const TOKEN_KEEP_MINUTES = 50;          // the token lives 60
    const REFRESH_TOKEN_KEEP_DAYS = 27;     // reported to live 30

    private $config;

    /** @param array $config app_key, app_secret, username, password, environment (sandbox | live) */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    /** The client with the keys saved on Admin > Billing > Payment gateways. */
    public static function fromSettings(): self
    {
        $saved = (array) settings('payments.bkash');
        $config = ['environment' => ($saved['environment'] ?? '') === 'live' ? 'live' : 'sandbox'];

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

    /** @return array|null { statusCode: "0000", paymentID, bkashURL, ... } */
    public function createPayment(float $amount, string $invoice, string $payerReference, string $callbackUrl): ?array
    {
        return $this->call('create', [
            'mode'                  => '0011', // checkout without a saved wallet
            'payerReference'        => $payerReference,
            'callbackURL'           => $callbackUrl,
            'amount'                => number_format($amount, 2, '.', ''),
            'currency'              => 'BDT',
            'intent'                => 'sale',
            'merchantInvoiceNumber' => $invoice,
        ]);
    }

    /** Takes the money of a payment the customer approved. Never repeat it after a null answer: use queryPayment(). */
    public function executePayment(string $paymentId): ?array
    {
        return $this->call('execute', ['paymentID' => $paymentId]);
    }

    /** @return array|null { transactionStatus: "Initiated"|"Completed", trxID, amount, currency, merchantInvoice... } */
    public function queryPayment(string $paymentId): ?array
    {
        return $this->call('payment/status', ['paymentID' => $paymentId]);
    }

    private function call(string $path, array $body): ?array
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
            'paymentID'     => $data['paymentID'] ?? ($body['paymentID'] ?? null),
            'invoice'       => $body['merchantInvoiceNumber'] ?? null,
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
        return $this->post($this->url($path), ['Authorization: ' . $token, 'X-APP-Key: ' . $this->config['app_key']], $body);
    }

    private function url(string $path): string
    {
        return config('bkash.hosts.' . $this->environment()) . '/' . config('bkash.version') . '/tokenized/checkout/' . $path;
    }

    /**
     * One token for every server and request, kept in the shared cache. Only one request at a time asks bKash for it.
     */
    private function token(bool $wasRefused = false): ?string
    {
        $key = 'bkash_' . md5($this->environment() . '|' . $this->config['app_key'] . '|' . $this->config['username']);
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
        $refresh = $this->savedToken($key . '_refresh');
        $attempts = $refresh ? ['token/refresh', 'token/grant'] : ['token/grant'];

        foreach ($attempts as $path) {
            Cache::add($key . '_calls', 0, now()->addHour());

            if (Cache::increment($key . '_calls') > self::TOKEN_CALLS_PER_HOUR) {
                Log::error('bKash: token not requested, the limit of ' . self::TOKEN_CALLS_PER_HOUR . ' calls an hour is reached');

                return null;
            }

            $body = ['app_key' => $this->config['app_key'], 'app_secret' => $this->config['app_secret']];
            if ($path === 'token/refresh') {
                $body['refresh_token'] = $refresh;
            }

            $answer = $this->post($this->url($path), [
                'username: ' . $this->config['username'],
                'password: ' . $this->config['password'],
            ], $body);
            $data = $answer['data'];

            if (!empty($data['id_token'])) {
                Cache::put($key . '_token', Crypt::encryptString($data['id_token']), now()->addMinutes(self::TOKEN_KEEP_MINUTES));
                if (!empty($data['refresh_token'])) {
                    Cache::put($key . '_refresh', Crypt::encryptString($data['refresh_token']), now()->addDays(self::REFRESH_TOKEN_KEEP_DAYS));
                }

                return $data['id_token'];
            }

            // never log the body here: it holds the keys / tokens
            Log::error('bKash: ' . $path . ' failed', [
                'http'          => $answer['http'],
                'statusCode'    => $data['statusCode'] ?? null,
                'statusMessage' => $data['statusMessage'] ?? ($data['message'] ?? null),
            ]);
            Cache::forget($key . '_refresh');
        }

        return null;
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
