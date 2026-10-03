<?php

/*
|--------------------------------------------------------------------------
| CMSV6 integration (MotoTrack)
|--------------------------------------------------------------------------
| All values come from .env so nothing here needs editing on the server.
| See cmsv6/README.md for the full list of variables.
*/

return [

    // Master switch. When false: no sync, video pages return 404.
    'enabled' => env('CMSV6_ENABLED', false),

    // Base URL the SERVER uses to call the CMSV6 API (can be http / internal IP).
    // Example: http://123.45.67.89:8080
    'api_url' => rtrim(env('CMSV6_API_URL', 'http://127.0.0.1:8080'), '/'),

    // Base URL the BROWSER uses to open the CMSV6 web player.
    // Must be https:// in production, otherwise the browser blocks it on https://mototrack24.com
    'public_url' => rtrim(env('CMSV6_PUBLIC_URL', env('CMSV6_API_URL', 'http://127.0.0.1:8080')), '/'),

    // Use a dedicated CMSV6 sub-account that only sees the vehicles you integrate.
    'account'  => env('CMSV6_ACCOUNT', ''),
    'password' => env('CMSV6_PASSWORD', ''),

    // How long to reuse a jsession before logging in again (minutes).
    'session_ttl' => (int) env('CMSV6_SESSION_TTL', 20),

    // CMSV6 "result" codes that mean the session is invalid -> re-login once and retry.
    'session_error_codes' => [4, 5],

    'http_timeout' => (int) env('CMSV6_HTTP_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | GPS sync (CMSV6 -> MotoTrack positions pipeline)
    |--------------------------------------------------------------------------
    */
    'sync' => [
        'enabled'  => env('CMSV6_SYNC_ENABLED', true),
        // Seconds between polls inside one scheduler run (scheduler starts it every minute).
        'interval' => (int) env('CMSV6_SYNC_INTERVAL', 10),
        // Max devIdno per getDeviceStatus call.
        'chunk'    => 50,
        // Timezone of the "gt" (GPS time) strings CMSV6 returns. Usually the CMSV6 server's timezone.
        'timezone' => env('CMSV6_TIMEZONE', 'Asia/Dhaka'),
        // Protocol name stored with each position.
        'protocol' => 'cmsv6',
        // s1 status bit that means ACC/ignition ON (bit index). Set to null to disable.
        'acc_bit'  => env('CMSV6_ACC_BIT', 1),
    ],

    /*
    | CMSV6 devIdno -> MotoTrack device IMEI.
    | Only needed when they differ. Format in .env:
    |   CMSV6_DEVICE_MAP="100001:864000000000001,100002:864000000000002"
    | When a devIdno is not listed here, it must equal the IMEI of a MotoTrack device.
    */
    'device_map' => collect(explode(',', (string) env('CMSV6_DEVICE_MAP', '')))
        ->filter(function ($pair) { return strpos($pair, ':') !== false; })
        ->mapWithKeys(function ($pair) {
            [$devIdno, $imei] = array_map('trim', explode(':', $pair, 2));
            return [$devIdno => $imei];
        })->all(),

    /*
    |--------------------------------------------------------------------------
    | Video
    |--------------------------------------------------------------------------
    | mode: "iframe" = CMSV6's own HTML5 player (easiest, recommended first)
    |       "flv"    = our page plays HTTP-FLV with flv.js
    |       "hls"    = our page plays HLS with hls.js
    */
    'video' => [
        'mode'        => env('CMSV6_VIDEO_MODE', 'iframe'),
        'media_host'  => env('CMSV6_MEDIA_HOST', parse_url(env('CMSV6_API_URL', 'http://127.0.0.1'), PHP_URL_HOST)),
        'media_port'  => env('CMSV6_MEDIA_PORT', 6604),
        // Browser-facing base for FLV/HLS (https in production, e.g. https://video.mototrack24.com)
        'media_http'  => rtrim(env('CMSV6_MEDIA_HTTP', 'http://' . parse_url(env('CMSV6_API_URL', 'http://127.0.0.1'), PHP_URL_HOST) . ':' . env('CMSV6_MEDIA_PORT', 6604)), '/'),
        'default_stream' => 1, // 0 = main (HD), 1 = sub (lower bandwidth)

        // URL templates. {placeholders} are replaced at runtime.
        // Adjust here if your CMSV6 version uses different paths - no code change needed.
        'templates' => [
            'player' => env('CMSV6_PLAYER_TEMPLATE', '{public_url}/808gps/open/player/video.html?lang=en&devIdno={devIdno}&jsession={jsession}&channel={channels}'),
            'rtsp'   => 'rtsp://{media_host}:{media_port}/3/3?AVType=1&jsession={jsession}&DevIDNO={devIdno}&Channel={channel}&Stream={stream}',
            'rtmp'   => 'rtmp://{media_host}:{media_port}/3/3?AVType=1&jsession={jsession}&DevIDNO={devIdno}&Channel={channel}&Stream={stream}',
            'flv'    => env('CMSV6_FLV_TEMPLATE', '{media_http}/3/3?AVType=1&jsession={jsession}&DevIDNO={devIdno}&Channel={channel}&Stream={stream}'),
            'hls'    => env('CMSV6_HLS_TEMPLATE', '{media_http}/hls/1_{devIdno}_{channel}_{stream}.m3u8?jsession={jsession}'),
        ],
    ],

    // Page accent colour (MotoTrack red theme).
    'theme_color' => env('CMSV6_THEME_COLOR', '#d32f2f'),
];
