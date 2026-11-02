<?php

use App\ErpApi\Http\AuthController;
use App\ErpApi\Http\DeviceController;
use App\ErpApi\Http\ErpClientsAdminController;
use App\ErpApi\Http\FallbackController;
use App\ErpApi\Http\LocationController;
use App\ErpApi\Http\MileageController;
use App\ErpApi\Http\ParkingController;
use App\ErpApi\Http\TrackController;
use App\ErpApi\Middleware\ErpAuthenticate;
use App\ErpApi\Middleware\ErpErrorHandler;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ERP API (Turbomill / Nawab)  -  /erp-api/v1/...
|--------------------------------------------------------------------------
| Separate from the MotoTrack API (/api/...). Its own tokens, its own controllers.
| HTTPS + JSON. All times are UTC (ISO 8601).
*/
Route::prefix('erp-api/v1')->middleware([ErpErrorHandler::class])->group(function () {

    // login: client_id + client_secret -> access token; refresh token -> new access token
    Route::post('auth/token', [AuthController::class, 'token']);
    Route::post('auth/refresh', [AuthController::class, 'refresh']);

    // everything below needs  Authorization: Bearer <access_token>
    Route::middleware([ErpAuthenticate::class])->group(function () {
        Route::get('devices', [DeviceController::class, 'index']);
        Route::put('devices/{imei}', [DeviceController::class, 'update']);
        Route::get('locations', [LocationController::class, 'index']);
        Route::get('track', [TrackController::class, 'index']);
        Route::get('parking', [ParkingController::class, 'index']);
        Route::get('mileage', [MileageController::class, 'index']);
    });

    // unknown address under /erp-api/v1: JSON error, not an HTML page
    Route::any('{any}', [FallbackController::class, 'notFound'])->where('any', '.*');
});

/*
|--------------------------------------------------------------------------
| Admin portal page: Setup -> "API Clients" (create / manage ERP API credentials). Admin only.
|--------------------------------------------------------------------------
*/
Route::middleware(['web', 'auth', 'auth.admin'])->prefix('admin/erp-clients')->name('admin.erp_clients.')->group(function () {
    Route::get('/', [ErpClientsAdminController::class, 'index'])->name('index');
    Route::post('/', [ErpClientsAdminController::class, 'store'])->name('store');
    Route::post('{id}/secret', [ErpClientsAdminController::class, 'secret'])->name('secret');
    Route::post('{id}/toggle', [ErpClientsAdminController::class, 'toggle'])->name('toggle');
    Route::post('{id}/webhook', [ErpClientsAdminController::class, 'webhook'])->name('webhook');
    Route::post('{id}/delete', [ErpClientsAdminController::class, 'destroy'])->name('delete');
});
