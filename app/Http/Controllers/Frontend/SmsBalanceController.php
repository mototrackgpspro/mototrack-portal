<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

/**
 * SMS gateway balance for the admin top bar. The API key stays on the server.
 */
class SmsBalanceController extends Controller
{
    const CACHE_KEY = 'sms_balance.value';

    public function show()
    {
        abort_unless(Auth::user()->isAdmin(), 403);

        $balance = Cache::get(self::CACHE_KEY);

        if ($balance === null) {
            $balance = $this->fetch();
            // good answer: kept 5 minutes; failure: retried after 1 minute
            Cache::put(self::CACHE_KEY, $balance, now()->addMinutes($balance === false ? 1 : 5));
        }

        if (!is_numeric($balance)) {
            return response()->json(['status' => 0]);
        }

        return response()->json([
            'status'  => 1,
            'balance' => number_format((float) $balance, 2),
            'low'     => (float) $balance < (float) config('services.sms_balance.low'),
        ]);
    }

    /** @return float|false */
    protected function fetch()
    {
        try {
            $response = (new Client(['timeout' => 5, 'connect_timeout' => 3]))->get(config('services.sms_balance.url'), [
                'query' => ['apikey' => config('services.sms_balance.key')],
            ]);

            // answer looks like {"response":"0.08"}
            $data = json_decode((string) $response->getBody(), true);

            if (isset($data['response']) && is_numeric($data['response'])) {
                return (float) $data['response'];
            }

            \Log::warning('SMS balance: unexpected answer from the gateway');
        } catch (\Throwable $e) {
            // the exception message holds the full URL with the API key, so it is not logged
            \Log::warning('SMS balance: request failed (' . get_class($e) . ')');
        }

        return false;
    }
}
