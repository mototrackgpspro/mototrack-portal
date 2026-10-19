<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as BaseVerifier;

class VerifyCsrfToken extends BaseVerifier
{
    /**
     * Indicates whether the XSRF-TOKEN cookie should be set on the response.
     *
     * @var bool
     */
    // MotoTrack: off - the front-end sends the token from <meta name="csrf-token">, and the
    // XSRF-TOKEN cookie only identifies the site as Laravel
    protected $addHttpCookie = false;

    protected $except = [
        'payments/*/webhook',
        'gpsdata_insert',
    ];
}
