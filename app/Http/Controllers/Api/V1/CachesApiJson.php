<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Support\Facades\Cache;

/**
 * MotoTrack: short server-side cache for the app's read-only GET endpoints.
 *
 * The finished JSON text of a successful (HTTP 200) answer is kept for 10 minutes, per user and per set of query
 * parameters, and sent back byte-for-byte, so the output is identical to an uncached call. Errors (404, 422 ...)
 * are never cached. Add ?refresh=1 to a request to skip the cache and store the fresh answer.
 * $stamp (optional) is added to the key: when it changes, the old cached answer is no longer used.
 * If the cache store is down the request is simply answered without it.
 */
trait CachesApiJson
{
    protected function cachedJson($name, callable $build, $ttl = 600, $stamp = '')
    {
        try {
            $query = request()->except(['refresh']);
            ksort($query);

            $key = 'api:v1:' . $name . ':' . ($this->user ? (int) $this->user->id : 0) . ':' . md5(json_encode($query)) . ($stamp !== '' ? ':' . $stamp : '');

            if (!request()->boolean('refresh')) {
                $hit = Cache::get($key);

                if (is_string($hit) && $hit !== '') {
                    return response($hit, 200, ['Content-Type' => 'application/json']);
                }
            }
        } catch (\Throwable $e) {
            return $build();
        }

        $response = $build();

        try {
            if (method_exists($response, 'getStatusCode') && $response->getStatusCode() === 200) {
                Cache::put($key, $response->getContent(), $ttl);
            }
        } catch (\Throwable $e) {
            // not cached - the answer is still returned
        }

        return $response;
    }
}
