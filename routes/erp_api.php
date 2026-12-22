<?php

use App\ErpApi\Http\AuthController;
use App\ErpApi\Http\DeviceController;
use App\ErpApi\Http\FallbackController;
use App\ErpApi\Http\GeofenceController;
use App\ErpApi\Http\LocationController;
use App\ErpApi\Http\MileageController;
use App\ErpApi\Http\ParkingController;
use App\ErpApi\Http\TrackController;
use App\ErpApi\Http\VmsProvisionController;
use App\ErpApi\Middleware\ErpAuthenticate;
use App\ErpApi\Middleware\ErpErrorHandler;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ERP API (Turbomill / Nawab)  -  /erp-api/v1/...
|--------------------------------------------------------------------------
| Separate from the MotoTrack API (/api/...). Its own tokens, its own controllers.
| HTTPS + JSON. All times are UTC (ISO 8601).

only for Turbomill / Nawab. Not for MotoTrack.
*/
Route::prefix('erp-api/v1')->middleware([ErpErrorHandler::class])->group(function () {

    // login: client_id + client_secret -> access token; refresh token -> new access token
    Route::post('auth/token', [AuthController::class, 'token']);
    Route::post('auth/refresh', [AuthController::class, 'refresh']);

    // VMS (multi-company app): creates / updates a company's API client automatically.
    // Signed with VMS_PROVISION_SECRET, see VmsProvisionController.
    Route::post('vms/provision', [VmsProvisionController::class, 'handle']);

    // everything below needs  Authorization: Bearer <access_token>
    Route::middleware([ErpAuthenticate::class])->group(function () {
        Route::get('devices', [DeviceController::class, 'index']);
        Route::put('devices/{imei}', [DeviceController::class, 'update']);
        Route::get('locations', [LocationController::class, 'index']);
        Route::get('track', [TrackController::class, 'index']);
        Route::get('parking', [ParkingController::class, 'index']);
        Route::get('mileage', [MileageController::class, 'index']);

        // geofences of the account + which devices are alerted on enter / exit
        Route::get('geofences', [GeofenceController::class, 'index']);
        Route::post('geofences', [GeofenceController::class, 'store']);
        Route::get('geofences/{id}', [GeofenceController::class, 'show']);
        Route::put('geofences/{id}', [GeofenceController::class, 'update']);
        Route::delete('geofences/{id}', [GeofenceController::class, 'destroy']);
    });

    // unknown address under /erp-api/v1: JSON error, not an HTML page
    Route::any('{any}', [FallbackController::class, 'notFound'])->where('any', '.*');
});