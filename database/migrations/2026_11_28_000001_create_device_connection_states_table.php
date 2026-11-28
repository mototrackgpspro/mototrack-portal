<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// MotoTrack: new table only, no existing data is changed. See Tobuli\Services\DeviceConnectionService.
class CreateDeviceConnectionStatesTable extends Migration
{
    public function up()
    {
        if (Schema::hasTable('device_connection_states')) {
            return;
        }

        Schema::create('device_connection_states', function (Blueprint $table) {
            $table->unsignedBigInteger('device_id')->primary();
            $table->dateTime('offline_from');
            $table->dateTime('online_at');
        });
    }

    public function down()
    {
        Schema::dropIfExists('device_connection_states');
    }
}
