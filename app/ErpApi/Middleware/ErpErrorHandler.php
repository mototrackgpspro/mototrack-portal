<?php

namespace App\ErpApi\Middleware;

use App\ErpApi\Support\ErpApiException;
use Closure;

/**
 * Every ERP API answer is JSON, also on errors, and a call never hangs: it is cut after 9 seconds
 * with a JSON error (the ERP asked for an answer within 10 seconds).
 */
class ErpErrorHandler
{
    const TIME_LIMIT = 9;
    const MAX_BODY   = 10240;

    public function handle($request, Closure $next)
    {
        @set_time_limit(self::TIME_LIMIT);

        // the API only needs tiny JSON bodies: refuse anything big before it is read
        if ((int)$request->headers->get('Content-Length') > self::MAX_BODY || strlen((string)$request->getContent()) > self::MAX_BODY) {
            return self::error('PAYLOAD_TOO_LARGE', 'The request body can be at most 10 KB.', 413);
        }

        // PHP kills a script that is too slow without any exception: answer with JSON ourselves
        register_shutdown_function(function () {
            $e = error_get_last();

            if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                if (!headers_sent()) {
                    http_response_code(stripos($e['message'], 'Maximum execution time') !== false ? 504 : 500);
                    header('Content-Type: application/json');
                }
                $timeout = stripos($e['message'], 'Maximum execution time') !== false;
                echo json_encode(['error' => [
                    'code'    => $timeout ? 'TIMEOUT' : 'INTERNAL_ERROR',
                    'message' => $timeout ? 'The request took too long. Use a smaller time range.' : 'Unexpected server error.',
                ]]);
            }
        });

        try {
            $response = $next($request);
        } catch (ErpApiException $e) {
            return self::error($e->errorCode, $e->getMessage(), $e->status, $e->headers);
        } catch (\Throwable $e) {
            try {
                report($e);
            } catch (\Throwable $ignore) {
            }

            return self::error('INTERNAL_ERROR', 'Unexpected server error.', 500);
        }

        // Laravel's middleware pipeline catches controller exceptions and attaches them to $response->exception
        if (!empty($response->exception)) {
            $e = $response->exception;

            if ($e instanceof ErpApiException) {
                return self::error($e->errorCode, $e->getMessage(), $e->status, $e->headers);
            }

            return self::error('INTERNAL_ERROR', 'Unexpected server error.', 500);
        }

        return $response;
    }

    public static function error(string $code, string $message, int $status, array $headers = [])
    {
        return response()->json(['error' => ['code' => $code, 'message' => $message]], $status, $headers);
    }
}
