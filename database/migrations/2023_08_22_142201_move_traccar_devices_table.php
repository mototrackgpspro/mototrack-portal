<?php
// deploy-allow-data-change: legacy 2023 migration already applied on production (batch 3); local-setup DB name fix only

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class MoveTraccarDevicesTable  extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (Schema::hasTable('traccar_devices'))
            return;

        $traccarDb = config('database.connections.traccar_mysql.database', 'gpswox_traccar');

        DB::statement("CREATE TABLE `traccar_devices` LIKE `{$traccarDb}`.`devices`;");
        DB::statement("INSERT INTO `traccar_devices` SELECT * FROM `{$traccarDb}`.`devices`;");
        DB::statement("DROP TABLE `{$traccarDb}`.`devices`");
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        $traccarDb = config('database.connections.traccar_mysql.database', 'gpswox_traccar');

        DB::statement("CREATE TABLE `{$traccarDb}`.`devices` LIKE `traccar_devices`;");
        DB::statement("INSERT INTO `{$traccarDb}`.`devices` SELECT * FROM `traccar_devices`;");
        DB::statement('DROP TABLE `traccar_devices`');
    }
}
