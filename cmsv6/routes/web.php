<?php

use Cmsv6\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Route;

// Web portal (session login). Loaded with the "web" middleware group by Cmsv6ServiceProvider.
Route::group(['prefix' => 'cmsv6', 'middleware' => ['auth', 'active_subscription']], function () {
    Route::get('videos', [VideoController::class, 'page'])->name('cmsv6.videos');
    Route::get('videos/devices', [VideoController::class, 'devices'])->name('cmsv6.videos.devices');
    Route::get('videos/{device}/live', [VideoController::class, 'live'])->name('cmsv6.videos.live');
    Route::get('videos/{device}/recordings', [VideoController::class, 'recordings'])->name('cmsv6.videos.recordings');
});
