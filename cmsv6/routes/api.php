<?php

use Cmsv6\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Route;

// Mobile app (Flutter). Auth with ?user_api_hash=... or header "user-api-hash", same as the existing API.
// Final URLs: /api/cmsv6/devices, /api/cmsv6/devices/{id}/live, /api/cmsv6/devices/{id}/recordings
Route::group(['prefix' => 'cmsv6', 'middleware' => ['auth.api', 'active_subscription']], function () {
    Route::get('devices', [VideoController::class, 'devices']);
    Route::get('devices/{device}/live', [VideoController::class, 'live']);
    Route::get('devices/{device}/recordings', [VideoController::class, 'recordings']);
});
