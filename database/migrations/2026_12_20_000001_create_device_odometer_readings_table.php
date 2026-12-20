<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// MotoTrack: one new table only, no existing data is changed. See Tobuli\Services\KmCalibration.
class CreateDeviceOdometerReadingsTable extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('device_odometer_readings')) {
            Schema::create('device_odometer_readings', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('device_id')->index();
                $table->decimal('odometer_km', 10, 1);          // what the dashboard showed
                $table->dateTime('read_at');                    // when, stored (Bangladesh) time
                $table->decimal('gps_km', 10, 3)->nullable();   // uncorrected GPS km since the reading before
                $table->unsignedInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('device_odometer_readings');
    }
}
