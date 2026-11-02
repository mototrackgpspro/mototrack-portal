<?php

use Illuminate\Support\Facades\Route;
use Staff\Http\Controllers\CustomersController;
use Staff\Http\Controllers\DashboardController;
use Staff\Http\Controllers\HistoryController;
use Staff\Http\Controllers\LiveController;
use Staff\Http\Controllers\PaymentsController;
use Staff\Http\Controllers\VehiclesController;

Route::group(['prefix' => 'staff', 'as' => 'staff.', 'middleware' => ['auth', 'staff.role:any']], function () {

    // both roles
    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::get('customers', [CustomersController::class, 'index'])->name('customers.index');
    Route::get('customers/{id}', [CustomersController::class, 'show'])->name('customers.show')->where('id', '[0-9]+');
    Route::get('pay', [PaymentsController::class, 'create'])->name('pay.create');
    Route::post('pay', [PaymentsController::class, 'checkout'])->name('pay.checkout');

    // Regional Head only
    Route::group(['middleware' => 'staff.role:head'], function () {
        Route::get('vehicles', [VehiclesController::class, 'index'])->name('vehicles.index');
        Route::get('payments', [PaymentsController::class, 'index'])->name('payments.index');
    });

    // Regional Head only (National is read-only)
    Route::group(['middleware' => 'staff.role:editor'], function () {
        Route::get('vehicles/{id}/edit', [VehiclesController::class, 'edit'])->name('vehicles.edit')->where('id', '[0-9]+');
        Route::put('vehicles/{id}', [VehiclesController::class, 'update'])->name('vehicles.update')->where('id', '[0-9]+');
    });

    // Sales only
    Route::group(['middleware' => 'staff.role:sales'], function () {
        Route::get('history/locations', [HistoryController::class, 'locations'])->name('history.locations');
        Route::get('history/events', [HistoryController::class, 'events'])->name('history.events');
        Route::get('live', [LiveController::class, 'index'])->name('live.index');
        Route::get('live/data', [LiveController::class, 'data'])->name('live.data');
    });
});
