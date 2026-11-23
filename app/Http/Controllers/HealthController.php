<?php

namespace App\Http\Controllers;

use Illuminate\Routing\Controller as BaseController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class HealthController extends BaseController
{
    public function __invoke()
    {
        try {
            DB::select('SELECT 1');
            Redis::connection()->ping();
            return response('OK', 200);
        } catch (\Throwable $e) {
            return response('FAIL', 503);
        }
    }
}