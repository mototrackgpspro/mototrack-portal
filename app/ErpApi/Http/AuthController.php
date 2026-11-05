<?php

namespace App\ErpApi\Http;

use App\ErpApi\Models\ErpClient;
use App\ErpApi\Models\ErpToken;
use App\ErpApi\Support\ErpApiException;
use App\ErpApi\Support\ErpSafe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * POST /erp-api/v1/auth/token    client_id + client_secret -> access token (4 h) + refresh token (30 days)
 * POST /erp-api/v1/auth/refresh  refresh_token -> new access token + new refresh token
 */
class AuthController extends BaseController
{
    const ACCESS_TTL  = 14400;     // 4 hours (the ERP asked for at least 2)
    const REFRESH_TTL = 2592000;   // 30 days

    public function token(Request $request)
    {
        $this->throttle($request);

        $clientId = trim((string)$request->input('client_id'));
        $secret   = (string)$request->input('client_secret');

        if ($clientId === '' || $secret === '') {
            throw new ErpApiException('INVALID_PARAMETER', 'client_id and client_secret are required.', 422);
        }

        // wrong secrets for one client_id: 10 per minute, whatever address they come from (before the slow hash check)
        $failKey = 'erp_auth_fail:' . md5($clientId) . ':' . date('YmdHi');

        if ((int)Cache::get($failKey, 0) >= 10) {
            throw new ErpApiException('RATE_LIMITED', 'Too many failed logins for this client. Try again in a minute.', 429, ['Retry-After' => 60 - (int)date('s')]);
        }

        $client = ErpClient::where('client_id', $clientId)->first();

        if (!$client || !Hash::check($secret, $client->client_secret_hash)) {
            Cache::add($failKey, 0, 120);
            Cache::increment($failKey);

            throw new ErpApiException('INVALID_CREDENTIALS', 'client_id or client_secret is wrong.', 401);
        }

        if (!$client->active) {
            throw new ErpApiException('CLIENT_DISABLED', 'This API client is disabled.', 403);
        }

        return response()->json($this->issue($client));
    }

    public function refresh(Request $request)
    {
        $this->throttle($request);

        $plain = (string)$request->input('refresh_token');

        if ($plain === '') {
            throw new ErpApiException('INVALID_PARAMETER', 'refresh_token is required.', 422);
        }

        $row = ErpToken::with('client')->where('token_hash', ErpToken::hash($plain))->where('type', 'refresh')->first();

        if (!$row || $row->revoked_at) {
            throw new ErpApiException('TOKEN_INVALID', 'The refresh token is not valid.', 401);
        }

        if (strtotime($row->expires_at) <= time()) {
            throw new ErpApiException('TOKEN_EXPIRED', 'The refresh token has expired. Log in again with POST /erp-api/v1/auth/token.', 401);
        }

        if (!$row->client || !$row->client->active) {
            throw new ErpApiException('CLIENT_DISABLED', 'This API client is disabled.', 403);
        }

        // a refresh token works once: it is replaced by the new pair
        $row->revoked_at = date('Y-m-d H:i:s');
        $row->save();

        return response()->json($this->issue($row->client));
    }

    private function issue(ErpClient $client): array
    {
        // clean up tokens that ended more than a day ago
        ErpToken::where('client_pk', $client->id)->where('expires_at', '<', date('Y-m-d H:i:s', time() - 86400))->delete();

        $access  = 'erpa_' . Str::random(48);
        $refresh = 'erpr_' . Str::random(48);

        ErpToken::create([
            'client_pk' => $client->id, 'type' => 'access',
            'token_hash' => ErpToken::hash($access), 'expires_at' => date('Y-m-d H:i:s', time() + self::ACCESS_TTL),
        ]);
        ErpToken::create([
            'client_pk' => $client->id, 'type' => 'refresh',
            'token_hash' => ErpToken::hash($refresh), 'expires_at' => date('Y-m-d H:i:s', time() + self::REFRESH_TTL),
        ]);

        return [
            'token_type'         => 'Bearer',
            'access_token'       => $access,
            'expires_in'         => self::ACCESS_TTL,
            'expires_at'         => gmdate('Y-m-d\TH:i:s\Z', time() + self::ACCESS_TTL),
            'refresh_token'      => $refresh,
            'refresh_expires_in' => self::REFRESH_TTL,
        ];
    }

    /** login attempts: 20 per minute per IP */
    private function throttle(Request $request): void
    {
        $key = 'erp_auth:' . ErpSafe::clientIp($request) . ':' . date('YmdHi');

        Cache::add($key, 0, 120);

        if (Cache::increment($key) > 20) {
            throw new ErpApiException('RATE_LIMITED', 'Too many login attempts. Try again in a minute.', 429, ['Retry-After' => 60 - (int)date('s')]);
        }
    }
}
