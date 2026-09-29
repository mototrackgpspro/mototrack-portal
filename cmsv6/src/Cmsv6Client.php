<?php

namespace Cmsv6;

use GuzzleHttp\Client as HttpClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper around the CMSV6 StandardApiAction HTTP API.
 * Handles login, caches the jsession and re-logs in automatically when it expires.
 */
class Cmsv6Client
{
    const SESSION_CACHE_KEY = 'cmsv6.jsession';

    /** @var HttpClient */
    protected $http;

    protected $config;

    public function __construct(array $config)
    {
        $this->config = $config;
        $this->http = new HttpClient([
            'timeout'     => $config['http_timeout'] ?? 10,
            'http_errors' => false,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Session                                                             */
    /* ------------------------------------------------------------------ */

    public function jsession(bool $fresh = false): string
    {
        if ($fresh) {
            Cache::forget(self::SESSION_CACHE_KEY);
        }

        return Cache::remember(self::SESSION_CACHE_KEY, $this->config['session_ttl'] * 60, function () {
            return $this->login();
        });
    }

    public function login(): string
    {
        $data = $this->raw('login', [
            'account'  => $this->config['account'],
            'password' => $this->config['password'],
        ]);

        if (($data['result'] ?? null) !== 0 || empty($data['jsession'])) {
            throw new Cmsv6Exception('CMSV6 login failed: ' . json_encode($data));
        }

        return $data['jsession'];
    }

    /* ------------------------------------------------------------------ */
    /* API calls                                                           */
    /* ------------------------------------------------------------------ */

    /** Vehicles (with their devices and channel info) visible to the account. */
    public function vehicles(): array
    {
        return $this->call('queryUserVehicle')['vehicles'] ?? [];
    }

    /** Latest status/position for one or more devices. */
    public function deviceStatus(array $devIdnos): array
    {
        if (!$devIdnos) {
            return [];
        }

        return $this->call('getDeviceStatus', [
            'devIdno' => implode(',', $devIdnos),
            'toMap'   => 1, // 1 = WGS84/Google
        ])['status'] ?? [];
    }

    /** Online flags for one or more devices. */
    public function onlineStatus(array $devIdnos): array
    {
        return $this->call('getDeviceOlStatus', [
            'devIdno' => implode(',', $devIdnos),
        ])['onlines'] ?? [];
    }

    /** Recorded video files for a device and day. $location: 1 = device SD/HDD, 2 = storage server. */
    public function videoFiles(string $devIdno, string $date, int $channel = -1, int $location = 1): array
    {
        [$y, $m, $d] = explode('-', $date);

        return $this->call('getVideoFileInfo', [
            'DevIDNO'  => $devIdno,
            'LOC'      => $location,
            'CHN'      => $channel,
            'YEAR'     => $y,
            'MON'      => (int) $m,
            'DAY'      => (int) $d,
            'RECTYPE'  => -1,
            'FILEATTR' => 2,
            'BEG'      => 0,
            'END'      => 86399,
            'ARM1'     => 0,
            'ARM2'     => 0,
            'RES'      => -1,
            'STREAM'   => -1,
            'STORE'    => 0,
        ], 'jsession')['files'] ?? [];
    }

    /**
     * Generic authenticated call. Retries once with a fresh login when the session expired.
     */
    public function call(string $action, array $params = [], string $sessionParam = 'jsession'): array
    {
        $params[$sessionParam] = $this->jsession();
        $data = $this->raw($action, $params);

        if ($this->isSessionError($data)) {
            $params[$sessionParam] = $this->jsession(true);
            $data = $this->raw($action, $params);
        }

        if (($data['result'] ?? null) !== 0) {
            throw new Cmsv6Exception("CMSV6 {$action} failed: " . json_encode($data));
        }

        return $data;
    }

    protected function raw(string $action, array $params): array
    {
        $url = $this->config['api_url'] . '/StandardApiAction_' . $action . '.action';

        try {
            $res = $this->http->get($url, ['query' => $params]);
        } catch (\Throwable $e) {
            throw new Cmsv6Exception("CMSV6 {$action} request error: " . $e->getMessage(), 0, $e);
        }

        $body = (string) $res->getBody();
        $data = json_decode($body, true);

        if (!is_array($data)) {
            Log::warning('[cmsv6] non-JSON response', ['action' => $action, 'status' => $res->getStatusCode(), 'body' => mb_substr($body, 0, 500)]);
            throw new Cmsv6Exception("CMSV6 {$action}: invalid response (HTTP {$res->getStatusCode()})");
        }

        return $data;
    }

    protected function isSessionError(array $data): bool
    {
        return isset($data['result']) && in_array((int) $data['result'], $this->config['session_error_codes'], true);
    }
}
