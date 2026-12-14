<?php
// deploy-allow-data-change: legacy 2023 migration already applied on production (batch 3); local-setup DB name fix only

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class MoveUnregisteredDevicesLogTable  extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('unregistered_devices_log'))
            return;

        $traccarDb = config('database.connections.traccar_mysql.database', 'gpswox_traccar');

        DB::statement("CREATE TABLE `unregistered_devices_log` LIKE `{$traccarDb}`.`unregistered_devices_log`;");
        DB::statement("INSERT INTO `unregistered_devices_log` SELECT * FROM `{$traccarDb}`.`unregistered_devices_log`;");
        DB::statement("DROP TABLE `{$traccarDb}`.`unregistered_devices_log`");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        $traccarDb = config('database.connections.traccar_mysql.database', 'gpswox_traccar');

        DB::statement("CREATE TABLE `{$traccarDb}`.`unregistered_devices_log` LIKE `unregistered_devices_log`;");
        DB::statement("INSERT INTO `{$traccarDb}`.`unregistered_devices_log` SELECT * FROM `unregistered_devices_log`;");
        DB::statement('DROP TABLE `unregistered_devices_log`');
    }
}
