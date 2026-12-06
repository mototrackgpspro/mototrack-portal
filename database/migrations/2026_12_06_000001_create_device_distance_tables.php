<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// MotoTrack: two new tables only, no existing data is changed. See Tobuli\Services\DeviceDistance and
// App\Console\Commands\DistanceHoursCommand (php artisan distance:hours).
class CreateDeviceDistanceTables extends Migration
{
    public function up()
    {
        // km driven per vehicle per hour (same rules as Playback); kept for good, positions are not
        if (!Schema::hasTable('device_distance_hours')) {
            Schema::create('device_distance_hours', function (Blueprint $table) {
                $table->unsignedInteger('device_id');
                $table->dateTime('hour');                         // start of the hour, stored (Bangladesh) time
                $table->decimal('drive_km', 10, 3)->default(0);   // driving
                $table->decimal('gap_km', 10, 3)->default(0);     // moved while the tracker sent nothing
                $table->unsignedInteger('points')->default(0);
                $table->primary(['device_id', 'hour']);
            });
        }

        // where the job is for every vehicle
        if (!Schema::hasTable('device_distance_state')) {
            Schema::create('device_distance_state', function (Blueprint $table) {
                $table->unsignedInteger('device_id')->primary();
                $table->unsignedInteger('traccar_device_id');
                $table->unsignedBigInteger('last_position_id')->default(0);   // positions up to this id are counted
                $table->dateTime('computed_through')->nullable();             // hours before this are final
                $table->decimal('baseline_km', 12, 3)->default(0);            // Traccar's counter before baseline_from
                $table->dateTime('baseline_from')->nullable();
                $table->dateTime('updated_at')->nullable();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('device_distance_hours');
        Schema::dropIfExists('device_distance_state');
    }
}
