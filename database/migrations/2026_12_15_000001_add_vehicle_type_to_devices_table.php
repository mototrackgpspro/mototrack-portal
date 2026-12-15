<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddVehicleTypeToDevicesTable extends Migration
{
    /**
     * MotoTrack: vehicle type chosen in the device form (bus, truck, car, ...).
     * Empty = found automatically from the device name / plate / group.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('devices', function (Blueprint $table) {
            if (!Schema::hasColumn('devices', 'vehicle_type')) {
                $table->string('vehicle_type', 30)->nullable();
            }
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::table('devices', function (Blueprint $table) {
            if (Schema::hasColumn('devices', 'vehicle_type')) {
                $table->dropColumn('vehicle_type');
            }
        });
    }
}
