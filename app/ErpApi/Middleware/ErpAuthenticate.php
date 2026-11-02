<?php

namespace App\ErpApi\Middleware;

use App\ErpApi\Models\ErpToken;
use App\ErpApi\Support\ErpApiException;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * Needs "Authorization: Bearer <access_token>" (from POST /erp-api/v1/auth/token).
 * Also applies the per-client rate limit.
 */
class ErpAuthenticate
{
    public function handle($request, Closure $next)
    {
        $plain = $request->bearerToken();

        if (!$plain) {
            throw new ErpApiException('TOKEN_MISSING', 'Send the header Authorization: Bearer <access_token>.', 401);
        }

        $token = ErpToken::with('client.user')
            ->where('token_hash', ErpToken::hash($plain))
            ->where('type', 'access')
            ->first();

        if (!$token || $token->revoked_at) {
            throw new ErpApiException('TOKEN_INVALID', 'The access token is not valid.', 401);
        }

        if (strtotime($token->expires_at) <= time()) {
            throw new ErpApiException('TOKEN_EXPIRED', 'The access token has expired. Get a new one with POST /erp-api/v1/auth/refresh.', 401);
        }

        $client = $token->client;

        if (!$client || !$client->active || !$client->user) {
            throw new ErpApiException('CLIENT_DISABLED', 'This API client is disabled.', 403);
        }

        // rate limit: requests per minute per client
        $limit = max(1, (int)$client->rate_limit_per_min);
        $key   = 'erp_rate:' . $client->id . ':' . date('YmdHi');

        Cache::add($key, 0, 120);
        $count = Cache::increment($key);

        if ($count > $limit) {
            throw new ErpApiException(
                'RATE_LIMITED',
                "Too many requests. Limit: {$limit} per minute.",
                429,
                ['Retry-After' => 60 - (int)date('s')]
            );
        }

        $request->attributes->set('erp_client', $client);

        $response = $next($request);

        $response->headers->set('X-RateLimit-Limit', (string)$limit);
        $response->headers->set('X-RateLimit-Remaining', (string)max(0, $limit - $count));

        return $response;
    }
}
